<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';

require_method('GET');
$user = require_role('transporter');
$transporter = get_transporter_by_user_id((int)$user['id']);
if (!$transporter) {
    json_error('Transporter profile not found.', 404);
}

$approved = !empty($transporter['approved_at']);
$stats = [
    'approved' => $approved,
    'total' => 0,
    'active' => 0,
    'delivered' => 0,
    'earnings' => 0,
];
$recent = [];

if ($approved) {
    $stmt = db()->prepare("SELECT
        COUNT(*) AS total,
        SUM(status IN ('REQUESTED','ACCEPTED','ASSIGNED','PICKED_UP','IN_TRANSIT','OUT_FOR_DELIVERY')) AS active,
        SUM(status='DELIVERED') AS delivered,
        COALESCE(SUM(CASE WHEN status='DELIVERED' THEN total_amount ELSE 0 END),0) AS earnings
        FROM shipments WHERE transporter_id = ?");
    $stmt->execute([(int)$transporter['id']]);
    $row = $stmt->fetch();
    $stats = array_merge($stats, $row ?: []);

    $r = db()->prepare('SELECT s.tracking_id, s.status, s.pickup_city, s.drop_city, s.total_amount, s.created_at,
        u.name AS customer_name
        FROM shipments s JOIN users u ON u.id = s.customer_id
        WHERE s.transporter_id = ? ORDER BY s.created_at DESC LIMIT 6');
    $r->execute([(int)$transporter['id']]);
    $recent = $r->fetchAll();
}

json_response([
    'ok' => true,
    'transporter' => [
        'id' => (int)$transporter['id'],
        'company_name' => $transporter['company_name'],
        'approved' => $approved,
    ],
    'stats' => $stats,
    'recent_shipments' => $recent,
]);
