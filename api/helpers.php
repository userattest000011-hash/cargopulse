<?php
declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

require_once __DIR__ . '/db.php';

function app_config(): array
{
    static $config = null;
    if ($config === null) {
        // config.php is gitignored (local overrides). When missing (Docker/Railway/CI),
        // fall back to the env-driven sample config.
        $file = is_file(__DIR__ . '/config.php') ? __DIR__ . '/config.php' : __DIR__ . '/config.sample.php';
        $config = require $file;
    }
    return $config;
}

function ensure_bootstrap_admin(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    $config = app_config();
    $email = strtolower(trim((string)($config['app']['admin_email'] ?? '')));
    $password = (string)($config['app']['admin_password'] ?? '');
    $name = trim((string)($config['app']['admin_name'] ?? 'System Admin')) ?: 'System Admin';
    if ($email === '' || $password === '') return;
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) return;

    $pdo = db();
    $stmt = $pdo->prepare("SELECT id FROM users WHERE role='admin' LIMIT 1");
    $stmt->execute();
    if ($stmt->fetch()) return;

    $ins = $pdo->prepare("INSERT INTO users (role, name, email, password_hash, status) VALUES ('admin', ?, ?, ?, 'active')");
    $ins->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
}

function start_app_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $config = app_config();
    $secure = !empty($config['app']['secure_cookies']);
    session_name($config['app']['session_name'] ?? 'cargopulse_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
    try { ensure_bootstrap_admin(); } catch (Throwable $e) { /* do not break app if bootstrap fails */ }
}

function json_response(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_error(string $message, int $status = 400, array $extra = []): never
{
    json_response(array_merge(['ok' => false, 'error' => $message], $extra), $status);
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        json_error('Invalid JSON body.', 400);
    }
    return $data;
}

function require_method(string ...$methods): void
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, $methods, true)) {
        header('Allow: ' . implode(', ', $methods));
        json_error('Method not allowed.', 405);
    }
}

function request_method(): string
{
    return $_SERVER['REQUEST_METHOD'] ?? 'GET';
}

function body_param(array $body, string $key, mixed $default = null): mixed
{
    return array_key_exists($key, $body) ? $body[$key] : $default;
}

function str_field(mixed $value, int $maxLen = 255): string
{
    $v = is_string($value) ? trim($value) : '';
    if (mb_strlen($v) > $maxLen) {
        $v = mb_substr($v, 0, $maxLen);
    }
    return $v;
}

function int_field(mixed $value, int $default = 0): int
{
    if (is_int($value)) return $value;
    if (is_string($value) && preg_match('/^-?\d+$/', trim($value))) return (int) trim($value);
    return $default;
}

function float_field(mixed $value, float $default = 0.0): float
{
    if (is_numeric($value)) return (float) $value;
    return $default;
}

function current_user(): ?array
{
    start_app_session();
    if (empty($_SESSION['user'])) {
        return null;
    }
    return $_SESSION['user'];
}

function require_login(bool $allowPendingTransporter = false): array
{
    $user = current_user();
    if (!$user) {
        json_error('Authentication required.', 401);
    }
    // Ensure user still exists/active
    $stmt = db()->prepare('SELECT id, role, name, email, status FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$user['id']]);
    $fresh = $stmt->fetch();
    if (!$fresh) {
        unset($_SESSION['user']);
        json_error('Session invalid.', 401);
    }

    $isAllowed = $fresh['status'] === 'active'
        || ($allowPendingTransporter && $fresh['role'] === 'transporter' && $fresh['status'] === 'pending');

    if (!$isAllowed) {
        unset($_SESSION['user']);
        json_error('Session invalid or account inactive.', 401);
    }

    // Keep session in sync
    $_SESSION['user']['role'] = $fresh['role'];
    $_SESSION['user']['name'] = $fresh['name'];
    $_SESSION['user']['email'] = $fresh['email'];
    $_SESSION['user']['status'] = $fresh['status'];
    return $_SESSION['user'];
}

function require_role(string ...$roles): array
{
    $allowPendingTransporter = in_array('transporter', $roles, true);
    $user = require_login($allowPendingTransporter);
    if (!in_array($user['role'], $roles, true)) {
        json_error('Forbidden.', 403);
    }
    // Pending transporters are only allowed into transporter-scoped endpoints.
    if ($user['status'] === 'pending' && $user['role'] !== 'transporter') {
        json_error('Account pending approval.', 403);
    }
    return $user;
}

function csrf_token(): string
{
    start_app_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function read_json_body_cached(): array
{
    static $cached = null;
    static $read = false;
    if ($read) {
        return $cached ?? [];
    }
    $read = true;
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        $cached = [];
        return $cached;
    }
    $data = json_decode($raw, true);
    $cached = is_array($data) ? $data : [];
    return $cached;
}

function get_json_body(): array
{
    return read_json_body_cached();
}

function require_csrf(?array $body = null): void
{
    start_app_session();
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!$token && isset($_POST['csrf_token'])) {
        $token = (string) $_POST['csrf_token'];
    }
    if (!$token) {
        $body = $body ?? read_json_body_cached();
        $token = (string) ($body['csrf_token'] ?? '');
    }
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if (!$token || !$sessionToken || !hash_equals($sessionToken, $token)) {
        json_error('Invalid CSRF token.', 403);
    }
}

