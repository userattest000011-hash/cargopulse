<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

$user = require_login();
$pdo = db();

if (request_method() === 'GET') {
    $stmt = $pdo->prepare('SELECT id, shipment_id, type, title, message, is_read, created_at
        FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 100');
    $stmt->execute([(int)$user['id']]);
    $rows = $stmt->fetchAll();
    $unread = 0;
    foreach ($rows as $r) { if (!(int)$r['is_read']) $unread++; }
    json_response(['ok' => true, 'notifications' => $rows, 'unread' => $unread]);
}

if (request_method() === 'POST') {
    $body = get_json_body();
    require_csrf($body);
    $action = str_field($body['action'] ?? '', 30);
    if ($action === 'mark_all_read') {
        $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0');
        $stmt->execute([(int)$user['id']]);
        json_response(['ok' => true, 'message' => 'All notifications marked as read.']);
    }
    if ($action === 'mark_read') {
        $id = int_field($body['id'] ?? 0, 0);
        $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, (int)$user['id']]);
        json_response(['ok' => true]);
    }
    json_error('Invalid action.', 422);
}

json_error('Method not allowed.', 405);
