<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';

require_method('GET');
$stmt = db()->query("SELECT id, name, description, surcharge_percent FROM materials WHERE is_active = 1 ORDER BY name ASC");
$rows = $stmt->fetchAll();
json_response(['ok' => true, 'materials' => $rows]);
