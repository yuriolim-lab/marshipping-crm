<?php
declare(strict_types=1);

/**
 * MARSHIPPING CRM PHP bootstrap.
 * Production secrets must live outside the web document root.
 */
const CRM_CONFIG_DEFAULT = '/home/mtsangol/private/marshipping-crm/staging/config.php';

$configPath = getenv('MARSHIPPING_CRM_CONFIG') ?: CRM_CONFIG_DEFAULT;
if (!is_file($configPath) || !is_readable($configPath)) {
    http_response_code(503);
    exit('CRM configuration is not installed.');
}

$config = require $configPath;
if (!is_array($config)) {
    http_response_code(500);
    exit('CRM configuration is invalid.');
}

$required = ['db_host', 'db_name', 'db_user', 'db_password'];
foreach ($required as $key) {
    if (!array_key_exists($key, $config) || !is_string($config[$key])) {
        http_response_code(500);
        exit('CRM configuration is incomplete.');
    }
}

date_default_timezone_set($config['timezone'] ?? 'Africa/Luanda');

if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_name('MARSHIPPING_CRM_SESSION');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: DENY');
header('Cache-Control: no-store');

$dsn = sprintf(
    'mysql:host=%s;dbname=%s;charset=utf8mb4',
    $config['db_host'],
    $config['db_name']
);

try {
    $pdo = new PDO($dsn, $config['db_user'], $config['db_password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
    ]);
} catch (PDOException $exception) {
    error_log('MARSHIPPING CRM database connection failed: ' . $exception->getMessage());
    http_response_code(503);
    exit('CRM service temporarily unavailable.');
}

return ['config' => $config, 'db' => $pdo];
