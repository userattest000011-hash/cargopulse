<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';

require_method('GET');
$user = require_role('customer');

$stmt = db()->prepare("SELECT
    COUNT(*) AS total,
    SUM(status IN ('REQUESTED','ACCEPTED','ASSIGNED','PICKED_UP','IN_TRANSIT','OUT_FOR_DELIVERY')) AS active,
    SUM(status='DELIVERED') AS delivered,
    COALESCE(SUM(total_amount),0) AS total_spend
    FROM shipments WHERE customer_id = ?");
$stmt->execute([(int)$user['id']]);
$stats = $stmt->fetch();

$recent = db()->prepare('SELECT s.tracking_id, s.status, s.pickup_city, s.drop_city, s.total_amount, s.created_at, s.expected_delivery_at,
    t.company_name AS transporter_name
    FROM shipments s JOIN transporters t ON t.id = s.transporter_id
    WHERE s.customer_id = ? ORDER BY s.created_at DESC LIMIT 6');
$recent->execute([(int)$user['id']]);
$rows = $recent->fetchAll();

json_response(['ok' => true, 'stats' => $stats, 'recent_shipments' => $rows]);
