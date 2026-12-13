<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli-server' || !getenv('ANM_HTTP_DB')) {
    http_response_code(404); exit;
}
$test = json_decode(getenv('ANM_HTTP_DB'),true,512,JSON_THROW_ON_ERROR);
if (!preg_match('/^anm15_test_[a-f0-9]{12}$/D',$test['database'])) {
    http_response_code(503); exit;
}
define('ANM_TEST_CONFIG',$test);
require __DIR__.'/../index.php';
