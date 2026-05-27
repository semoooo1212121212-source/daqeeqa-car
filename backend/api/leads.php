<?php
/**
 * Leads API — Customer inquiries
 * POST is public (any visitor) | GET/PATCH/DELETE require admin
 */

require_once __DIR__ . '/helpers.php';

$method = get_method();
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;

switch ($method) {
    case 'POST':
        create_lead();
        break;

    case 'GET':
        require_auth();
        $id ? get_lead($id) : list_leads();
        break;

    case 'PATCH':
        require_auth();
        if (!$id) fail('MISSING_ID', 'المعرف مطلوب', 400);
        update_lead($id);
        break;

    case 'DELETE':
        require_auth(['super_admin', 'admin']);
        if (!$id) fail('MISSING_ID', 'المعرف مطلوب', 400);
        delete_lead($id);
        break;

    default:
        fail('METHOD_NOT_ALLOWED', 'الطريقة غير مسموحة', 405);
}

// ===== Create Lead (Public) =====
function create_lead() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    if (!check_rate_limit("lead_$ip", 10, 3600)) {
        fail('TOO_MANY_REQUESTS', 'عدد كبير من الاستفسارات، حاول لاحقاً', 429);
    }

    $data = get_json_input();
    validate($data, [
        'customer_name' => 'required|string|max:100',
        'customer_phone' => 'required|string|max:50|min:8',
        'message' => 'string|max:1000'
    ]);

    $stmt = db()->prepare('
        INSERT INTO leads (car_id, customer_name, customer_phone, message, source)
        VALUES (?, ?, ?, ?, ?)
    ');
    $stmt->execute([
        isset($data['car_id']) ? (int)$data['car_id'] : null,
        sanitize($data['customer_name']),
        sanitize($data['customer_phone']),
        isset($data['message']) ? sanitize($data['message']) : null,
        isset($data['source']) ? sanitize($data['source']) : 'website'
    ]);

    $lead_id = (int)db()->lastInsertId();
    log_activity(null, 'lead_created', 'lead', $lead_id);

    success(['id' => $lead_id], 'تم استلام طلبك، سنتواصل معك قريباً', 201);
}

// ===== List Leads (Admin) =====
function list_leads() {
    $where = [];
    $params = [];

    if (!empty($_GET['status'])) {
        $where[] = 'l.status = ?';
        $params[] = $_GET['status'];
    }

    $where_sql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
    $limit = min((int)($_GET['limit'] ?? 50), 100);
    $offset = max((int)($_GET['offset'] ?? 0), 0);

    $sql = "
        SELECT l.*, c.brand, c.model, c.year
        FROM leads l
        LEFT JOIN cars c ON c.id = l.car_id
        $where_sql
        ORDER BY l.created_at DESC
        LIMIT $limit OFFSET $offset
    ";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    success(['leads' => $stmt->fetchAll()]);
}

// ===== Get Single Lead =====
function get_lead(int $id) {
    $stmt = db()->prepare('
        SELECT l.*, c.brand, c.model, c.year
        FROM leads l
        LEFT JOIN cars c ON c.id = l.car_id
        WHERE l.id = ?
    ');
    $stmt->execute([$id]);
    $lead = $stmt->fetch();
    if (!$lead) fail('NOT_FOUND', 'الاستفسار غير موجود', 404);
    success(['lead' => $lead]);
}

// ===== Update Lead Status =====
function update_lead(int $id) {
    $user = require_auth();
    $data = get_json_input();

    if (empty($data['status']) || !in_array($data['status'], ['new', 'contacted', 'qualified', 'closed'])) {
        fail('INVALID_STATUS', 'حالة غير صحيحة', 400);
    }

    $stmt = db()->prepare('UPDATE leads SET status = ? WHERE id = ?');
    $stmt->execute([$data['status'], $id]);

    if ($stmt->rowCount() === 0) fail('NOT_FOUND', 'الاستفسار غير موجود', 404);

    log_activity((int)$user['id'], 'lead_updated', 'lead', $id, ['status' => $data['status']]);
    success(null, 'تم التحديث');
}

// ===== Delete Lead =====
function delete_lead(int $id) {
    $user = require_auth(['super_admin', 'admin']);
    $stmt = db()->prepare('DELETE FROM leads WHERE id = ?');
    $stmt->execute([$id]);
    if ($stmt->rowCount() === 0) fail('NOT_FOUND', 'الاستفسار غير موجود', 404);
    log_activity((int)$user['id'], 'lead_deleted', 'lead', $id);
    success(null, 'تم الحذف');
}
