<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';

$user = require_role('transporter');
$transporter = require_approved_transporter($user);
$pdo = db();

if (request_method() === 'GET') {
    $stmt = $pdo->prepare('SELECT id, name, vehicle_type, reg_number, capacity_kg, rate_per_tonne_km, base_fee, min_charge, avg_speed_kmph, status, created_at
        FROM vehicles WHERE transporter_id = ? ORDER BY created_at DESC, id DESC');
    $stmt->execute([(int)$transporter['id']]);
    json_response(['ok' => true, 'vehicles' => $stmt->fetchAll()]);
}

if (request_method() === 'POST') {
    $body = get_json_body();
    require_csrf($body);

    $name = str_field($body['name'] ?? '', 100);
    $vehicleType = str_field($body['vehicle_type'] ?? '', 60);
    $regNumber = strtoupper(str_field($body['reg_number'] ?? '', 40));
    $capacityKg = float_field($body['capacity_kg'] ?? 0, 0);
    $ratePerTonneKm = float_field($body['rate_per_tonne_km'] ?? 0, 0);
    $baseFee = float_field($body['base_fee'] ?? 0, 0);
    $minCharge = float_field($body['min_charge'] ?? 0, 0);
    $avgSpeed = float_field($body['avg_speed_kmph'] ?? 40, 40);
    $status = str_field($body['status'] ?? 'active', 20);

    if ($name === '' || $vehicleType === '' || $regNumber === '') {
        json_error('Name, vehicle type, and registration number are required.', 422);
    }
    if ($capacityKg <= 0 || $capacityKg > 100000) {
        json_error('Capacity must be greater than 0.', 422);
    }
    if ($ratePerTonneKm < 0 || $baseFee < 0 || $minCharge < 0) {
        json_error('Rates/charges cannot be negative.', 422);
    }
    if ($avgSpeed <= 0 || $avgSpeed > 120) {
        json_error('Average speed must be between 1 and 120 km/h.', 422);
    }
    if (!in_array($status, ['active', 'inactive', 'maintenance'], true)) {
        json_error('Invalid vehicle status.', 422);
    }

    $stmt = $pdo->prepare('INSERT INTO vehicles (transporter_id, name, vehicle_type, reg_number, capacity_kg, rate_per_tonne_km, base_fee, min_charge, avg_speed_kmph, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    try {
        $stmt->execute([
            (int)$transporter['id'], $name, $vehicleType, $regNumber, $capacityKg,
            $ratePerTonneKm, $baseFee, $minCharge, $avgSpeed, $status
        ]);
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? null) == 1062) {
            json_error('A vehicle with this registration number already exists.', 409);
        }
        throw $e;
    }

    $id = (int)$pdo->lastInsertId();
    audit_log_action((int)$user['id'], 'vehicle.created', 'vehicle', $id, ['reg_number' => $regNumber]);
    json_response(['ok' => true, 'message' => 'Vehicle added.', 'vehicle_id' => $id], 201);
}

if (request_method() === 'PUT') {
    $body = get_json_body();
    require_csrf($body);
    $id = int_field($body['id'] ?? 0);
    if ($id <= 0) json_error('Vehicle ID is required.', 422);

    $stmt = $pdo->prepare('SELECT * FROM vehicles WHERE id = ? AND transporter_id = ? LIMIT 1');
    $stmt->execute([$id, (int)$transporter['id']]);
    $existing = $stmt->fetch();
    if (!$existing) json_error('Vehicle not found.', 404);

    $name = str_field($body['name'] ?? $existing['name'], 100);
    $vehicleType = str_field($body['vehicle_type'] ?? $existing['vehicle_type'], 60);
    $regNumber = strtoupper(str_field($body['reg_number'] ?? $existing['reg_number'], 40));
    $capacityKg = float_field($body['capacity_kg'] ?? $existing['capacity_kg'], (float)$existing['capacity_kg']);
    $ratePerTonneKm = float_field($body['rate_per_tonne_km'] ?? $existing['rate_per_tonne_km'], (float)$existing['rate_per_tonne_km']);
    $baseFee = float_field($body['base_fee'] ?? $existing['base_fee'], (float)$existing['base_fee']);
    $minCharge = float_field($body['min_charge'] ?? $existing['min_charge'], (float)$existing['min_charge']);
    $avgSpeed = float_field($body['avg_speed_kmph'] ?? $existing['avg_speed_kmph'], (float)$existing['avg_speed_kmph']);
    $status = str_field($body['status'] ?? $existing['status'], 20);

    if ($name === '' || $vehicleType === '' || $regNumber === '') json_error('Name, vehicle type, and registration number are required.', 422);
    if ($capacityKg <= 0) json_error('Capacity must be greater than 0.', 422);
    if ($avgSpeed <= 0 || $avgSpeed > 120) json_error('Average speed must be between 1 and 120 km/h.', 422);
    if (!in_array($status, ['active', 'inactive', 'maintenance'], true)) json_error('Invalid vehicle status.', 422);

    $upd = $pdo->prepare('UPDATE vehicles SET name=?, vehicle_type=?, reg_number=?, capacity_kg=?, rate_per_tonne_km=?, base_fee=?, min_charge=?, avg_speed_kmph=?, status=? WHERE id=? AND transporter_id=?');
    try {
        $upd->execute([$name, $vehicleType, $regNumber, $capacityKg, $ratePerTonneKm, $baseFee, $minCharge, $avgSpeed, $status, $id, (int)$transporter['id']]);
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? null) == 1062) {
            json_error('A vehicle with this registration number already exists.', 409);
        }
        throw $e;
    }

    audit_log_action((int)$user['id'], 'vehicle.updated', 'vehicle', $id, ['reg_number' => $regNumber]);
    json_response(['ok' => true, 'message' => 'Vehicle updated.']);
}

json_error('Method not allowed.', 405);
