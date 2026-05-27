<?php
/**
 * Finance Entities API — CRUD
 */

require_once __DIR__ . '/helpers.php';

$method = get_method();
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;

switch ($method) {
    case 'GET':
        list_entities();
        break;

    case 'POST':
        require_auth();
        create_entity();
        break;

    case 'PUT':
        require_auth();
        if (!$id) fail('MISSING_ID', 'المعرف مطلوب', 400);
        update_entity($id);
        break;

    case 'DELETE':
        require_auth();
        if (!$id) fail('MISSING_ID', 'المعرف مطلوب', 400);
        delete_entity($id);
        break;

    default:
        fail('METHOD_NOT_ALLOWED', 'الطريقة غير مسموحة', 405);
}

function list_entities() {
    $only_active = !isset($_GET['all']) || current_user() === null;
    $sql = 'SELECT * FROM finance_entities';
    if ($only_active) $sql .= ' WHERE is_active = 1';
    $sql .= ' ORDER BY display_order ASC, name ASC';
    $stmt = db()->query($sql);
    success(['entities' => $stmt->fetchAll()]);
}

function create_entity() {
    $user = require_auth();
    $data = get_json_input();

    validate($data, [
        'name' => 'required|string|max:200',
        'contact_phone' => 'max:50'
    ]);

    $stmt = db()->prepare('
        INSERT INTO finance_entities (name, logo_url, contact_phone, notes, is_active, display_order)
        VALUES (?, ?, ?, ?, ?, ?)
    ');
    $stmt->execute([
        sanitize($data['name']),
        isset($data['logo_url']) ? sanitize($data['logo_url']) : null,
        isset($data['contact_phone']) ? sanitize($data['contact_phone']) : null,
        isset($data['notes']) ? sanitize($data['notes']) : null,
        isset($data['is_active']) ? (int)$data['is_active'] : 1,
        (int)($data['display_order'] ?? 0)
    ]);

    $id = (int)db()->lastInsertId();
    log_activity((int)$user['id'], 'finance_created', 'finance_entity', $id);
    success(['id' => $id], 'تمت الإضافة', 201);
}

function update_entity(int $id) {
    $user = require_auth();
    $data = get_json_input();

    validate($data, ['name' => 'required|string|max:200']);

    // تحقق من وجود السجل أولاً
    $check = db()->prepare('SELECT id FROM finance_entities WHERE id = ?');
    $check->execute([$id]);
    $exists = $check->fetch();

    // لو ما موجود (ID من frontend مثل Date.now()) → نسوي INSERT جديد بدل ما نفشل
    if (!$exists) {
        $stmt = db()->prepare('
            INSERT INTO finance_entities (name, logo_url, contact_phone, notes, is_active, display_order)
            VALUES (?, ?, ?, ?, ?, ?)
        ');
        $stmt->execute([
            sanitize($data['name']),
            isset($data['logo_url']) ? sanitize($data['logo_url']) : null,
            isset($data['contact_phone']) ? sanitize($data['contact_phone']) : null,
            isset($data['notes']) ? sanitize($data['notes']) : null,
            isset($data['is_active']) ? (int)$data['is_active'] : 1,
            (int)($data['display_order'] ?? 0)
        ]);
        $new_id = (int)db()->lastInsertId();
        log_activity((int)$user['id'], 'finance_upserted', 'finance_entity', $new_id, ['original_id' => $id]);
        success(['id' => $new_id, 'created' => true], 'تمت الإضافة');
    }

    $stmt = db()->prepare('
        UPDATE finance_entities
        SET name = ?, logo_url = ?, contact_phone = ?, notes = ?, is_active = ?, display_order = ?
        WHERE id = ?
    ');
    $stmt->execute([
        sanitize($data['name']),
        isset($data['logo_url']) ? sanitize($data['logo_url']) : null,
        isset($data['contact_phone']) ? sanitize($data['contact_phone']) : null,
        isset($data['notes']) ? sanitize($data['notes']) : null,
        isset($data['is_active']) ? (int)$data['is_active'] : 1,
        (int)($data['display_order'] ?? 0),
        $id
    ]);

    log_activity((int)$user['id'], 'finance_updated', 'finance_entity', $id);
    success(['id' => $id, 'updated' => true], 'تم التحديث');
}

function delete_entity(int $id) {
    $user = require_auth();
    $stmt = db()->prepare('DELETE FROM finance_entities WHERE id = ?');
    $stmt->execute([$id]);
    if ($stmt->rowCount() === 0) fail('NOT_FOUND', 'الجهة غير موجودة', 404);
    log_activity((int)$user['id'], 'finance_deleted', 'finance_entity', $id);
    success(null, 'تم الحذف');
}
