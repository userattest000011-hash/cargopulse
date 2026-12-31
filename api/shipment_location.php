<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

require_method('GET');
$user = require_login();
$shipmentId = int_field($_GET['shipment_id'] ?? 0, 0);
if ($shipmentId <= 0) json_error('shipment_id is required.', 422);

$pdo = db();
$stmt = $pdo->prepare("SELECT s.id, s.tracking_id, s.customer_id, s.transporter_id, s.driver_id, s.status,
        s.pickup_lat, s.pickup_lng, s.drop_lat, s.drop_lng, s.pickup_city, s.drop_city, s.expected_delivery_at,
        t.user_id AS transporter_user_id, d.user_id AS driver_user_id
    FROM shipments s
    JOIN transporters t ON t.id = s.transporter_id
    LEFT JOIN drivers d ON d.id = s.driver_id
    WHERE s.id = ? LIMIT 1");
$stmt->execute([$shipmentId]);
$s = $stmt->fetch();
if (!$s) json_error('Shipment not found.', 404);

$uid = (int)$user['id'];
$allowed = $uid === (int)$s['customer_id'] || $uid === (int)$s['transporter_user_id'] || (!empty($s['driver_user_id']) && $uid === (int)$s['driver_user_id']) || $user['role'] === 'admin';
if (!$allowed) json_error('Forbidden.', 403);

$locStmt = $pdo->prepare('SELECT lat, lng, speed_kmph, heading_deg, recorded_at FROM locations WHERE shipment_id = ? ORDER BY recorded_at DESC, id DESC LIMIT 1');
$locStmt->execute([$shipmentId]);
$loc = $locStmt->fetch();

json_response([
    'ok' => true,
    'shipment' => [
        'id' => (int)$s['id'],
        'tracking_id' => $s['tracking_id'],
        'status' => $s['status'],
        'pickup_lat' => (float)$s['pickup_lat'],
        'pickup_lng' => (float)$s['pickup_lng'],
        'drop_lat' => (float)$s['drop_lat'],
        'drop_lng' => (float)$s['drop_lng'],
        'pickup_city' => $s['pickup_city'],
        'drop_city' => $s['drop_city'],
        'expected_delivery_at' => $s['expected_delivery_at'],
    ],
    'location' => $loc ?: null,
]);
