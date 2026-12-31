<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';

$user = require_role('transporter');
$transporter = require_approved_transporter($user);
$pdo = db();

if (request_method() === 'GET') {
    $stmt = $pdo->prepare("SELECT d.id, d.license_number, d.phone, d.is_available, d.created_at,
            u.id AS user_id, u.name, u.email, u.status
        FROM drivers d
        JOIN users u ON u.id = d.user_id
        WHERE d.transporter_id = ?
        ORDER BY d.created_at DESC, d.id DESC");
    $stmt->execute([(int)$transporter['id']]);
    json_response(['ok' => true, 'drivers' => $stmt->fetchAll()]);
}

if (request_method() === 'POST') {
    $body = get_json_body();
    require_csrf($body);
    $name = str_field($body['name'] ?? '', 100);
    $email = strtolower(str_field($body['email'] ?? '', 150));
    $phone = str_field($body['phone'] ?? '', 20);
    $license = str_field($body['license_number'] ?? '', 60);
    $password = (string)($body['password'] ?? '');

    if ($name === '' || $email === '' || $password === '') json_error('Name, email, and password are required.', 422);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_error('Invalid email.', 422);
    if (strlen($password) < 8) json_error('Password must be at least 8 characters.', 422);

    $exists = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $exists->execute([$email]);
    if ($exists->fetch()) json_error('Email already exists.', 409);

    $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare("INSERT INTO users (role,name,email,phone,password_hash,status) VALUES ('driver',?,?,?,?, 'active')");
        $ins->execute([$name, $email, $phone ?: null, password_hash($password, PASSWORD_DEFAULT)]);
        $userId = (int)$pdo->lastInsertId();
        $d = $pdo->prepare('INSERT INTO drivers (user_id, transporter_id, license_number, phone, is_available) VALUES (?, ?, ?, ?, 1)');
        $d->execute([$userId, (int)$transporter['id'], $license ?: null, $phone ?: null]);
        $driverId = (int)$pdo->lastInsertId();
        audit_log_action((int)$user['id'], 'driver.created', 'driver', $driverId, ['email' => $email]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_error('Could not create driver.', 500);
    }
    json_response(['ok' => true, 'message' => 'Driver created.', 'driver_id' => $driverId], 201);
}

json_error('Method not allowed.', 405);
