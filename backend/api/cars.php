<?php
/**
 * Cars API — CRUD operations
 * GET (public) | POST/PUT/PATCH/DELETE (admin only)
 */

require_once __DIR__ . '/helpers.php';

$method = get_method();
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;

switch ($method) {
    case 'GET':
        $id ? get_car($id) : list_cars();
        break;

    case 'POST':
        require_auth();
        create_car();
        break;

    case 'PUT':
        require_auth();
        if (!$id) fail('MISSING_ID', 'معرف السيارة مطلوب', 400);
        update_car($id);
        break;

    case 'PATCH':
        require_auth();
        if (!$id) fail('MISSING_ID', 'معرف السيارة مطلوب', 400);
        patch_car($id);
        break;

    case 'DELETE':
        require_auth(['super_admin', 'admin']);
        if (!$id) fail('MISSING_ID', 'معرف السيارة مطلوب', 400);
        delete_car($id);
        break;

    default:
        fail('METHOD_NOT_ALLOWED', 'الطريقة غير مسموحة', 405);
}

// ===== List Cars =====
function list_cars() {
    $where = [];
    $params = [];

    if (isset($_GET['status'])) {
        $where[] = 'c.status = ?';
        $params[] = $_GET['status'];
    } else {
        $where[] = "c.status IN ('available', 'reserved')";
    }

    if (!empty($_GET['featured'])) {
        $where[] = 'c.is_featured = 1';
    }
    if (!empty($_GET['brand'])) {
        $where[] = 'c.brand = ?';
        $params[] = $_GET['brand'];
    }
    if (isset($_GET['min_price'])) {
        $where[] = 'c.price >= ?';
        $params[] = (float)$_GET['min_price'];
    }
    if (isset($_GET['max_price'])) {
        $where[] = 'c.price <= ?';
        $params[] = (float)$_GET['max_price'];
    }

    $where_sql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

    $limit = min((int)($_GET['limit'] ?? 50), 100);
    $offset = max((int)($_GET['offset'] ?? 0), 0);

    $sql = "
        SELECT c.*,
               (SELECT image_url FROM car_images WHERE car_id = c.id AND is_primary = 1 LIMIT 1) AS primary_image,
               (SELECT COUNT(*) FROM car_images WHERE car_id = c.id) AS image_count
        FROM cars c
        $where_sql
        ORDER BY c.is_featured DESC, c.created_at DESC
        LIMIT $limit OFFSET $offset
    ";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $cars = $stmt->fetchAll();

    foreach ($cars as &$car) {
        if (!empty($car['specifications'])) {
            $car['specifications'] = json_decode($car['specifications'], true);
        }
    }

    $count_stmt = db()->prepare("SELECT COUNT(*) FROM cars c $where_sql");
    $count_stmt->execute($params);
    $total = (int)$count_stmt->fetchColumn();

    success([
        'cars' => $cars,
        'total' => $total,
        'limit' => $limit,
        'offset' => $offset
    ]);
}

// ===== Get Single Car =====
function get_car(int $id) {
    $stmt = db()->prepare('SELECT * FROM cars WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $car = $stmt->fetch();

    if (!$car) fail('NOT_FOUND', 'السيارة غير موجودة', 404);

    $img_stmt = db()->prepare('SELECT id, image_url, is_primary, display_order FROM car_images WHERE car_id = ? ORDER BY is_primary DESC, display_order ASC');
    $img_stmt->execute([$id]);
    $car['images'] = $img_stmt->fetchAll();

    if (!empty($car['specifications'])) {
        $car['specifications'] = json_decode($car['specifications'], true);
    }

    success(['car' => $car]);
}

// ===== Create Car =====
function create_car() {
    $user = require_auth();
    $data = get_json_input();

    validate($data, [
        'brand' => 'required|string|max:100',
        'model' => 'required|string|max:100',
        'year' => 'required|integer',
        'price' => 'required|numeric',
        'transmission' => 'in:manual,automatic',
        'status' => 'in:available,sold,reserved'
    ]);

    $stmt = db()->prepare("
        INSERT INTO cars (brand, model, year, price, finance_price, color, transmission, fuel_type, mileage, description, specifications, status, is_featured)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        sanitize($data['brand']),
        sanitize($data['model']),
        (int)$data['year'],
        (float)$data['price'],
        isset($data['finance_price']) ? (float)$data['finance_price'] : null,
        isset($data['color']) ? sanitize($data['color']) : null,
        $data['transmission'] ?? 'automatic',
        isset($data['fuel_type']) ? sanitize($data['fuel_type']) : null,
        (int)($data['mileage'] ?? 0),
        isset($data['description']) ? sanitize($data['description']) : null,
        isset($data['specifications']) ? json_encode($data['specifications'], JSON_UNESCAPED_UNICODE) : null,
        $data['status'] ?? 'available',
        !empty($data['is_featured']) ? 1 : 0
    ]);

    $car_id = (int)db()->lastInsertId();
    log_activity((int)$user['id'], 'car_created', 'car', $car_id, ['brand' => $data['brand'], 'model' => $data['model']]);

    success(['id' => $car_id], 'تمت إضافة السيارة', 201);
}

