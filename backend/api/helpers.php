<?php
/**
 * Helpers — Response, Validation, Security, Session
 */

require_once __DIR__ . '/../config.php';

// ===== CORS Headers =====
function set_cors_headers() {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if (in_array($origin, ALLOWED_ORIGINS)) {
        header("Access-Control-Allow-Origin: $origin");
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token, X-Requested-With');
    }
    header('Content-Type: application/json; charset=utf-8');

    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

// ===== JSON Response =====
function respond($data, int $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

function success($data = null, string $message = 'تمت العملية بنجاح', int $code = 200) {
    respond([
        'success' => true,
        'data' => $data,
        'message' => $message
    ], $code);
}

function fail(string $error, string $message, int $code = 400, $details = null) {
    respond([
        'success' => false,
        'error' => $error,
        'message' => $message,
        'details' => $details
    ], $code);
}

// ===== Input Parsing =====
function get_json_input(): array {
    $raw = file_get_contents('php://input');
    if (empty($raw)) return [];
    $data = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        fail('INVALID_JSON', 'البيانات المرسلة غير صحيحة', 400);
    }
    return $data ?? [];
}

function get_method(): string {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    // Method override للاستضافات اللي تحجب PUT/DELETE/PATCH
    if ($method === 'POST') {
        $override = $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE']
                 ?? $_GET['_method']
                 ?? $_POST['_method']
                 ?? null;
        if ($override && in_array(strtoupper($override), ['PUT', 'PATCH', 'DELETE'])) {
            return strtoupper($override);
        }
    }
    return $method;
}

// ===== Validation =====
function validate(array $data, array $rules): array {
    $errors = [];
    foreach ($rules as $field => $rule) {
        $value = $data[$field] ?? null;
        $rules_list = explode('|', $rule);

        foreach ($rules_list as $r) {
            if ($r === 'required' && (is_null($value) || $value === '')) {
                $errors[$field] = "الحقل '$field' مطلوب";
                break;
            }
            if (is_null($value) || $value === '') continue;

            if ($r === 'integer' && !filter_var($value, FILTER_VALIDATE_INT)) {
                $errors[$field] = "'$field' يجب أن يكون رقماً صحيحاً";
            }
            if ($r === 'numeric' && !is_numeric($value)) {
                $errors[$field] = "'$field' يجب أن يكون رقماً";
            }
            if ($r === 'string' && !is_string($value)) {
                $errors[$field] = "'$field' يجب أن يكون نصاً";
            }
            if (str_starts_with($r, 'max:')) {
                $max = (int)substr($r, 4);
                if (is_string($value) && mb_strlen($value) > $max) {
                    $errors[$field] = "'$field' أطول من الحد المسموح ($max)";
                }
            }
            if (str_starts_with($r, 'min:')) {
                $min = (int)substr($r, 4);
                if (is_string($value) && mb_strlen($value) < $min) {
                    $errors[$field] = "'$field' أقل من الحد الأدنى ($min)";
                }
            }
            if (str_starts_with($r, 'in:')) {
                $allowed = explode(',', substr($r, 3));
                if (!in_array($value, $allowed)) {
                    $errors[$field] = "'$field' قيمة غير مسموحة";
                }
            }
        }
    }
    if (!empty($errors)) {
        fail('VALIDATION_ERROR', 'البيانات غير صحيحة', 422, $errors);
    }
    return $data;
}

function sanitize(string $value): string {
    return htmlspecialchars(trim($value), ENT_QUOTES, 'UTF-8');
}

// ===== Session Management =====
function start_session() {
    if (session_status() === PHP_SESSION_ACTIVE) return;

    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path' => '/',
        'domain' => '',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Strict'
    ]);
    session_start();
}

function current_user(): ?array {
    start_session();
    if (empty($_SESSION['user_id'])) return null;

    // ===== Idle Timeout =====
    // لو ما في نشاط لفترة IDLE_TIMEOUT → إنهاء الجلسة وإرجاع null
    $last = $_SESSION['last_activity'] ?? null;
    if ($last !== null && (time() - (int)$last) > IDLE_TIMEOUT) {
        log_activity((int)$_SESSION['user_id'], 'logout_idle');
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        return null;
    }
    // تحديث وقت آخر نشاط
    $_SESSION['last_activity'] = time();

    $stmt = db()->prepare('SELECT id, username, full_name, role FROM admin_users WHERE id = ? LIMIT 1');
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch() ?: null;
}

function require_auth(array $roles = []): array {
    $user = current_user();
    if (!$user) {
        fail('UNAUTHORIZED', 'يجب تسجيل الدخول أولاً', 401);
    }
    if (!empty($roles) && !in_array($user['role'], $roles)) {
        fail('FORBIDDEN', 'ليس لديك صلاحية للوصول', 403);
    }
    return $user;
}

// ===== Rate Limiting (Simple File-Based) =====
function check_rate_limit(string $key, int $max_attempts, int $window): bool {
    $file = sys_get_temp_dir() . '/rl_' . md5($key);
    $now = time();
    $attempts = [];

    if (file_exists($file)) {
        $data = json_decode(file_get_contents($file), true) ?: [];
        $attempts = array_filter($data, fn($t) => ($now - $t) < $window);
    }

    if (count($attempts) >= $max_attempts) return false;

    $attempts[] = $now;
    file_put_contents($file, json_encode($attempts));
    return true;
}

// ===== Activity Log =====
function log_activity(?int $user_id, string $action, ?string $entity_type = null, ?int $entity_id = null, array $details = []) {
    try {
        $stmt = db()->prepare(
            'INSERT INTO activity_log (user_id, action, entity_type, entity_id, details, ip_address)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $user_id,
            $action,
            $entity_type,
            $entity_id,
            json_encode($details, JSON_UNESCAPED_UNICODE),
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);
    } catch (Exception $e) {
        error_log('log_activity failed: ' . $e->getMessage());
    }
}

// ===== Auto-execute CORS on include =====
set_cors_headers();
