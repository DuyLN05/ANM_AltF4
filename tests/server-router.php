<?php
declare(strict_types=1);

// The test server uses the same routing restrictions as the delivered app.
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/server-router.php';
