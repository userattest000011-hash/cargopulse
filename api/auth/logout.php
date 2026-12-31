<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';

require_method('POST');
start_app_session();
$body = get_json_body();
require_csrf($body);

$user = current_user();
if ($user) {
    audit_log_action((int)$user['id'], 'auth.logout', 'user', (int)$user['id']);
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool)$params['secure'], (bool)$params['httponly']);
}
session_destroy();

json_response(['ok' => true, 'message' => 'Logged out.']);
