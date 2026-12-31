<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';

$user = require_role('admin');

if (request_method() === 'GET') {
    $stmt = db()->query("SELECT t.id, t.company_name, t.city, t.gst_number, t.license_number, t.approved_at, t.created_at,
        u.id AS user_id, u.name, u.email, u.phone, u.status
        FROM transporters t JOIN users u ON u.id = t.user_id
        ORDER BY (t.approved_at IS NULL) DESC, t.created_at DESC");
    $rows = $stmt->fetchAll();
    json_response(['ok' => true, 'transporters' => $rows]);
}

if (request_method() === 'POST') {
    $body = get_json_body();
    require_csrf($body);
    $transporterId = int_field($body['transporter_id'] ?? 0);
    $action = str_field($body['action'] ?? '', 20);
    if ($transporterId <= 0 || !in_array($action, ['approve', 'reject'], true)) {
        json_error('Invalid request.', 422);
    }

    $stmt = db()->prepare('SELECT t.id, t.user_id, t.company_name, t.approved_at FROM transporters t WHERE t.id = ? LIMIT 1');
    $stmt->execute([$transporterId]);
    $t = $stmt->fetch();
    if (!$t) {
        json_error('Transporter not found.', 404);
    }

    if ($action === 'approve') {
        $upd = db()->prepare('UPDATE transporters SET approved_at = NOW(), approved_by = ? WHERE id = ?');
        $upd->execute([(int)$user['id'], $transporterId]);
        $upd2 = db()->prepare("UPDATE users SET status = 'active' WHERE id = ?");
        $upd2->execute([(int)$t['user_id']]);
        audit_log_action((int)$user['id'], 'transporter.approved', 'transporter', $transporterId, ['company_name' => $t['company_name']]);
        notify_user((int)$t['user_id'], 'account', 'Account approved', 'Your transporter account has been approved. You can now manage vehicles and accept bookings.');
        json_response(['ok' => true, 'message' => 'Transporter approved.']);
    }

    $upd = db()->prepare('UPDATE transporters SET approved_at = NULL, approved_by = ? WHERE id = ?');
    $upd->execute([(int)$user['id'], $transporterId]);
    $upd2 = db()->prepare("UPDATE users SET status = 'rejected' WHERE id = ?");
    $upd2->execute([(int)$t['user_id']]);
    audit_log_action((int)$user['id'], 'transporter.rejected', 'transporter', $transporterId, ['company_name' => $t['company_name']]);
    notify_user((int)$t['user_id'], 'account', 'Account rejected', 'Your transporter account was not approved. Please contact support for details.');
    json_response(['ok' => true, 'message' => 'Transporter rejected.']);
}

json_error('Method not allowed.', 405);
