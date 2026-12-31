<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';

$user = require_role('customer');
$pdo = db();

$status = str_field($_GET['status'] ?? '', 30);
$q = str_field($_GET['q'] ?? '', 100);
$from = str_field($_GET['from'] ?? '', 20);
$to = str_field($_GET['to'] ?? '', 20);
$format = str_field($_GET['format'] ?? 'json', 10);

$where = ['s.customer_id = ?'];
$params = [(int)$user['id']];
if ($status !== '') { $where[] = 's.status = ?'; $params[] = $status; }
if ($q !== '') {
    $where[] = '(s.tracking_id LIKE ? OR s.pickup_city LIKE ? OR s.drop_city LIKE ? OR t.company_name LIKE ?)';
    $like = "%$q%";
    array_push($params, $like, $like, $like, $like);
}
if ($from !== '') { $where[] = 'DATE(s.created_at) >= ?'; $params[] = $from; }
if ($to !== '') { $where[] = 'DATE(s.created_at) <= ?'; $params[] = $to; }

$sql = "SELECT s.id, s.tracking_id, s.status, s.pickup_city, s.drop_city, s.distance_km, s.chargeable_weight_kg, s.total_amount, s.is_express, s.created_at, s.delivered_at, s.expected_delivery_at,
    t.company_name AS transporter_name, v.name AS vehicle_name
    FROM shipments s
    JOIN transporters t ON t.id = s.transporter_id
    LEFT JOIN vehicles v ON v.id = s.vehicle_id
    WHERE " . implode(' AND ', $where) . " ORDER BY s.created_at DESC, s.id DESC LIMIT 500";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

if ($format === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="cargopulse-shipments.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Tracking ID','Status','Pickup','Drop','Distance (km)','Chargeable (kg)','Amount (INR)','Express','Transporter','Vehicle','Created','Delivered','Expected']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['tracking_id'],$r['status'],$r['pickup_city'],$r['drop_city'],$r['distance_km'],$r['chargeable_weight_kg'],$r['total_amount'],$r['is_express']?'Yes':'No',$r['transporter_name'],$r['vehicle_name'],$r['created_at'],$r['delivered_at'],$r['expected_delivery_at']]);
    }
    fclose($out);
    exit;
}

json_response(['ok' => true, 'shipments' => $rows, 'count' => count($rows)]);
