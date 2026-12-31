<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';

require_method('POST');
$user = require_role('driver');
$driver = get_driver_by_user_id((int)$user['id']);
if (!$driver) json_error('Driver profile not found.', 404);

$body = get_json_body();
require_csrf($body);

$shipmentId = int_field($body['shipment_id'] ?? 0, 0);
$lat = float_field($body['lat'] ?? 999, 999);
$lng = float_field($body['lng'] ?? 999, 999);
$speed = array_key_exists('speed_kmph', $body) ? float_field($body['speed_kmph'], 0) : null;
$heading = array_key_exists('heading_deg', $body) ? float_field($body['heading_deg'], 0) : null;

if ($shipmentId <= 0) json_error('shipment_id is required.', 422);
if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) json_error('Invalid coordinates.', 422);

$pdo = db();
$stmt = $pdo->prepare("SELECT s.id, s.tracking_id, s.customer_id, s.transporter_id, s.driver_id, s.status, t.user_id AS transporter_user_id
    FROM shipments s JOIN transporters t ON t.id = s.transporter_id
    WHERE s.id = ? AND s.driver_id = ? LIMIT 1");
$stmt->execute([$shipmentId, (int)$driver['id']]);
$shipment = $stmt->fetch();
if (!$shipment) json_error('Shipment not found or not assigned to you.', 404);

$activeStatuses = ['ASSIGNED','PICKED_UP','IN_TRANSIT','OUT_FOR_DELIVERY'];
if (!in_array($shipment['status'], $activeStatuses, true)) {
    json_error('Location sharing is only allowed during an active trip.', 409);
}

// Rate limit: max once per 10 seconds per driver+shipment
rate_limit('loc:' . $driver['id'] . ':' . $shipmentId, 1, 10);

$ins = $pdo->prepare('INSERT INTO locations (shipment_id, driver_id, lat, lng, speed_kmph, heading_deg) VALUES (?, ?, ?, ?, ?, ?)');
$ins->execute([$shipmentId, (int)$driver['id'], $lat, $lng, $speed, $heading]);

$payload = [
    'shipment_id' => $shipmentId,
    'tracking_id' => $shipment['tracking_id'],
    'lat' => $lat,
    'lng' => $lng,
    'speed_kmph' => $speed,
    'heading_deg' => $heading,
    'recorded_at' => date('Y-m-d H:i:s'),
];

$recipients = array_unique([(int)$shipment['customer_id'], (int)$shipment['transporter_user_id'], (int)$user['id']]);
foreach ($recipients as $rid) {
    emit_event($rid, 'location.update', $payload, $shipmentId);
}

json_response(['ok' => true, 'message' => 'Location updated.']);
