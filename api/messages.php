<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

$user = require_login();
$pdo = db();

function can_access_shipment_chat(array $user, int $shipmentId): array
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT s.id, s.tracking_id, s.customer_id, s.transporter_id, s.driver_id,
            t.user_id AS transporter_user_id,
            d.user_id AS driver_user_id
        FROM shipments s
        JOIN transporters t ON t.id = s.transporter_id
        LEFT JOIN drivers d ON d.id = s.driver_id
        WHERE s.id = ? LIMIT 1");
    $stmt->execute([$shipmentId]);
    $s = $stmt->fetch();
    if (!$s) json_error('Shipment not found.', 404);

    $uid = (int)$user['id'];
    $allowed = $uid === (int)$s['customer_id']
        || $uid === (int)$s['transporter_user_id']
        || (!empty($s['driver_user_id']) && $uid === (int)$s['driver_user_id']);
    if (!$allowed) json_error('Forbidden.', 403);
    return $s;
}

if (request_method() === 'GET') {
    $shipmentId = int_field($_GET['shipment_id'] ?? 0, 0);
    if ($shipmentId <= 0) json_error('shipment_id is required.', 422);
    $shipment = can_access_shipment_chat($user, $shipmentId);
    $afterId = int_field($_GET['after_id'] ?? 0, 0);

    $stmt = $pdo->prepare("SELECT m.id, m.shipment_id, m.sender_user_id, m.message, m.created_at,
            u.name AS sender_name, u.role AS sender_role
        FROM messages m
        JOIN users u ON u.id = m.sender_user_id
        WHERE m.shipment_id = ? AND m.id > ?
        ORDER BY m.id ASC
        LIMIT 200");
    $stmt->execute([$shipmentId, $afterId]);
    json_response(['ok' => true, 'messages' => $stmt->fetchAll(), 'shipment' => ['id'=>(int)$shipment['id'],'tracking_id'=>$shipment['tracking_id']]]);
}

if (request_method() === 'POST') {
    $body = get_json_body();
    require_csrf($body);
    $shipmentId = int_field($body['shipment_id'] ?? 0, 0);
    $message = str_field($body['message'] ?? '', 1000);
    if ($shipmentId <= 0) json_error('shipment_id is required.', 422);
    if ($message === '') json_error('Message cannot be empty.', 422);

    $shipment = can_access_shipment_chat($user, $shipmentId);

    $ins = $pdo->prepare('INSERT INTO messages (shipment_id, sender_user_id, message) VALUES (?, ?, ?)');
    $ins->execute([$shipmentId, (int)$user['id'], $message]);
    $msgId = (int)$pdo->lastInsertId();

    $payload = [
        'shipment_id' => $shipmentId,
        'tracking_id' => $shipment['tracking_id'],
        'message_id' => $msgId,
        'sender_name' => $user['name'],
        'sender_role' => $user['role'],
        'preview' => mb_substr($message, 0, 80),
    ];

    // Notify other participants
    $recipientIds = array_unique(array_filter([
        (int)$shipment['customer_id'],
        (int)$shipment['transporter_user_id'],
        !empty($shipment['driver_user_id']) ? (int)$shipment['driver_user_id'] : null,
    ]));
    foreach ($recipientIds as $rid) {
        if ($rid === (int)$user['id']) continue;
        emit_event($rid, 'chat.message', $payload, $shipmentId);
        notify_user($rid, 'chat', 'New message', "{$user['name']}: " . mb_substr($message, 0, 80), $shipmentId);
    }

    json_response(['ok' => true, 'message_id' => $msgId], 201);
}

json_error('Method not allowed.', 405);
