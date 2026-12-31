<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';

require_method('GET');
start_app_session();

$user = current_user();
$payload = [
    'ok' => true,
    'authenticated' => false,
    'csrf_token' => csrf_token(),
    'demo_mode' => (bool)(app_config()['app']['demo_mode'] ?? false),
    'user' => null,
];

if ($user) {
    // Refresh from DB
    $stmt = db()->prepare('SELECT id, role, name, email, phone, status FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$user['id']]);
    $fresh = $stmt->fetch();
    $allowed = $fresh && ($fresh['status'] === 'active' || ($fresh['role'] === 'transporter' && $fresh['status'] === 'pending'));
    if ($allowed) {
        $payload['authenticated'] = true;
        $payload['user'] = [
            'id' => (int)$fresh['id'],
            'role' => $fresh['role'],
            'name' => $fresh['name'],
            'email' => $fresh['email'],
            'phone' => $fresh['phone'],
            'status' => $fresh['status'],
        ];

        if ($fresh['role'] === 'transporter') {
            $t = get_transporter_by_user_id((int)$fresh['id']);
            $payload['user']['transporter'] = $t ? [
                'id' => (int)$t['id'],
                'company_name' => $t['company_name'],
                'approved' => !empty($t['approved_at']),
            ] : null;
        } elseif ($fresh['role'] === 'driver') {
            $d = get_driver_by_user_id((int)$fresh['id']);
            $payload['user']['driver'] = $d ? [
                'id' => (int)$d['id'],
                'transporter_id' => (int)$d['transporter_id'],
                'transporter_name' => $d['transporter_name'],
            ] : null;
        } elseif ($fresh['role'] === 'customer') {
            $ind = get_industry_by_user_id((int)$fresh['id']);
            $payload['user']['industry'] = $ind ? [
                'id' => (int)$ind['id'],
                'company_name' => $ind['company_name'],
                'city' => $ind['city'],
            ] : null;
        }
    } else {
        unset($_SESSION['user']);
    }
}

json_response($payload);
