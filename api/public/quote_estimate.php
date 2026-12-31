<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../pricing.php';

require_method('POST');
start_app_session();
rate_limit('public_quote:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 30, 300);

$body = get_json_body();
require_csrf($body);

$actualKg = float_field($body['actual_kg'] ?? 0, 0);
$length = float_field($body['length_cm'] ?? 0, 0);
$width = float_field($body['width_cm'] ?? 0, 0);
$height = float_field($body['height_cm'] ?? 0, 0);
$packages = max(1, int_field($body['packages'] ?? 1, 1));
$distanceKm = float_field($body['distance_km'] ?? 0, 0);
$isExpress = !empty($body['is_express']);
$materialId = int_field($body['material_id'] ?? 0, 0);

if ($actualKg <= 0 || $actualKg > 100000) {
    json_error('Enter a valid weight (kg).', 422);
}
if ($distanceKm <= 0 || $distanceKm > 10000) {
    json_error('Enter a valid distance (km).', 422);
}
if ($length < 0 || $width < 0 || $height < 0) {
    json_error('Dimensions cannot be negative.', 422);
}

$materialSurchargePercent = 0.0;
$materialName = 'General Goods';
if ($materialId > 0) {
    $stmt = db()->prepare('SELECT name, surcharge_percent FROM materials WHERE id = ? AND is_active = 1 LIMIT 1');
    $stmt->execute([$materialId]);
    $mat = $stmt->fetch();
    if ($mat) {
        $materialName = $mat['name'];
        $materialSurchargePercent = (float)$mat['surcharge_percent'];
    }
}

$breakdown = calculate_quote_breakdown([
    'actual_kg' => $actualKg,
    'length_cm' => $length,
    'width_cm' => $width,
    'height_cm' => $height,
    'packages' => $packages,
    'distance_km' => $distanceKm,
    'distance_source' => 'user_entered',
    'rate_per_tonne_km' => 150.0,
    'base_fee' => 300.0,
    'min_charge' => 500.0,
    'material_surcharge_percent' => $materialSurchargePercent,
    'material_name' => $materialName,
    'is_express' => $isExpress,
    'express_surcharge_percent' => 15.0,
]);

$breakdown['is_estimate'] = true;
$breakdown['note'] = 'Indicative estimate using default rates. Sign in to compare real transporter quotes.';

json_response(['ok' => true, 'estimate' => $breakdown]);
