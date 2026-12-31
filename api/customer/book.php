<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../pricing.php';

require_method('POST');
$user = require_role('customer');
$body = get_json_body();
require_csrf($body);

$pickupAddress = str_field($body['pickup_address'] ?? '', 255);
$dropAddress = str_field($body['drop_address'] ?? '', 255);
$pickupCity = str_field($body['pickup_city'] ?? '', 80);
$dropCity = str_field($body['drop_city'] ?? '', 80);
$pickupLat = float_field($body['pickup_lat'] ?? 0, 0);
$pickupLng = float_field($body['pickup_lng'] ?? 0, 0);
$dropLat = float_field($body['drop_lat'] ?? 0, 0);
$dropLng = float_field($body['drop_lng'] ?? 0, 0);
$actualKg = float_field($body['actual_kg'] ?? 0, 0);
$length = float_field($body['length_cm'] ?? 0, 0);
$width = float_field($body['width_cm'] ?? 0, 0);
$height = float_field($body['height_cm'] ?? 0, 0);
$packages = max(1, int_field($body['packages'] ?? 1, 1));
$materialId = int_field($body['material_id'] ?? 0, 0);
$isExpress = !empty($body['is_express']);
$vehicleId = int_field($body['vehicle_id'] ?? 0, 0);
$notes = str_field($body['notes'] ?? '', 500);

if ($pickupAddress === '' || $dropAddress === '') json_error('Pickup and drop addresses are required.', 422);
if ($pickupLat < -90 || $pickupLat > 90 || $dropLat < -90 || $dropLat > 90 || $pickupLng < -180 || $pickupLng > 180 || $dropLng < -180 || $dropLng > 180) {
    json_error('Coordinates out of range.', 422);
}
if ($pickupLat == 0.0 && $pickupLng == 0.0) json_error('Please select a pickup location on the map.', 422);
if ($dropLat == 0.0 && $dropLng == 0.0) json_error('Please select a drop location on the map.', 422);
if ($actualKg <= 0 || $actualKg > 100000) json_error('Enter a valid actual weight (kg).', 422);
if ($length < 0 || $width < 0 || $height < 0) json_error('Dimensions cannot be negative.', 422);
if ($vehicleId <= 0) json_error('Please select a transporter offer.', 422);

$pdo = db();

$materialName = 'General Goods';
$materialSurchargePercent = 0.0;
if ($materialId > 0) {
    $m = $pdo->prepare('SELECT id, name, surcharge_percent FROM materials WHERE id = ? AND is_active = 1 LIMIT 1');
    $m->execute([$materialId]);
    $mat = $m->fetch();
    if (!$mat) json_error('Invalid material.', 422);
    $materialName = $mat['name'];
    $materialSurchargePercent = (float)$mat['surcharge_percent'];
} else {
    $materialId = null;
}

$distance = get_distance_km($pickupLat, $pickupLng, $dropLat, $dropLng);
$distanceKm = (float)$distance['distance_km'];
$distanceSource = (string)$distance['source'];

$volDiv = (float)get_setting('volumetric_divisor', '5000');
if ($volDiv <= 0) $volDiv = 5000.0;
$volumetricKg = ($length * $width * $height * $packages) / $volDiv;
$chargeableKg = max($actualKg, $volumetricKg);

