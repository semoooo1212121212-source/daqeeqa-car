<?php
/**
 * Daqeeqa Car — Configuration
 * املأ القيم بناءً على بيانات Hostinger MySQL الخاصة بك
 */

// ===== Database Config =====
define('DB_HOST', 'localhost');                  // غالباً localhost في Hostinger
define('DB_NAME', 'u123456_daqeeqa');            // غيّرها لاسم القاعدة الكامل
define('DB_USER', 'u123456_daqeeqa_user');       // غيّرها لاسم المستخدم
define('DB_PASS', 'CHANGE_THIS_PASSWORD');       // الباسوورد
define('DB_CHARSET', 'utf8mb4');

// ===== App Config =====
define('APP_NAME', 'دقيقة كار');
define('APP_URL', 'https://daqeeqa-car.online');
define('APP_TIMEZONE', 'Asia/Riyadh');
define('APP_ENV', 'production');                 // production | development

// ===== Security =====
define('SESSION_LIFETIME', 86400);               // 24 ساعة بالثواني
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_TIME', 900);               // 15 دقيقة
define('SESSION_NAME', 'daqeeqa_session');
define('IDLE_TIMEOUT', 1800);                    // 30 دقيقة خمول → تسجيل خروج تلقائي

// ===== Upload Config =====
define('UPLOAD_DIR', __DIR__ . '/uploads/cars/');
define('UPLOAD_URL', '/uploads/cars/');
define('MAX_UPLOAD_SIZE', 5 * 1024 * 1024);      // 5MB
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/webp']);

// ===== CORS =====
define('ALLOWED_ORIGINS', [
    'https://daqeeqa-car.online',
    'https://www.daqeeqa-car.online'
]);

// ===== Error Reporting =====
if (APP_ENV === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

date_default_timezone_set(APP_TIMEZONE);

// ===== Database Connection (PDO Singleton) =====
function db() {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log('DB Connection failed: ' . $e->getMessage());
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'error' => 'DB_CONNECTION_ERROR',
                'message' => 'تعذّر الاتصال بقاعدة البيانات'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
    return $pdo;
}
