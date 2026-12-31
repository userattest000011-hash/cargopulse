<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';

require_method('GET');
$user = require_role('driver');
$driver = get_driver_by_user_id((int)$user['id']);
if (!$driver) json_error('Driver profile not found.', 404);

$stmt = db()->prepare("SELECT s.id, s.tracking_id, s.status, s.pickup_city, s.drop_city, s.pickup_address, s.drop_address,
        s.pickup_lat, s.pickup_lng, s.drop_lat, s.drop_lng,
        s.total_amount, s.distance_km, s.expected_delivery_at, s.created_at,
        v.name AS vehicle_name, v.reg_number AS vehicle_reg,
        cu.name AS customer_name, cu.phone AS customer_phone
    FROM shipments s
    LEFT JOIN vehicles v ON v.id = s.vehicle_id
    JOIN users cu ON cu.id = s.customer_id
    WHERE s.driver_id = ?
    ORDER BY
      CASE WHEN s.status IN ('ASSIGNED','PICKED_UP','IN_TRANSIT','OUT_FOR_DELIVERY') THEN 0 ELSE 1 END,
      s.created_at DESC
    LIMIT 200");
$stmt->execute([(int)$driver['id']]);
json_response(['ok' => true, 'shipments' => $stmt->fetchAll()]);
