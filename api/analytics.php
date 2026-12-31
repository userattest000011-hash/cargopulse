<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

require_method('GET');
$user = require_login();
$pdo = db();
$role = $user['role'];

$resp = ['ok' => true, 'role' => $role];

if ($role === 'admin') {
    $resp['summary'] = $pdo->query("SELECT
        COUNT(*) AS total_shipments,
        SUM(status='DELIVERED') AS delivered,
        SUM(status IN ('REQUESTED','ACCEPTED','ASSIGNED','PICKED_UP','IN_TRANSIT','OUT_FOR_DELIVERY')) AS active,
        COALESCE(SUM(total_amount),0) AS total_value,
        COALESCE(SUM(CASE WHEN status='DELIVERED' THEN total_amount ELSE 0 END),0) AS delivered_value
        FROM shipments")->fetch();
    $resp['status_counts'] = $pdo->query("SELECT status, COUNT(*) AS count FROM shipments GROUP BY status")->fetchAll();
    $resp['monthly'] = $pdo->query("SELECT DATE_FORMAT(created_at,'%Y-%m') AS month, COUNT(*) AS shipments, COALESCE(SUM(total_amount),0) AS revenue
        FROM shipments GROUP BY DATE_FORMAT(created_at,'%Y-%m') ORDER BY month DESC LIMIT 6")->fetchAll();
    $resp['on_time'] = $pdo->query("SELECT
        SUM(status='DELIVERED') AS delivered,
        SUM(status='DELIVERED' AND delivered_at IS NOT NULL AND expected_delivery_at IS NOT NULL AND delivered_at <= expected_delivery_at) AS on_time
        FROM shipments")->fetch();
} elseif ($role === 'customer') {
    $stmt = $pdo->prepare("SELECT
        COUNT(*) AS total_shipments,
        SUM(status='DELIVERED') AS delivered,
        SUM(status IN ('REQUESTED','ACCEPTED','ASSIGNED','PICKED_UP','IN_TRANSIT','OUT_FOR_DELIVERY')) AS active,
        COALESCE(SUM(total_amount),0) AS total_spend
        FROM shipments WHERE customer_id=?");
    $stmt->execute([(int)$user['id']]);
    $resp['summary'] = $stmt->fetch();
    $stmt = $pdo->prepare("SELECT status, COUNT(*) AS count FROM shipments WHERE customer_id=? GROUP BY status");
    $stmt->execute([(int)$user['id']]);
    $resp['status_counts'] = $stmt->fetchAll();
    $stmt = $pdo->prepare("SELECT DATE_FORMAT(created_at,'%Y-%m') AS month, COUNT(*) AS shipments, COALESCE(SUM(total_amount),0) AS spend
        FROM shipments WHERE customer_id=? GROUP BY DATE_FORMAT(created_at,'%Y-%m') ORDER BY month DESC LIMIT 6");
    $stmt->execute([(int)$user['id']]);
    $resp['monthly'] = $stmt->fetchAll();
    $stmt = $pdo->prepare("SELECT SUM(status='DELIVERED') AS delivered,
        SUM(status='DELIVERED' AND delivered_at IS NOT NULL AND expected_delivery_at IS NOT NULL AND delivered_at <= expected_delivery_at) AS on_time
        FROM shipments WHERE customer_id=?");
    $stmt->execute([(int)$user['id']]);
    $resp['on_time'] = $stmt->fetch();
} elseif ($role === 'transporter') {
    $t = get_transporter_by_user_id((int)$user['id']);
    if (!$t) json_error('Transporter not found.', 404);
    $tid = (int)$t['id'];
    $stmt = $pdo->prepare("SELECT
        COUNT(*) AS total_shipments,
        SUM(status='DELIVERED') AS delivered,
        SUM(status IN ('REQUESTED','ACCEPTED','ASSIGNED','PICKED_UP','IN_TRANSIT','OUT_FOR_DELIVERY')) AS active,
        COALESCE(SUM(CASE WHEN status='DELIVERED' THEN total_amount ELSE 0 END),0) AS earnings,
        COALESCE(SUM(total_amount),0) AS booked_value
        FROM shipments WHERE transporter_id=?");
    $stmt->execute([$tid]);
    $resp['summary'] = $stmt->fetch();
    $stmt = $pdo->prepare("SELECT status, COUNT(*) AS count FROM shipments WHERE transporter_id=? GROUP BY status");
    $stmt->execute([$tid]);
    $resp['status_counts'] = $stmt->fetchAll();
    $stmt = $pdo->prepare("SELECT DATE_FORMAT(created_at,'%Y-%m') AS month, COUNT(*) AS shipments, COALESCE(SUM(CASE WHEN status='DELIVERED' THEN total_amount ELSE 0 END),0) AS earnings
        FROM shipments WHERE transporter_id=? GROUP BY DATE_FORMAT(created_at,'%Y-%m') ORDER BY month DESC LIMIT 6");
    $stmt->execute([$tid]);
    $resp['monthly'] = $stmt->fetchAll();
    $stmt = $pdo->prepare("SELECT SUM(status='DELIVERED') AS delivered,
        SUM(status='DELIVERED' AND delivered_at IS NOT NULL AND expected_delivery_at IS NOT NULL AND delivered_at <= expected_delivery_at) AS on_time
        FROM shipments WHERE transporter_id=?");
    $stmt->execute([$tid]);
    $resp['on_time'] = $stmt->fetch();
} elseif ($role === 'driver') {
    $d = get_driver_by_user_id((int)$user['id']);
    if (!$d) json_error('Driver not found.', 404);
    $stmt = $pdo->prepare("SELECT COUNT(*) total_shipments, SUM(status='DELIVERED') delivered,
        SUM(status IN ('ASSIGNED','PICKED_UP','IN_TRANSIT','OUT_FOR_DELIVERY')) active
        FROM shipments WHERE driver_id=?");
    $stmt->execute([(int)$d['id']]);
    $resp['summary'] = $stmt->fetch();
    $resp['status_counts'] = [];
    $resp['monthly'] = [];
    $resp['on_time'] = ['delivered'=>0,'on_time'=>0];
} else {
    json_error('Forbidden.', 403);
}

json_response($resp);
