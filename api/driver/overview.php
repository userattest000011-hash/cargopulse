<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';

require_method('GET');
$user = require_role('driver');
$driver = get_driver_by_user_id((int)$user['id']);
if (!$driver) {
    json_error('Driver profile not found.', 404);
}

$stmt = db()->prepare("SELECT
    COUNT(*) AS total,
    SUM(status IN ('ASSIGNED','PICKED_UP','IN_TRANSIT','OUT_FOR_DELIVERY')) AS active,
    SUM(status='DELIVERED') AS delivered
    FROM shipments WHERE driver_id = ?");
$stmt->execute([(int)$driver['id']]);
$stats = $stmt->fetch();

$recent = db()->prepare('SELECT s.tracking_id, s.status, s.pickup_city, s.drop_city, s.expected_delivery_at, s.created_at
    FROM shipments s WHERE s.driver_id = ? ORDER BY s.created_at DESC LIMIT 6');
$recent->execute([(int)$driver['id']]);
$rows = $recent->fetchAll();

json_response([
    'ok' => true,
    'driver' => [
        'id' => (int)$driver['id'],
        'name' => $user['name'],
        'transporter_name' => $driver['transporter_name'],
        'is_available' => (bool)$driver['is_available'],
    ],
    'stats' => $stats,
    'recent_shipments' => $rows,
]);