// Load vehicle and verify eligibility (server-side)
$vStmt = $pdo->prepare("SELECT v.*, t.id AS transporter_id, t.company_name AS transporter_name, t.user_id AS transporter_user_id
    FROM vehicles v
    JOIN transporters t ON t.id = v.transporter_id
    JOIN users u ON u.id = t.user_id
    WHERE v.id = ? AND v.status = 'active' AND t.approved_at IS NOT NULL AND u.status = 'active'
    LIMIT 1");
$vStmt->execute([$vehicleId]);
$vehicle = $vStmt->fetch();
if (!$vehicle) json_error('Selected vehicle is not available.', 422);
if ((float)$vehicle['capacity_kg'] < $chargeableKg) {
    json_error('Selected vehicle does not have enough capacity for this shipment.', 422);
}

// Resolve rate (same priority as quote)
$rateStmt = $pdo->prepare('SELECT * FROM rates
    WHERE transporter_id = ? AND is_active = 1
      AND (vehicle_id = ? OR vehicle_id IS NULL)
      AND (material_id = ? OR material_id IS NULL)
    ORDER BY (vehicle_id = ?) DESC, (material_id = ?) DESC, id DESC
    LIMIT 1');
$rateStmt->execute([(int)$vehicle['transporter_id'], $vehicleId, $materialId, $vehicleId, $materialId]);
$rateRow = $rateStmt->fetch();

$ratePerTonneKm = $rateRow ? (float)$rateRow['rate_per_tonne_km'] : (float)$vehicle['rate_per_tonne_km'];
$baseFee = $rateRow ? (float)$rateRow['base_fee'] : (float)$vehicle['base_fee'];
$minCharge = $rateRow ? (float)$rateRow['min_charge'] : (float)$vehicle['min_charge'];
$expressPct = $rateRow ? (float)$rateRow['express_surcharge_percent'] : 15.0;

$breakdown = calculate_quote_breakdown([
    'actual_kg' => $actualKg,
    'length_cm' => $length,
    'width_cm' => $width,
    'height_cm' => $height,
    'packages' => $packages,
    'distance_km' => $distanceKm,
    'distance_source' => $distanceSource,
    'rate_per_tonne_km' => $ratePerTonneKm,
    'base_fee' => $baseFee,
    'min_charge' => $minCharge,
    'material_surcharge_percent' => $materialSurchargePercent,
    'material_name' => $materialName,
    'is_express' => $isExpress,
    'express_surcharge_percent' => $expressPct,
    'vehicle_id' => (int)$vehicle['id'],
    'vehicle_name' => $vehicle['name'],
    'vehicle_type' => $vehicle['vehicle_type'],
    'transporter_id' => (int)$vehicle['transporter_id'],
    'transporter_name' => $vehicle['transporter_name'],
    'avg_speed_kmph' => (float)$vehicle['avg_speed_kmph'],
]);

$trackingId = generate_tracking_id();
$otp = generate_otp();
$total = (float)$breakdown['total'];
$etaHours = $breakdown['eta_hours'] ?? null;
$expectedDeliveryAt = $etaHours ? date('Y-m-d H:i:s', time() + (int)ceil($etaHours * 3600)) : null;

$pdo->beginTransaction();
try {
    $ins = $pdo->prepare('INSERT INTO shipments (
        tracking_id, customer_id, transporter_id, vehicle_id, material_id,
        pickup_address, pickup_city, pickup_lat, pickup_lng,
        drop_address, drop_city, drop_lat, drop_lng,
        distance_km, distance_source, actual_weight_kg, length_cm, width_cm, height_cm, packages,
        chargeable_weight_kg, is_express, price_breakdown_json, total_amount, status, delivery_otp, expected_delivery_at, notes
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $ins->execute([
        $trackingId,
        (int)$user['id'],
        (int)$vehicle['transporter_id'],
        (int)$vehicle['id'],
        $materialId,
        $pickupAddress,
        $pickupCity ?: null,
        $pickupLat,
        $pickupLng,
        $dropAddress,
        $dropCity ?: null,
        $dropLat,
        $dropLng,
        $distanceKm,
        $distanceSource,
        $actualKg,
        $length,
        $width,
        $height,
        $packages,
        $chargeableKg,
        $isExpress ? 1 : 0,
        json_encode($breakdown, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        $total,
        'REQUESTED',
        $otp,
        $expectedDeliveryAt,
        $notes ?: null,
    ]);
    $shipmentId = (int)$pdo->lastInsertId();

    $track = $pdo->prepare('INSERT INTO tracking (shipment_id, status, note, lat, lng, actor_user_id) VALUES (?, ?, ?, ?, ?, ?)');
    $track->execute([$shipmentId, 'REQUESTED', 'Booking created by customer', $pickupLat, $pickupLng, (int)$user['id']]);

    // Notify transporter
    notify_user((int)$vehicle['transporter_user_id'], 'new_booking', 'New booking request', "New booking {$trackingId} ({$pickupCity} to {$dropCity}) is waiting for your action.", $shipmentId);
    emit_event((int)$vehicle['transporter_user_id'], 'shipment.created', [
        'shipment_id' => $shipmentId,
        'tracking_id' => $trackingId,
        'status' => 'REQUESTED',
    ], $shipmentId);

    // Notify customer
    notify_user((int)$user['id'], 'booking_created', 'Booking placed', "Your booking {$trackingId} was created and sent to {$vehicle['transporter_name']}.", $shipmentId);

    audit_log_action((int)$user['id'], 'shipment.created', 'shipment', $shipmentId, [
        'tracking_id' => $trackingId,
        'transporter_id' => (int)$vehicle['transporter_id'],
        'vehicle_id' => (int)$vehicle['id'],
        'total' => $total,
    ]);

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    json_error('Could not create booking. Please try again.', 500);
}

json_response([
    'ok' => true,
    'message' => 'Booking created successfully.',
    'shipment' => [
        'id' => $shipmentId,
        'tracking_id' => $trackingId,
        'status' => 'REQUESTED',
        'total_amount' => $total,
        'distance_km' => $distanceKm,
        'distance_source' => $distanceSource,
        'expected_delivery_at' => $expectedDeliveryAt,
    ],
], 201);
