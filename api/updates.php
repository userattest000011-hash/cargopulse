<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

require_method('GET');
$user = require_login();

$since = int_field($_GET['since'] ?? 0, 0);
if ($since < 0) $since = 0;
$limit = 50;

$pdo = db();
$stmt = $pdo->prepare('SELECT id, shipment_id, type, payload_json, created_at
    FROM events
    WHERE user_id = ? AND id > ?
    ORDER BY id ASC
    LIMIT ' . (int)$limit);
$stmt->execute([(int)$user['id'], $since]);
$rows = $stmt->fetchAll();

$events = [];
$lastId = $since;
foreach ($rows as $row) {
    $lastId = max($lastId, (int)$row['id']);
    $payload = json_decode((string)$row['payload_json'], true);
    $events[] = [
        'id' => (int)$row['id'],
        'shipment_id' => $row['shipment_id'] ? (int)$row['shipment_id'] : null,
        'type' => $row['type'],
        'payload' => is_array($payload) ? $payload : [],
        'created_at' => $row['created_at'],
    ];
}

// unread notifications count
$nStmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
$nStmt->execute([(int)$user['id']]);
$unread = (int)$nStmt->fetchColumn();

json_response([
    'ok' => true,
    'events' => $events,
    'last_event_id' => $lastId,
    'unread_notifications' => $unread,
    'server_time' => date('Y-m-d H:i:s'),
]);
