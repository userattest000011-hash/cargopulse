<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

function haversine_km(float $lat1, float $lon1, float $lat2, float $lon2): float
{
    $r = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat / 2) * sin($dLat / 2)
        + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) * sin($dLon / 2);
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return $r * $c;
}

function distance_cache_key(float $pickupLat, float $pickupLng, float $dropLat, float $dropLng): string
{
    return sha1(implode('|', [
        round($pickupLat, 5),
        round($pickupLng, 5),
        round($dropLat, 5),
        round($dropLng, 5),
    ]));
}

function get_distance_km(float $pickupLat, float $pickupLng, float $dropLat, float $dropLng): array
{
    $key = distance_cache_key($pickupLat, $pickupLng, $dropLat, $dropLng);
    $cacheDir = __DIR__ . '/cache';
    $cacheFile = $cacheDir . '/dist_' . $key . '.json';

    if (is_file($cacheFile)) {
        $raw = file_get_contents($cacheFile);
        $data = json_decode((string)$raw, true);
        if (is_array($data) && isset($data['distance_km'], $data['source'])) {
            return [
                'distance_km' => (float)$data['distance_km'],
                'source' => (string)$data['source'],
                'cached' => true,
            ];
        }
    }

    // Try OSRM public routing
    $url = sprintf(
        'https://router.project-osrm.org/route/v1/driving/%F,%F;%F,%F?overview=false',
        $pickupLng,
        $pickupLat,
        $dropLng,
        $dropLat
    );

    $distanceKm = null;
    $source = 'estimated';
    try {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 4,
                'header' => "User-Agent: CargoPulse/1.0 (student project)\r\n",
            ],
            'https' => [
                'method' => 'GET',
                'timeout' => 4,
                'header' => "User-Agent: CargoPulse/1.0 (student project)\r\n",
            ],
        ]);
        $resp = @file_get_contents($url, false, $ctx);
        if ($resp !== false) {
            $json = json_decode($resp, true);
            if (is_array($json) && ($json['code'] ?? '') === 'Ok' && !empty($json['routes'][0]['distance'])) {
                $distanceKm = ((float)$json['routes'][0]['distance']) / 1000.0;
                $source = 'osrm';
            }
        }
    } catch (Throwable $e) {
        // fallback below
    }

    if ($distanceKm === null || $distanceKm <= 0) {
        $distanceKm = haversine_km($pickupLat, $pickupLng, $dropLat, $dropLng) * 1.3;
        $source = 'estimated';
    }

    $result = [
        'distance_km' => round($distanceKm, 2),
        'source' => $source,
        'cached' => false,
    ];

    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0777, true);
    }
    @file_put_contents($cacheFile, json_encode($result));

    return $result;
}

function calculate_quote_breakdown(array $input): array
{
    $actualKg = max(0.0, (float)$input['actual_kg']);
    $length = max(0.0, (float)$input['length_cm']);
    $width = max(0.0, (float)$input['width_cm']);
    $height = max(0.0, (float)$input['height_cm']);
    $packages = max(1, (int)$input['packages']);
    $distanceKm = max(0.0, (float)$input['distance_km']);
    $ratePerTonneKm = max(0.0, (float)$input['rate_per_tonne_km']);
    $baseFee = max(0.0, (float)$input['base_fee']);
    $minCharge = max(0.0, (float)$input['min_charge']);
    $materialSurchargePercent = max(0.0, (float)$input['material_surcharge_percent']);
    $isExpress = !empty($input['is_express']);
    $expressSurchargePercent = (float)($input['express_surcharge_percent'] ?? 15.0);

    $volDiv = (float)get_setting('volumetric_divisor', '5000');
    if ($volDiv <= 0) $volDiv = 5000.0;
    $taxPercent = (float)get_setting('tax_percent', '5');
    $currency = (string)get_setting('default_currency', 'INR');

    $volumetricKg = ($length * $width * $height * $packages) / $volDiv;
    $chargeableKg = max($actualKg, $volumetricKg);
    $freightRaw = $baseFee + ($chargeableKg / 1000.0) * $distanceKm * $ratePerTonneKm;
    $freight = max($minCharge, $freightRaw);
    $materialSurcharge = $freight * ($materialSurchargePercent / 100.0);
    $expressFee = $isExpress ? ($freight * ($expressSurchargePercent / 100.0)) : 0.0;
    $subtotal = $freight + $materialSurcharge + $expressFee;
    $taxAmount = $subtotal * ($taxPercent / 100.0);
    $total = $subtotal + $taxAmount;

    return [
        'actual_kg' => round($actualKg, 2),
        'volumetric_kg' => round($volumetricKg, 2),
        'chargeable_kg' => round($chargeableKg, 2),
        'volumetric_divisor' => $volDiv,
        'packages' => $packages,
        'distance_km' => round($distanceKm, 2),
        'distance_source' => (string)($input['distance_source'] ?? 'estimated'),
        'rate_per_tonne_km' => round($ratePerTonneKm, 2),
        'base_fee' => round($baseFee, 2),
        'min_charge' => round($minCharge, 2),
        'freight_raw' => round($freightRaw, 2),
        'freight' => round($freight, 2),
        'material_name' => (string)($input['material_name'] ?? 'General Goods'),
        'material_surcharge_percent' => round($materialSurchargePercent, 2),
        'material_surcharge' => round($materialSurcharge, 2),
        'is_express' => $isExpress,
        'express_surcharge_percent' => round($expressSurchargePercent, 2),
        'express_fee' => round($expressFee, 2),
        'tax_percent' => round($taxPercent, 2),
        'tax_amount' => round($taxAmount, 2),
        'total' => round($total, 2),
        'currency' => $currency,
        'vehicle_id' => isset($input['vehicle_id']) ? (int)$input['vehicle_id'] : null,
        'vehicle_name' => $input['vehicle_name'] ?? null,
        'vehicle_type' => $input['vehicle_type'] ?? null,
        'transporter_id' => isset($input['transporter_id']) ? (int)$input['transporter_id'] : null,
        'transporter_name' => $input['transporter_name'] ?? null,
        'avg_speed_kmph' => isset($input['avg_speed_kmph']) ? round((float)$input['avg_speed_kmph'], 2) : null,
        'eta_hours' => isset($input['avg_speed_kmph']) && (float)$input['avg_speed_kmph'] > 0
            ? round($distanceKm / (float)$input['avg_speed_kmph'], 2)
            : null,
    ];
}
