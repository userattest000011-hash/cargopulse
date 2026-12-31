<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

require_method('GET');
$user = require_login();
$shipmentId = int_field($_GET['shipment_id'] ?? 0, 0);
if ($shipmentId <= 0) json_error('shipment_id is required.', 422);

$pdo = db();
$stmt = $pdo->prepare("SELECT s.*, t.company_name AS transporter_name, t.user_id AS transporter_user_id,
        cu.name AS customer_name, du.name AS driver_name, du.user_id AS driver_user_id,
        v.name AS vehicle_name, v.reg_number AS vehicle_reg
    FROM shipments s
    JOIN transporters t ON t.id = s.transporter_id
    JOIN users cu ON cu.id = s.customer_id
    LEFT JOIN drivers d ON d.id = s.driver_id
    LEFT JOIN users du ON du.id = d.user_id
    LEFT JOIN vehicles v ON v.id = s.vehicle_id
    WHERE s.id = ? LIMIT 1");
$stmt->execute([$shipmentId]);
$s = $stmt->fetch();
if (!$s) json_error('Shipment not found.', 404);

$uid = (int)$user['id'];
$allowed = $uid === (int)$s['customer_id'] || $uid === (int)$s['transporter_user_id'] || (!empty($s['driver_user_id']) && $uid === (int)$s['driver_user_id']) || $user['role'] === 'admin';
if (!$allowed) json_error('Forbidden.', 403);

$trackStmt = $pdo->prepare('SELECT status, note, lat, lng, created_at FROM tracking WHERE shipment_id = ? ORDER BY created_at ASC, id ASC');
$trackStmt->execute([$shipmentId]);
$timeline = $trackStmt->fetchAll();

$locStmt = $pdo->prepare('SELECT lat, lng, speed_kmph, heading_deg, recorded_at FROM locations WHERE shipment_id = ? ORDER BY recorded_at DESC, id DESC LIMIT 1');
$locStmt->execute([$shipmentId]);
$loc = $locStmt->fetch();

$delayed = false;
if (!empty($s['expected_delivery_at']) && !in_array($s['status'], ['DELIVERED','CANCELLED','REJECTED'], true)) {
    $delayed = strtotime((string)$s['expected_delivery_at']) < time();
}

json_response([
    'ok' => true,
    'shipment' => [
        'id' => (int)$s['id'],
        'tracking_id' => $s['tracking_id'],
        'status' => $s['status'],
        'pickup_address' => $s['pickup_address'],
        'pickup_city' => $s['pickup_city'],
        'pickup_lat' => (float)$s['pickup_lat'],
        'pickup_lng' => (float)$s['pickup_lng'],
        'drop_address' => $s['drop_address'],
        'drop_city' => $s['drop_city'],
        'drop_lat' => (float)$s['drop_lat'],
        'drop_lng' => (float)$s['drop_lng'],
        'distance_km' => (float)$s['distance_km'],
        'distance_source' => $s['distance_source'],
        'total_amount' => (float)$s['total_amount'],
        'expected_delivery_at' => $s['expected_delivery_at'],
        'delivered_at' => $s['delivered_at'],
        'transporter_name' => $s['transporter_name'],
        'customer_name' => $s['customer_name'],
        'driver_name' => $s['driver_name'],
        'vehicle_name' => $s['vehicle_name'],
        'vehicle_reg' => $s['vehicle_reg'],
        'delayed' => $delayed,
    ],
    'timeline' => $timeline,
    'location' => $loc ?: null,
]);
