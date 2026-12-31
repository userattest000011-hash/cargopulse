<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';

require_method('GET');
start_app_session();
rate_limit('public_track:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 30, 300);

$trackingId = strtoupper(str_field($_GET['tracking_id'] ?? '', 30));
if ($trackingId === '' || !preg_match('/^CP-\d{4}-\d{6}$/', $trackingId)) {
    json_error('Please enter a valid tracking ID (e.g. CP-2026-100001).', 422);
}

$stmt = db()->prepare('SELECT s.tracking_id, s.status, s.pickup_city, s.drop_city, s.distance_km, s.distance_source,
    s.expected_delivery_at, s.delivered_at, s.created_at, s.updated_at,
    t.company_name AS transporter_name
    FROM shipments s
    JOIN transporters t ON t.id = s.transporter_id
    WHERE s.tracking_id = ? LIMIT 1');
$stmt->execute([$trackingId]);
$shipment = $stmt->fetch();

if (!$shipment) {
    json_error('Shipment not found. Check the tracking ID and try again.', 404);
}

$timelineStmt = db()->prepare('SELECT status, note, created_at FROM tracking WHERE shipment_id = (SELECT id FROM shipments WHERE tracking_id = ? LIMIT 1) ORDER BY created_at ASC, id ASC');
$timelineStmt->execute([$trackingId]);
$timeline = $timelineStmt->fetchAll();

json_response([
    'ok' => true,
    'shipment' => [
        'tracking_id' => $shipment['tracking_id'],
        'status' => $shipment['status'],
        'pickup_city' => $shipment['pickup_city'],
        'drop_city' => $shipment['drop_city'],
        'distance_km' => (float)$shipment['distance_km'],
        'distance_source' => $shipment['distance_source'],
        'expected_delivery_at' => $shipment['expected_delivery_at'],
        'delivered_at' => $shipment['delivered_at'],
        'created_at' => $shipment['created_at'],
        'updated_at' => $shipment['updated_at'],
        'transporter_name' => $shipment['transporter_name'],
    ],
    'timeline' => $timeline,
]);
