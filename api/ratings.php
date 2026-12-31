<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

$user = require_login();
$pdo = db();

if (request_method() === 'POST') {
    require_role('customer');
    $body = get_json_body();
    require_csrf($body);
    $shipmentId = int_field($body['shipment_id'] ?? 0, 0);
    $rating = int_field($body['rating'] ?? 0, 0);
    $review = str_field($body['review'] ?? '', 500);
    if ($shipmentId <= 0) json_error('shipment_id is required.', 422);
    if ($rating < 1 || $rating > 5) json_error('Rating must be between 1 and 5.', 422);

    $stmt = $pdo->prepare("SELECT id, customer_id, transporter_id, driver_id, status FROM shipments WHERE id = ? LIMIT 1");
    $stmt->execute([$shipmentId]);
    $s = $stmt->fetch();
    if (!$s || (int)$s['customer_id'] !== (int)$user['id']) json_error('Shipment not found.', 404);
    if ($s['status'] !== 'DELIVERED') json_error('You can rate only delivered shipments.', 409);

    try {
        $ins = $pdo->prepare('INSERT INTO ratings (shipment_id, customer_id, transporter_id, driver_id, rating, review) VALUES (?, ?, ?, ?, ?, ?)');
        $ins->execute([$shipmentId, (int)$user['id'], (int)$s['transporter_id'], $s['driver_id'] ? (int)$s['driver_id'] : null, $rating, $review ?: null]);
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? null) == 1062) json_error('This shipment has already been rated.', 409);
        throw $e;
    }

    $tUser = $pdo->prepare('SELECT user_id FROM transporters WHERE id=? LIMIT 1');
    $tUser->execute([(int)$s['transporter_id']]);
    $tu = $tUser->fetch();
    if ($tu) notify_user((int)$tu['user_id'], 'rating', 'New rating received', "You received a {$rating}/5 rating.", $shipmentId);

    json_response(['ok' => true, 'message' => 'Rating submitted.'], 201);
}

if (request_method() === 'GET') {
    $shipmentId = int_field($_GET['shipment_id'] ?? 0, 0);
    if ($shipmentId > 0) {
        $stmt = $pdo->prepare('SELECT r.*, u.name AS customer_name FROM ratings r JOIN users u ON u.id=r.customer_id WHERE r.shipment_id=? LIMIT 1');
        $stmt->execute([$shipmentId]);
        json_response(['ok' => true, 'rating' => $stmt->fetch() ?: null]);
    }
    json_error('shipment_id required.', 422);
}

json_error('Method not allowed.', 405);
