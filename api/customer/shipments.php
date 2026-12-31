<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';

require_method('GET');
$user = require_role('customer');

$stmt = db()->prepare('SELECT s.id, s.tracking_id, s.status, s.pickup_city, s.drop_city, s.total_amount, s.distance_km, s.distance_source,
    s.is_express, s.created_at, s.expected_delivery_at, s.delivered_at, s.delivery_otp,
    t.company_name AS transporter_name, v.name AS vehicle_name
    FROM shipments s
    JOIN transporters t ON t.id = s.transporter_id
    LEFT JOIN vehicles v ON v.id = s.vehicle_id
    WHERE s.customer_id = ?
    ORDER BY s.created_at DESC, s.id DESC
    LIMIT 100');
$stmt->execute([(int)$user['id']]);
$rows = $stmt->fetchAll();

json_response(['ok' => true, 'shipments' => $rows]);
