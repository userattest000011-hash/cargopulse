<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';

require_method('GET');
$user = require_role('transporter');
$transporter = require_approved_transporter($user);

$stmt = db()->prepare("SELECT s.id, s.tracking_id, s.status, s.pickup_city, s.drop_city, s.pickup_address, s.drop_address,
        s.total_amount, s.distance_km, s.distance_source, s.chargeable_weight_kg, s.is_express,
        s.created_at, s.expected_delivery_at, s.delivery_otp,
        u.name AS customer_name, u.phone AS customer_phone,
        v.name AS vehicle_name, v.reg_number AS vehicle_reg,
        d.id AS driver_id, du.name AS driver_name
    FROM shipments s
    JOIN users u ON u.id = s.customer_id
    LEFT JOIN vehicles v ON v.id = s.vehicle_id
    LEFT JOIN drivers d ON d.id = s.driver_id
    LEFT JOIN users du ON du.id = d.user_id
    WHERE s.transporter_id = ?
    ORDER BY s.created_at DESC, s.id DESC
    LIMIT 200");
$stmt->execute([(int)$transporter['id']]);
json_response(['ok' => true, 'shipments' => $stmt->fetchAll()]);
