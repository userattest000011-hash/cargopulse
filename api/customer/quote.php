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

if ($pickupAddress === '' || $dropAddress === '') json_error('Pickup and drop addresses are required.', 422);
if (!is_finite($pickupLat) || !is_finite($pickupLng) || !is_finite($dropLat) || !is_finite($dropLng)) json_error('Invalid coordinates.', 422);
if ($pickupLat < -90 || $pickupLat > 90 || $dropLat < -90 || $dropLat > 90 || $pickupLng < -180 || $pickupLng > 180 || $dropLng < -180 || $dropLng > 180) {
    json_error('Coordinates out of range.', 422);
}
if ($pickupLat == 0.0 && $pickupLng == 0.0) json_error('Please select a pickup location on the map.', 422);
if ($dropLat == 0.0 && $dropLng == 0.0) json_error('Please select a drop location on the map.', 422);
if ($actualKg <= 0 || $actualKg > 100000) json_error('Enter a valid actual weight (kg).', 422);
if ($length < 0 || $width < 0 || $height < 0) json_error('Dimensions cannot be negative.', 422);
if ($packages < 1 || $packages > 10000) json_error('Packages must be at least 1.', 422);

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

// Compute chargeable weight for capacity check
$volDiv = (float)get_setting('volumetric_divisor', '5000');
if ($volDiv <= 0) $volDiv = 5000.0;
$volumetricKg = ($length * $width * $height * $packages) / $volDiv;
$chargeableKg = max($actualKg, $volumetricKg);

// Find eligible vehicles from approved transporters
$stmt = $pdo->prepare("SELECT v.*, t.id AS transporter_id, t.company_name AS transporter_name, t.city AS transporter_city,
        COALESCE(AVG(r.rating), 0) AS avg_rating,
        COUNT(r.id) AS rating_count
    FROM vehicles v
    JOIN transporters t ON t.id = v.transporter_id
    JOIN users u ON u.id = t.user_id
    LEFT JOIN ratings r ON r.transporter_id = t.id
    WHERE v.status = 'active'
      AND t.approved_at IS NOT NULL
      AND u.status = 'active'
      AND v.capacity_kg >= ?
    GROUP BY v.id
    ORDER BY t.company_name ASC, v.capacity_kg ASC");
$stmt->execute([$chargeableKg]);
$vehicles = $stmt->fetchAll();

$offers = [];
foreach ($vehicles as $v) {
    // Find best matching rate
    $rateRow = null;
    $rateStmt = $pdo->prepare('SELECT * FROM rates
        WHERE transporter_id = ? AND is_active = 1
          AND (vehicle_id = ? OR vehicle_id IS NULL)
          AND (material_id = ? OR material_id IS NULL)
        ORDER BY
          (vehicle_id = ?) DESC,
          (material_id = ?) DESC,
          id DESC
        LIMIT 1');
    $rateStmt->execute([
        (int)$v['transporter_id'],
        (int)$v['id'],
        $materialId,
        (int)$v['id'],
        $materialId,
    ]);
    $rateRow = $rateStmt->fetch();

    $ratePerTonneKm = $rateRow ? (float)$rateRow['rate_per_tonne_km'] : (float)$v['rate_per_tonne_km'];
    $baseFee = $rateRow ? (float)$rateRow['base_fee'] : (float)$v['base_fee'];
    $minCharge = $rateRow ? (float)$rateRow['min_charge'] : (float)$v['min_charge'];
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
        'vehicle_id' => (int)$v['id'],
        'vehicle_name' => $v['name'],
        'vehicle_type' => $v['vehicle_type'],
        'transporter_id' => (int)$v['transporter_id'],
        'transporter_name' => $v['transporter_name'],
        'avg_speed_kmph' => (float)$v['avg_speed_kmph'],
    ]);

    $offers[] = [
        'transporter_id' => (int)$v['transporter_id'],
        'transporter_name' => $v['transporter_name'],
        'transporter_city' => $v['transporter_city'],
        'avg_rating' => round((float)$v['avg_rating'], 2),
        'rating_count' => (int)$v['rating_count'],
        'vehicle_id' => (int)$v['id'],
        'vehicle_name' => $v['name'],
        'vehicle_type' => $v['vehicle_type'],
        'vehicle_reg' => $v['reg_number'],
        'capacity_kg' => (float)$v['capacity_kg'],
        'avg_speed_kmph' => (float)$v['avg_speed_kmph'],
        'eta_hours' => $breakdown['eta_hours'],
        'total_amount' => $breakdown['total'],
        'breakdown' => $breakdown,
    ];
}

// Sort by total then ETA
usort($offers, function ($a, $b) {
    $cmp = $a['total_amount'] <=> $b['total_amount'];
    if ($cmp !== 0) return $cmp;
    return ($a['eta_hours'] ?? 999999) <=> ($b['eta_hours'] ?? 999999);
});

$cheapestId = $offers[0]['vehicle_id'] ?? null;
$fastest = $offers;
usort($fastest, function ($a, $b) {
    $cmp = ($a['eta_hours'] ?? 999999) <=> ($b['eta_hours'] ?? 999999);
    if ($cmp !== 0) return $cmp;
    return $a['total_amount'] <=> $b['total_amount'];
});
$fastestId = $fastest[0]['vehicle_id'] ?? null;
$topRated = $offers;
usort($topRated, function ($a, $b) {
    $cmp = ($b['avg_rating'] <=> $a['avg_rating']);
    if ($cmp !== 0) return $cmp;
    $cmp2 = ($b['rating_count'] <=> $a['rating_count']);
    if ($cmp2 !== 0) return $cmp2;
    return $a['total_amount'] <=> $b['total_amount'];
});
$topRatedId = $topRated[0]['vehicle_id'] ?? null;

foreach ($offers as &$o) {
    $tags = [];
    if ($o['vehicle_id'] === $cheapestId) $tags[] = 'cheapest';
    if ($o['vehicle_id'] === $fastestId) $tags[] = 'fastest';
    if ($o['vehicle_id'] === $topRatedId && $o['rating_count'] > 0) $tags[] = 'top_rated';
    $o['tags'] = $tags;
}
unset($o);

json_response([
    'ok' => true,
    'distance' => $distance,
    'chargeable_kg' => round($chargeableKg, 2),
    'volumetric_kg' => round($volumetricKg, 2),
    'offers' => $offers,
    'offers_count' => count($offers),
]);
