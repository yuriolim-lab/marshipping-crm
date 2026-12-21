<?php
declare(strict_types=1);

$services = require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/app/router.php';

try {
    crm_route($services);
} catch (Throwable $e) {
    error_log('MARSHIPPING CRM request failed: '.$e->getMessage());
    crm_json(500,['error'=>'internal_server_error']);
}
