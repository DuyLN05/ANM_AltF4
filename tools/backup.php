<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require __DIR__ . '/../config/database.php';
try {
    $path = sa_backup($pdo, $dataDir, 'manual');
    echo "Đã sao lưu và kiểm tra: " . $path . PHP_EOL;
    echo "Giữ bản sao lưu bên ngoài thư mục website." . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'Không sao lưu được: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
