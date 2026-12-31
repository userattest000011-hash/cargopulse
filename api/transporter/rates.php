<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';

$user = require_role('transporter');
$transporter = require_approved_transporter($user);
$pdo = db();

if (request_method() === 'GET') {
    $stmt = $pdo->prepare('SELECT r.id, r.material_id, r.vehicle_id, r.rate_per_tonne_km, r.base_fee, r.min_charge, r.express_surcharge_percent, r.is_active, r.created_at,
            m.name AS material_name, v.name AS vehicle_name, v.reg_number
        FROM rates r
        LEFT JOIN materials m ON m.id = r.material_id
        LEFT JOIN vehicles v ON v.id = r.vehicle_id
        WHERE r.transporter_id = ?
        ORDER BY r.created_at DESC, r.id DESC');
    $stmt->execute([(int)$transporter['id']]);
    json_response(['ok' => true, 'rates' => $stmt->fetchAll()]);
}

if (request_method() === 'POST') {
    $body = get_json_body();
    require_csrf($body);

    $materialId = int_field($body['material_id'] ?? 0);
    $vehicleId = int_field($body['vehicle_id'] ?? 0);
    $ratePerTonneKm = float_field($body['rate_per_tonne_km'] ?? -1, -1);
    $baseFee = float_field($body['base_fee'] ?? 0, 0);
    $minCharge = float_field($body['min_charge'] ?? 0, 0);
    $expressPct = float_field($body['express_surcharge_percent'] ?? 15, 15);
    $isActive = !empty($body['is_active']) ? 1 : 0;

    if ($ratePerTonneKm < 0) json_error('Rate per tonne-km is required.', 422);
    if ($baseFee < 0 || $minCharge < 0 || $expressPct < 0) json_error('Charges cannot be negative.', 422);

    if ($materialId > 0) {
        $m = $pdo->prepare('SELECT id FROM materials WHERE id = ? AND is_active = 1');
        $m->execute([$materialId]);
        if (!$m->fetch()) json_error('Invalid material.', 422);
    } else {
        $materialId = null;
    }

    if ($vehicleId > 0) {
        $v = $pdo->prepare('SELECT id FROM vehicles WHERE id = ? AND transporter_id = ?');
        $v->execute([$vehicleId, (int)$transporter['id']]);
        if (!$v->fetch()) json_error('Invalid vehicle (must belong to your account).', 422);
    } else {
        $vehicleId = null;
    }

    $stmt = $pdo->prepare('INSERT INTO rates (transporter_id, material_id, vehicle_id, rate_per_tonne_km, base_fee, min_charge, express_surcharge_percent, is_active)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([(int)$transporter['id'], $materialId, $vehicleId, $ratePerTonneKm, $baseFee, $minCharge, $expressPct, $isActive]);
    $id = (int)$pdo->lastInsertId();
    audit_log_action((int)$user['id'], 'rate.created', 'rate', $id, ['vehicle_id' => $vehicleId, 'material_id' => $materialId]);
    json_response(['ok' => true, 'message' => 'Rate saved.', 'rate_id' => $id], 201);
}

if (request_method() === 'PUT') {
    $body = get_json_body();
    require_csrf($body);
    $id = int_field($body['id'] ?? 0);
    if ($id <= 0) json_error('Rate ID is required.', 422);

    $stmt = $pdo->prepare('SELECT * FROM rates WHERE id = ? AND transporter_id = ? LIMIT 1');
    $stmt->execute([$id, (int)$transporter['id']]);
    $existing = $stmt->fetch();
    if (!$existing) json_error('Rate not found.', 404);

    $materialId = array_key_exists('material_id', $body) ? int_field($body['material_id'], 0) : (int)($existing['material_id'] ?? 0);
    $vehicleId = array_key_exists('vehicle_id', $body) ? int_field($body['vehicle_id'], 0) : (int)($existing['vehicle_id'] ?? 0);
    $ratePerTonneKm = float_field($body['rate_per_tonne_km'] ?? $existing['rate_per_tonne_km'], (float)$existing['rate_per_tonne_km']);
    $baseFee = float_field($body['base_fee'] ?? $existing['base_fee'], (float)$existing['base_fee']);
    $minCharge = float_field($body['min_charge'] ?? $existing['min_charge'], (float)$existing['min_charge']);
    $expressPct = float_field($body['express_surcharge_percent'] ?? $existing['express_surcharge_percent'], (float)$existing['express_surcharge_percent']);
    $isActive = array_key_exists('is_active', $body) ? (!empty($body['is_active']) ? 1 : 0) : (int)$existing['is_active'];

    if ($ratePerTonneKm < 0 || $baseFee < 0 || $minCharge < 0 || $expressPct < 0) json_error('Charges cannot be negative.', 422);

    if ($materialId > 0) {
        $m = $pdo->prepare('SELECT id FROM materials WHERE id = ? AND is_active = 1');
        $m->execute([$materialId]);
        if (!$m->fetch()) json_error('Invalid material.', 422);
    } else { $materialId = null; }

    if ($vehicleId > 0) {
        $v = $pdo->prepare('SELECT id FROM vehicles WHERE id = ? AND transporter_id = ?');
        $v->execute([$vehicleId, (int)$transporter['id']]);
        if (!$v->fetch()) json_error('Invalid vehicle (must belong to your account).', 422);
    } else { $vehicleId = null; }

    $upd = $pdo->prepare('UPDATE rates SET material_id=?, vehicle_id=?, rate_per_tonne_km=?, base_fee=?, min_charge=?, express_surcharge_percent=?, is_active=? WHERE id=? AND transporter_id=?');
    $upd->execute([$materialId, $vehicleId, $ratePerTonneKm, $baseFee, $minCharge, $expressPct, $isActive, $id, (int)$transporter['id']]);
    audit_log_action((int)$user['id'], 'rate.updated', 'rate', $id);
    json_response(['ok' => true, 'message' => 'Rate updated.']);
}

json_error('Method not allowed.', 405);
