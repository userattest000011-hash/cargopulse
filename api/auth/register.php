<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';

require_method('POST');
start_app_session();
rate_limit('register:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 10, 600);

$body = get_json_body();
require_csrf($body);

$role = str_field($body['role'] ?? '', 20);
$name = str_field($body['name'] ?? '', 100);
$email = strtolower(str_field($body['email'] ?? '', 150));
$phone = str_field($body['phone'] ?? '', 20);
$password = (string)($body['password'] ?? '');
$companyName = str_field($body['company_name'] ?? '', 150);

if (!in_array($role, ['customer', 'transporter'], true)) {
    json_error('Invalid role. Only customer or transporter can self-register.', 422);
}
if ($name === '' || $email === '' || $password === '' || $companyName === '') {
    json_error('Name, email, password, and company name are required.', 422);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_error('Invalid email address.', 422);
}
if (strlen($password) < 8) {
    json_error('Password must be at least 8 characters.', 422);
}
if ($phone !== '' && !preg_match('/^[0-9+\-\s]{7,20}$/', $phone)) {
    json_error('Invalid phone number.', 422);
}

$pdo = db();
$stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
if ($stmt->fetch()) {
    json_error('An account with this email already exists.', 409);
}

$pdo->beginTransaction();
try {
    $status = $role === 'transporter' ? 'pending' : 'active';
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $ins = $pdo->prepare('INSERT INTO users (role, name, email, phone, password_hash, status) VALUES (?, ?, ?, ?, ?, ?)');
    $ins->execute([$role, $name, $email, $phone ?: null, $hash, $status]);
    $userId = (int)$pdo->lastInsertId();

    if ($role === 'customer') {
        $city = str_field($body['city'] ?? '', 80);
        $address = str_field($body['address'] ?? '', 500);
        $gst = str_field($body['gst_number'] ?? '', 30);
        $pincode = str_field($body['pincode'] ?? '', 10);
        $stmt2 = $pdo->prepare('INSERT INTO industries (user_id, company_name, gst_number, address, city, state, pincode) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt2->execute([$userId, $companyName, $gst ?: null, $address ?: null, $city ?: null, 'Karnataka', $pincode ?: null]);
    } else {
        $city = str_field($body['city'] ?? '', 80);
        $address = str_field($body['address'] ?? '', 500);
        $gst = str_field($body['gst_number'] ?? '', 30);
        $license = str_field($body['license_number'] ?? '', 60);
        $pincode = str_field($body['pincode'] ?? '', 10);
        $stmt2 = $pdo->prepare('INSERT INTO transporters (user_id, company_name, gst_number, license_number, address, city, state, pincode) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt2->execute([$userId, $companyName, $gst ?: null, $license ?: null, $address ?: null, $city ?: null, 'Karnataka', $pincode ?: null]);
    }

    audit_log_action($userId, 'auth.register', 'user', $userId, ['role' => $role, 'email' => $email]);
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    json_error('Registration failed. Please try again.', 500);
}

if ($status === 'active') {
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => $userId,
        'role' => $role,
        'name' => $name,
        'email' => $email,
        'status' => $status,
    ];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

json_response([
    'ok' => true,
    'message' => $role === 'transporter'
        ? 'Registration submitted. Your account is pending admin approval.'
        : 'Account created successfully.',
    'pending_approval' => $role === 'transporter',
    'csrf_token' => csrf_token(),
    'user' => [
        'id' => $userId,
        'role' => $role,
        'name' => $name,
        'email' => $email,
        'status' => $status,
    ],
], 201);
