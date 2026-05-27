<?php
/**
 * Agent Settings API — Key/Value store for global settings
 */

require_once __DIR__ . '/helpers.php';

$method = get_method();

switch ($method) {
    case 'GET':
        get_settings();
        break;

    case 'PUT':
    case 'POST':
        require_auth();
        update_settings();
        break;

    default:
        fail('METHOD_NOT_ALLOWED', 'الطريقة غير مسموحة', 405);
}

function get_settings() {
    $stmt = db()->query('SELECT setting_key, setting_value FROM agent_settings');
    $settings = [];
    foreach ($stmt->fetchAll() as $row) {
        $val = $row['setting_value'];
        $decoded = json_decode($val, true);
        $settings[$row['setting_key']] = ($decoded !== null && json_last_error() === JSON_ERROR_NONE) ? $decoded : $val;
    }
    success(['settings' => $settings]);
}

function update_settings() {
    $user = require_auth();
    $data = get_json_input();

    if (empty($data) || !is_array($data)) {
        fail('INVALID_DATA', 'بيانات غير صحيحة', 400);
    }

    $stmt = db()->prepare('
        INSERT INTO agent_settings (setting_key, setting_value)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
    ');

    db()->beginTransaction();
    try {
        foreach ($data as $key => $value) {
            $key = sanitize((string)$key);
            $val = is_array($value) || is_object($value)
                ? json_encode($value, JSON_UNESCAPED_UNICODE)
                : (string)$value;
            $stmt->execute([$key, $val]);
        }
        db()->commit();
    } catch (Exception $e) {
        db()->rollBack();
        fail('UPDATE_FAILED', 'فشل التحديث', 500);
    }

    log_activity((int)$user['id'], 'settings_updated', 'settings', null, ['keys' => array_keys($data)]);
    success(null, 'تم حفظ الإعدادات');
}
