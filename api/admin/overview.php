<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';

require_method('GET');
$user = require_role('admin');

$pdo = db();
$counts = [
    'users' => (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'customers' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='customer'")->fetchColumn(),
    'transporters' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='transporter'")->fetchColumn(),
    'drivers' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='driver'")->fetchColumn(),
    'pending_transporters' => (int)$pdo->query("SELECT COUNT(*) FROM transporters t JOIN users u ON u.id=t.user_id WHERE t.approved_at IS NULL")->fetchColumn(),
    'shipments' => (int)$pdo->query('SELECT COUNT(*) FROM shipments')->fetchColumn(),
    'active_shipments' => (int)$pdo->query("SELECT COUNT(*) FROM shipments WHERE status IN ('REQUESTED','ACCEPTED','ASSIGNED','PICKED_UP','IN_TRANSIT','OUT_FOR_DELIVERY')")->fetchColumn(),
    'delivered' => (int)$pdo->query("SELECT COUNT(*) FROM shipments WHERE status='DELIVERED'")->fetchColumn(),
];

$recent = $pdo->query('SELECT s.id, s.tracking_id, s.status, s.total_amount, s.pickup_city, s.drop_city, s.created_at,
    u.name AS customer_name, t.company_name AS transporter_name
    FROM shipments s
    JOIN users u ON u.id = s.customer_id
    JOIN transporters t ON t.id = s.transporter_id
    ORDER BY s.created_at DESC LIMIT 8')->fetchAll();

json_response([
    'ok' => true,
    'counts' => $counts,
    'recent_shipments' => $recent,
]);
