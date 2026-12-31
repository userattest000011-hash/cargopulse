<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';

require_method('POST');
start_app_session();
rate_limit('login:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 10, 300);

$body = get_json_body();
require_csrf($body);

$email = strtolower(str_field($body['email'] ?? '', 150));
$password = (string)($body['password'] ?? '');

if ($email === '' || $password === '') {
    json_error('Email and password are required.', 422);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_error('Invalid email address.', 422);
}

$stmt = db()->prepare('SELECT id, role, name, email, phone, password_hash, status FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, $user['password_hash'])) {
    audit_log_action(null, 'auth.login_failed', 'user', $email, ['email' => $email]);
    json_error('Invalid email or password.', 401);
}

if ($user['status'] === 'suspended' || $user['status'] === 'rejected') {
    json_error('Your account is not active. Please contact support.', 403);
}

// Transporters can log in but may be pending; we allow login but limit access.
if ($user['role'] === 'transporter' && $user['status'] === 'pending') {
    // allow session so they can see pending status
}

session_regenerate_id(true);
$_SESSION['user'] = [
    'id' => (int)$user['id'],
    'role' => $user['role'],
    'name' => $user['name'],
    'email' => $user['email'],
    'status' => $user['status'],
];
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$update = db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
$update->execute([$user['id']]);

audit_log_action((int)$user['id'], 'auth.login', 'user', (int)$user['id'], ['role' => $user['role']]);

$extra = [];
if ($user['role'] === 'transporter') {
    $t = get_transporter_by_user_id((int)$user['id']);
    $extra['approved'] = $t ? !empty($t['approved_at']) : false;
}

json_response([
    'ok' => true,
    'message' => 'Logged in successfully.',
    'csrf_token' => $_SESSION['csrf_token'],
    'user' => [
        'id' => (int)$user['id'],
        'role' => $user['role'],
        'name' => $user['name'],
        'email' => $user['email'],
        'status' => $user['status'],
    ] + $extra,
]);
