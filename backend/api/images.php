<?php
/**
 * Images API — Upload, Delete, Set Primary
 */

require_once __DIR__ . '/helpers.php';

$method = get_method();
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;

switch ($method) {
    case 'POST':
        require_auth();
        upload_image();
        break;

    case 'PATCH':
        require_auth();
        if (!$id) fail('MISSING_ID', 'معرف الصورة مطلوب', 400);
        set_primary($id);
        break;

    case 'DELETE':
        require_auth();
        if (!$id) fail('MISSING_ID', 'معرف الصورة مطلوب', 400);
        delete_image($id);
        break;

    default:
        fail('METHOD_NOT_ALLOWED', 'الطريقة غير مسموحة', 405);
}

// ===== Upload Image =====
function upload_image() {
    $user = require_auth();

    if (empty($_POST['car_id'])) fail('MISSING_CAR_ID', 'معرف السيارة مطلوب', 400);
    if (empty($_FILES['image'])) fail('NO_FILE', 'لم يتم رفع أي ملف', 400);

    $car_id = (int)$_POST['car_id'];
    $file = $_FILES['image'];

    $car_check = db()->prepare('SELECT id FROM cars WHERE id = ?');
    $car_check->execute([$car_id]);
    if (!$car_check->fetch()) fail('CAR_NOT_FOUND', 'السيارة غير موجودة', 404);

    // Validate upload errors
    if ($file['error'] !== UPLOAD_ERR_OK) {
        fail('UPLOAD_ERROR', 'فشل رفع الملف', 400, ['error_code' => $file['error']]);
    }

    // Validate size
    if ($file['size'] > MAX_UPLOAD_SIZE) {
        fail('FILE_TOO_LARGE', 'الملف أكبر من الحد المسموح (5MB)', 413);
    }

    // Validate MIME type (actual, not declared)
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime, ALLOWED_IMAGE_TYPES)) {
        fail('INVALID_FILE_TYPE', 'نوع الملف غير مسموح (jpg, png, webp فقط)', 415);
    }

    // Validate image dimensions
    $img_info = @getimagesize($file['tmp_name']);
    if (!$img_info) fail('INVALID_IMAGE', 'الملف ليس صورة صالحة', 400);

    // Generate unique filename
    $ext = match($mime) {
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        default => 'jpg'
    };
    $filename = sprintf('car_%d_%s.%s', $car_id, uniqid('', true), $ext);
    $target_path = UPLOAD_DIR . $filename;

    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0755, true);
    }

    if (!move_uploaded_file($file['tmp_name'], $target_path)) {
        fail('SAVE_FAILED', 'فشل حفظ الملف', 500);
    }

    $image_url = UPLOAD_URL . $filename;

    // Check if this is the first image (make it primary)
    $count_stmt = db()->prepare('SELECT COUNT(*) FROM car_images WHERE car_id = ?');
    $count_stmt->execute([$car_id]);
    $is_first = $count_stmt->fetchColumn() == 0;

    $stmt = db()->prepare('INSERT INTO car_images (car_id, image_url, is_primary, display_order) VALUES (?, ?, ?, ?)');
    $stmt->execute([$car_id, $image_url, $is_first ? 1 : 0, 0]);

    $image_id = (int)db()->lastInsertId();
    log_activity((int)$user['id'], 'image_uploaded', 'car', $car_id, ['image_id' => $image_id]);

    success([
        'id' => $image_id,
        'url' => $image_url,
        'is_primary' => $is_first
    ], 'تم رفع الصورة', 201);
}

// ===== Set Primary Image =====
function set_primary(int $id) {
    $user = require_auth();

    $stmt = db()->prepare('SELECT car_id FROM car_images WHERE id = ?');
    $stmt->execute([$id]);
    $img = $stmt->fetch();
    if (!$img) fail('NOT_FOUND', 'الصورة غير موجودة', 404);

    db()->beginTransaction();
    try {
        db()->prepare('UPDATE car_images SET is_primary = 0 WHERE car_id = ?')->execute([$img['car_id']]);
        db()->prepare('UPDATE car_images SET is_primary = 1 WHERE id = ?')->execute([$id]);
        db()->commit();
    } catch (Exception $e) {
        db()->rollBack();
        fail('UPDATE_FAILED', 'فشل تحديث الصورة الرئيسية', 500);
    }

    log_activity((int)$user['id'], 'image_set_primary', 'car', (int)$img['car_id'], ['image_id' => $id]);
    success(null, 'تم تعيين الصورة كرئيسية');
}

// ===== Delete Image =====
function delete_image(int $id) {
    $user = require_auth();

    $stmt = db()->prepare('SELECT car_id, image_url, is_primary FROM car_images WHERE id = ?');
    $stmt->execute([$id]);
    $img = $stmt->fetch();
    if (!$img) fail('NOT_FOUND', 'الصورة غير موجودة', 404);

    $file_path = __DIR__ . '/..' . $img['image_url'];
    if (file_exists($file_path)) @unlink($file_path);

    db()->prepare('DELETE FROM car_images WHERE id = ?')->execute([$id]);

    // If deleted image was primary, set another image as primary
    if ($img['is_primary']) {
        $next = db()->prepare('SELECT id FROM car_images WHERE car_id = ? ORDER BY display_order ASC LIMIT 1');
        $next->execute([$img['car_id']]);
        $next_id = $next->fetchColumn();
        if ($next_id) {
            db()->prepare('UPDATE car_images SET is_primary = 1 WHERE id = ?')->execute([$next_id]);
        }
    }

    log_activity((int)$user['id'], 'image_deleted', 'car', (int)$img['car_id'], ['image_id' => $id]);
    success(null, 'تم حذف الصورة');
}
