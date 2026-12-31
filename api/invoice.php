<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

require_method('GET');
$user = require_login();
$shipmentId = int_field($_GET['shipment_id'] ?? 0, 0);
if ($shipmentId <= 0) json_error('shipment_id is required.', 422);

$pdo = db();
$stmt = $pdo->prepare("SELECT s.*, t.company_name AS transporter_name, t.gst_number AS transporter_gst, t.address AS transporter_address, t.city AS transporter_city,
        tu.name AS transporter_contact, tu.email AS transporter_email,
        cu.name AS customer_name, cu.email AS customer_email, cu.phone AS customer_phone,
        i.company_name AS customer_company, i.gst_number AS customer_gst, i.address AS customer_address, i.city AS customer_city,
        v.name AS vehicle_name, v.reg_number AS vehicle_reg, v.vehicle_type,
        m.name AS material_name,
        du.name AS driver_name
    FROM shipments s
    JOIN transporters t ON t.id = s.transporter_id
    JOIN users tu ON tu.id = t.user_id
    JOIN users cu ON cu.id = s.customer_id
    LEFT JOIN industries i ON i.user_id = cu.id
    LEFT JOIN vehicles v ON v.id = s.vehicle_id
    LEFT JOIN materials m ON m.id = s.material_id
    LEFT JOIN drivers d ON d.id = s.driver_id
    LEFT JOIN users du ON du.id = d.user_id
    WHERE s.id = ? LIMIT 1");
$stmt->execute([$shipmentId]);
$s = $stmt->fetch();
if (!$s) json_error('Shipment not found.', 404);

$stmt2 = $pdo->prepare("SELECT s.id, s.customer_id, t.user_id AS transporter_user_id, d.user_id AS driver_user_id
    FROM shipments s JOIN transporters t ON t.id=s.transporter_id LEFT JOIN drivers d ON d.id=s.driver_id WHERE s.id=? LIMIT 1");
$stmt2->execute([$shipmentId]);
$access = $stmt2->fetch();
$uid = (int)$user['id'];
$ok = $access && ($uid === (int)$access['customer_id'] || $uid === (int)$access['transporter_user_id'] || (!empty($access['driver_user_id']) && $uid === (int)$access['driver_user_id']) || $user['role'] === 'admin');
if (!$ok) json_error('Forbidden.', 403);

$breakdown = json_decode((string)$s['price_breakdown_json'], true);
if (!is_array($breakdown)) $breakdown = [];

json_response([
    'ok' => true,
    'invoice' => [
        'invoice_number' => 'INV-' . $s['tracking_id'],
        'tracking_id' => $s['tracking_id'],
        'status' => $s['status'],
        'created_at' => $s['created_at'],
        'delivered_at' => $s['delivered_at'],
        'customer' => [
            'name' => $s['customer_name'],
            'company' => $s['customer_company'],
            'email' => $s['customer_email'],
            'phone' => $s['customer_phone'],
            'gst' => $s['customer_gst'],
            'address' => $s['customer_address'],
            'city' => $s['customer_city'],
        ],
        'transporter' => [
            'name' => $s['transporter_name'],
            'contact' => $s['transporter_contact'],
            'email' => $s['transporter_email'],
            'gst' => $s['transporter_gst'],
            'address' => $s['transporter_address'],
            'city' => $s['transporter_city'],
        ],
        'shipment' => [
            'pickup_address' => $s['pickup_address'],
            'pickup_city' => $s['pickup_city'],
            'drop_address' => $s['drop_address'],
            'drop_city' => $s['drop_city'],
            'distance_km' => (float)$s['distance_km'],
            'distance_source' => $s['distance_source'],
            'actual_weight_kg' => (float)$s['actual_weight_kg'],
            'chargeable_weight_kg' => (float)$s['chargeable_weight_kg'],
            'packages' => (int)$s['packages'],
            'material_name' => $s['material_name'],
            'vehicle_name' => $s['vehicle_name'],
            'vehicle_reg' => $s['vehicle_reg'],
            'driver_name' => $s['driver_name'],
            'is_express' => (bool)$s['is_express'],
        ],
        'breakdown' => $breakdown,
        'total_amount' => (float)$s['total_amount'],
    ],
]);
