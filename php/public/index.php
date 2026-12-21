<?php
declare(strict_types=1);

$services = require dirname(__DIR__) . '/app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

echo json_encode([
    'application' => 'MARSHIPPING CRM',
    'runtime' => 'php',
    'status' => 'foundation',
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
