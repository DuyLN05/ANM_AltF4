<?php
declare(strict_types=1);
// Compatibility command from the older ZIP; never callable through HTTP.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require __DIR__ . '/database.php';
require_once __DIR__ . '/../tools/cli_common.php';
try {
    $result = sa_cli_admin($pdo, $argv[1] ?? '', 'Quản trị viên', true);
    echo 'Đã cấp quyền admin cho ' . $result['email'] . '. Hãy đăng nhập lại.' . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'Lỗi: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
