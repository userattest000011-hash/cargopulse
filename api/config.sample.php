<?php
// Copy this file to config.php and adjust values for your environment.
// Keep config.php out of git. Supports env vars for Docker/hosting.

declare(strict_types=1);

$env = static fn(string $key, ?string $default = null): ?string => getenv($key) !== false ? (string)getenv($key) : $default;

return [
    'db' => [
        'host' => $env('DB_HOST', '127.0.0.1'),
        'port' => (int)($env('DB_PORT', '3306')),
        'name' => $env('DB_NAME', 'smart_shipment_db'),
        'user' => $env('DB_USER', 'root'),
        'pass' => $env('DB_PASS', ''),
        'charset' => 'utf8mb4',
    ],
    'app' => [
        // Base URL path when deployed under a subfolder (e.g. '/cargoPlus').
        'base_url' => $env('APP_BASE_URL', ''),
        'session_name' => 'cargopulse_sid',
        'secure_cookies' => filter_var($env('APP_SECURE_COOKIES', 'false'), FILTER_VALIDATE_BOOLEAN),
        'demo_mode' => filter_var($env('APP_DEMO_MODE', 'true'), FILTER_VALIDATE_BOOLEAN),
    ],
    'uploads' => [
        'max_bytes' => 2097152, // 2 MB
        'allowed_mime' => ['image/jpeg', 'image/png', 'image/webp'],
    ],
];
