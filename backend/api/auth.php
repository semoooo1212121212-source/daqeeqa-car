<?php
/**
 * Auth API — Login, Logout, Check Session
 */

require_once __DIR__ . '/helpers.php';

$action = $_GET['action'] ?? '';
$method = get_method();

switch ($action) {
    case 'login':
        if ($method !== 'POST') fail('METHOD_NOT_ALLOWED', 'الطريقة غير مسموحة', 405);
        handle_login();
        break;

    case 'logout':
        if ($method !== 'POST') fail('METHOD_NOT_ALLOWED', 'الطريقة غير مسموحة', 405);
        handle_logout();
        break;

    case 'check':
        handle_check();
        break;

    default:
        fail('INVALID_ACTION', 'الإجراء غير معروف', 400);
}

function handle_login() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

    if (!check_rate_limit("login_$ip", MAX_LOGIN_ATTEMPTS, LOGIN_LOCKOUT_TIME)) {
        fail('TOO_MANY_ATTEMPTS', 'محاولات كثيرة، حاول بعد 15 دقيقة', 429);
    }

    $data = get_json_input();
    validate($data, [
        'username' => 'required|string|max:50',
        'password' => 'required|string|min:6'
    ]);

    $stmt = db()->prepare('SELECT id, username, password_hash, full_name, role FROM admin_users WHERE username = ? LIMIT 1');
    $stmt->execute([sanitize($data['username'])]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($data['password'], $user['password_hash'])) {
        log_activity(null, 'login_failed', null, null, ['username' => $data['username']]);
        fail('INVALID_CREDENTIALS', 'اسم المستخدم أو كلمة المرور غير صحيحة', 401);
    }

    start_session();
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['login_time'] = time();
    $_SESSION['last_activity'] = time();

    db()->prepare('UPDATE admin_users SET last_login = NOW() WHERE id = ?')->execute([$user['id']]);
    log_activity((int)$user['id'], 'login_success');

    unset($user['password_hash']);
    success([
        'user' => $user,
        'csrf_token' => bin2hex(random_bytes(32))
    ], 'تم تسجيل الدخول');
}

function handle_logout() {
    $user = current_user();
    start_session();

    if ($user) {
        log_activity((int)$user['id'], 'logout');
    }

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();

    success(null, 'تم تسجيل الخروج');
}

function handle_check() {
    $user = current_user();
    if (!$user) {
        success(['authenticated' => false]);
    }
    success([
        'authenticated' => true,
        'user' => $user
    ]);
}