// ===== Update Car (Full) =====
function update_car(int $id) {
    $user = require_auth();
    $data = get_json_input();

    $exists_stmt = db()->prepare('SELECT id FROM cars WHERE id = ?');
    $exists_stmt->execute([$id]);
    $exists = $exists_stmt->fetch();

    // لو ID ما موجود (frontend timestamp مثلاً) → INSERT بدل UPDATE
    if (!$exists) {
        validate($data, [
            'brand' => 'required|string|max:100',
            'model' => 'required|string|max:100',
            'year' => 'required|integer',
            'price' => 'required|numeric'
        ]);

        $stmt = db()->prepare("
            INSERT INTO cars (brand, model, year, price, finance_price, color, transmission, fuel_type, mileage, description, specifications, status, is_featured)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            sanitize($data['brand']),
            sanitize($data['model']),
            (int)$data['year'],
            (float)$data['price'],
            isset($data['finance_price']) ? (float)$data['finance_price'] : null,
            isset($data['color']) ? sanitize($data['color']) : null,
            $data['transmission'] ?? 'automatic',
            isset($data['fuel_type']) ? sanitize($data['fuel_type']) : null,
            (int)($data['mileage'] ?? 0),
            isset($data['description']) ? sanitize($data['description']) : null,
            isset($data['specifications']) ? json_encode($data['specifications'], JSON_UNESCAPED_UNICODE) : null,
            $data['status'] ?? 'available',
            !empty($data['is_featured']) ? 1 : 0
        ]);
        $new_id = (int)db()->lastInsertId();
        log_activity((int)$user['id'], 'car_upserted', 'car', $new_id, ['original_id' => $id]);
        success(['id' => $new_id, 'created' => true], 'تمت الإضافة', 201);
    }

    validate($data, [
        'brand' => 'required|string|max:100',
        'model' => 'required|string|max:100',
        'year' => 'required|integer',
        'price' => 'required|numeric'
    ]);

    $stmt = db()->prepare("
        UPDATE cars SET
            brand = ?, model = ?, year = ?, price = ?, finance_price = ?,
            color = ?, transmission = ?, fuel_type = ?, mileage = ?,
            description = ?, specifications = ?, status = ?, is_featured = ?
        WHERE id = ?
    ");

    $stmt->execute([
        sanitize($data['brand']),
        sanitize($data['model']),
        (int)$data['year'],
        (float)$data['price'],
        isset($data['finance_price']) ? (float)$data['finance_price'] : null,
        isset($data['color']) ? sanitize($data['color']) : null,
        $data['transmission'] ?? 'automatic',
        isset($data['fuel_type']) ? sanitize($data['fuel_type']) : null,
        (int)($data['mileage'] ?? 0),
        isset($data['description']) ? sanitize($data['description']) : null,
        isset($data['specifications']) ? json_encode($data['specifications'], JSON_UNESCAPED_UNICODE) : null,
        $data['status'] ?? 'available',
        !empty($data['is_featured']) ? 1 : 0,
        $id
    ]);

    log_activity((int)$user['id'], 'car_updated', 'car', $id);
    success(['id' => $id], 'تم تحديث السيارة');
}

// ===== Patch Car (Partial — status / featured) =====
function patch_car(int $id) {
    $user = require_auth();
    $data = get_json_input();

    $fields = [];
    $params = [];

    if (isset($data['status']) && in_array($data['status'], ['available', 'sold', 'reserved'])) {
        $fields[] = 'status = ?';
        $params[] = $data['status'];
    }
    if (isset($data['is_featured'])) {
        $fields[] = 'is_featured = ?';
        $params[] = $data['is_featured'] ? 1 : 0;
    }
    if (isset($data['price'])) {
        $fields[] = 'price = ?';
        $params[] = (float)$data['price'];
    }
    if (isset($data['finance_price'])) {
        $fields[] = 'finance_price = ?';
        $params[] = (float)$data['finance_price'];
    }

    if (empty($fields)) fail('NO_FIELDS', 'لا توجد حقول للتحديث', 400);

    $params[] = $id;
    $sql = 'UPDATE cars SET ' . implode(', ', $fields) . ' WHERE id = ?';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    if ($stmt->rowCount() === 0) fail('NOT_FOUND', 'السيارة غير موجودة', 404);

    log_activity((int)$user['id'], 'car_patched', 'car', $id, $data);
    success(['id' => $id], 'تم التحديث');
}

// ===== Delete Car =====
function delete_car(int $id) {
    $user = require_auth(['super_admin', 'admin']);

    $img_stmt = db()->prepare('SELECT image_url FROM car_images WHERE car_id = ?');
    $img_stmt->execute([$id]);
    foreach ($img_stmt->fetchAll() as $img) {
        $path = __DIR__ . '/..' . $img['image_url'];
        if (file_exists($path)) @unlink($path);
    }

    $stmt = db()->prepare('DELETE FROM cars WHERE id = ?');
    $stmt->execute([$id]);

    if ($stmt->rowCount() === 0) fail('NOT_FOUND', 'السيارة غير موجودة', 404);

    log_activity((int)$user['id'], 'car_deleted', 'car', $id);
    success(null, 'تم حذف السيارة');
}
