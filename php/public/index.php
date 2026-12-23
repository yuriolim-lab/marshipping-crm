<?php
declare(strict_types=1);

/**
 * Staging-only front controller.
 * The application code is deliberately loaded from outside the document root.
 */
$crmRoot = '/home/mtsangol/private/marshipping-crm/staging';
$services = require $crmRoot . '/app/bootstrap.php';
require $crmRoot . '/app/router.php';

try {
    crm_route($services);
} catch (Throwable $e) {
    error_log('MARSHIPPING CRM request failed: '.$e->getMessage());
    crm_json(500,['error'=>'internal_server_error']);
}