function rate_limit(string $key, int $maxAttempts, int $windowSeconds): void
{
    start_app_session();
    $now = time();
    $bucketKey = 'rate_' . sha1($key);
    $bucket = $_SESSION[$bucketKey] ?? ['count' => 0, 'reset' => $now + $windowSeconds];
    if ($now > (int)$bucket['reset']) {
        $bucket = ['count' => 0, 'reset' => $now + $windowSeconds];
    }
    $bucket['count'] = (int)$bucket['count'] + 1;
    $_SESSION[$bucketKey] = $bucket;
    if ($bucket['count'] > $maxAttempts) {
        $retry = max(1, (int)$bucket['reset'] - $now);
        header('Retry-After: ' . $retry);
        json_error('Too many requests. Please try again later.', 429, ['retry_after' => $retry]);
    }
}

function get_setting(string $key, mixed $default = null): mixed
{
    $stmt = db()->prepare('SELECT `value` FROM settings WHERE `key` = ? LIMIT 1');
    $stmt->execute([$key]);
    $row = $stmt->fetch();
    if (!$row) return $default;
    return $row['value'];
}

function set_setting(string $key, string $value): void
{
    $stmt = db()->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
    $stmt->execute([$key, $value]);
}

function audit_log_action(?int $actorUserId, string $action, ?string $entityType = null, string|int|null $entityId = null, array $details = []): void
{
    $stmt = db()->prepare('INSERT INTO audit_log (actor_user_id, action, entity_type, entity_id, details_json, ip_address) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $actorUserId,
        $action,
        $entityType,
        $entityId !== null ? (string)$entityId : null,
        $details ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
        $_SERVER['REMOTE_ADDR'] ?? null,
    ]);
}

function generate_tracking_id(): string
{
    // CP-2026-XXXXXX random, unique
    $year = date('Y');
    for ($i = 0; $i < 20; $i++) {
        $num = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $id = "CP-{$year}-{$num}";
        $stmt = db()->prepare('SELECT id FROM shipments WHERE tracking_id = ? LIMIT 1');
        $stmt->execute([$id]);
        if (!$stmt->fetch()) return $id;
    }
    // fallback
    return 'CP-' . $year . '-' . strtoupper(bin2hex(random_bytes(3)));
}

function generate_otp(): string
{
    return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function get_transporter_by_user_id(int $userId): ?array
{
    $stmt = db()->prepare('SELECT * FROM transporters WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_driver_by_user_id(int $userId): ?array
{
    $stmt = db()->prepare('SELECT d.*, t.company_name AS transporter_name, t.user_id AS transporter_user_id
        FROM drivers d JOIN transporters t ON t.id = d.transporter_id WHERE d.user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_industry_by_user_id(int $userId): ?array
{
    $stmt = db()->prepare('SELECT * FROM industries WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function require_approved_transporter(array $user): array
{
    if ($user['role'] !== 'transporter') {
        json_error('Forbidden.', 403);
    }
    $t = get_transporter_by_user_id((int)$user['id']);
    if (!$t) {
        json_error('Transporter profile not found.', 403);
    }
    if (empty($t['approved_at'])) {
        json_error('Transporter account pending admin approval.', 403);
    }
    return $t;
}

function emit_event(int $userId, string $type, array $payload, ?int $shipmentId = null): void
{
    $stmt = db()->prepare('INSERT INTO events (user_id, shipment_id, type, payload_json) VALUES (?, ?, ?, ?)');
    $stmt->execute([$userId, $shipmentId, $type, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
}

function notify_user(int $userId, string $type, string $title, string $message, ?int $shipmentId = null): void
{
    $stmt = db()->prepare('INSERT INTO notifications (user_id, shipment_id, type, title, message) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$userId, $shipmentId, $type, $title, $message]);
    emit_event($userId, 'notification', [
        'type' => $type,
        'title' => $title,
        'message' => $message,
        'shipment_id' => $shipmentId,
    ], $shipmentId);
}
