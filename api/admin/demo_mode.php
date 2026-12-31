<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';

$user = require_role('admin');
$pdo = db();

if (request_method() === 'GET') {
    $stmt = $pdo->query("SELECT s.id, s.tracking_id, s.status, s.pickup_lat, s.pickup_lng, s.drop_lat, s.drop_lng, s.pickup_city, s.drop_city,
            s.expected_delivery_at, t.company_name AS transporter_name,
            (SELECT COUNT(*) FROM locations l WHERE l.shipment_id = s.id) AS location_count
        FROM shipments s
        JOIN transporters t ON t.id = s.transporter_id
        WHERE s.status IN ('ASSIGNED','PICKED_UP','IN_TRANSIT','OUT_FOR_DELIVERY')
        ORDER BY s.created_at DESC");
    json_response(['ok' => true, 'shipments' => $stmt->fetchAll()]);
}

require_method('POST');
$body = get_json_body();
require_csrf($body);
$shipmentId = int_field($body['shipment_id'] ?? 0, 0);
if ($shipmentId <= 0) json_error('shipment_id is required.', 422);

$stmt = $pdo->prepare("SELECT s.id, s.tracking_id, s.customer_id, s.transporter_id, s.driver_id, s.status,
        s.pickup_lat, s.pickup_lng, s.drop_lat, s.drop_lng, t.user_id AS transporter_user_id, d.user_id AS driver_user_id
    FROM shipments s
    JOIN transporters t ON t.id = s.transporter_id
    LEFT JOIN drivers d ON d.id = s.driver_id
    WHERE s.id = ? LIMIT 1");
$stmt->execute([$shipmentId]);
$s = $stmt->fetch();
if (!$s) json_error('Shipment not found.', 404);

$active = ['ASSIGNED','PICKED_UP','IN_TRANSIT','OUT_FOR_DELIVERY'];
if (!in_array($s['status'], $active, true)) {
    json_error('Demo simulation is only available for active shipments.', 409);
}

// Determine progress based on number of simulated points
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM locations WHERE shipment_id = ?");
$countStmt->execute([$shipmentId]);
$count = (int)$countStmt->fetchColumn();
$steps = max(20, 20); // 20 steps to complete
$progress = min(1.0, ($count + 1) / $steps);

// Linear interpolation from pickup to drop
$lat = (float)$s['pickup_lat'] + (((float)$s['drop_lat'] - (float)$s['pickup_lat']) * $progress);
$lng = (float)$s['pickup_lng'] + (((float)$s['drop_lng'] - (float)$s['pickup_lng']) * $progress);

$driverId = !empty($s['driver_id']) ? (int)$s['driver_id'] : null;
if ($driverId === null) {
    // fallback: no driver assigned; still store location with driver_id 0? can't because FK.
    // Use the assigned driver or skip. But active shipments should have driver in normal flow.
    json_error('Shipment has no assigned driver. Assign a driver first.', 422);
}

$ins = $pdo->prepare('INSERT INTO locations (shipment_id, driver_id, lat, lng, speed_kmph, heading_deg, recorded_at) VALUES (?, ?, ?, ?, ?, ?, NOW())');
$ins->execute([$shipmentId, $driverId, $lat, $lng, 42.0, 0]);

$payload = [
    'shipment_id' => $shipmentId,
    'tracking_id' => $s['tracking_id'],
    'lat' => $lat,
    'lng' => $lng,
    'speed_kmph' => 42.0,
    'heading_deg' => 0,
    'recorded_at' => date('Y-m-d H:i:s'),
    'simulated' => true,
    'progress' => round($progress, 3),
];

$recipients = array_unique(array_filter([
    (int)$s['customer_id'],
    (int)$s['transporter_user_id'],
    !empty($s['driver_user_id']) ? (int)$s['driver_user_id'] : null,
    (int)$user['id'],
]));
foreach ($recipients as $rid) {
    emit_event($rid, 'location.update', $payload, $shipmentId);
}

audit_log_action((int)$user['id'], 'demo.location_step', 'shipment', $shipmentId, ['progress' => $progress, 'simulated' => true]);

json_response(['ok' => true, 'message' => 'Simulated location updated.', 'simulated' => true, 'progress' => $progress, 'location' => $payload]);
