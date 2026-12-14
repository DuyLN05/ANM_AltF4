<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && !defined('SA_WEB_ENTRY')) {
    http_response_code(403);
    exit;
}

// Local coursework application: credentials and database never belong in htdocs.
if (PHP_SAPI !== 'cli' && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true)) {
    http_response_code(403);
    exit('Ứng dụng thực hành chỉ cho phép truy cập từ máy cục bộ.');
}

require_once __DIR__ . '/migrations.php';
try {
    if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        throw new RuntimeException('PHP chưa bật pdo_sqlite. Bật extension=pdo_sqlite trong php.ini của XAMPP rồi khởi động lại Apache.');
    }
    $override = getenv('SA_DATA_DIR');
    $dataDir = ($override !== false && $override !== '')
        ? rtrim($override, '/\\')
        : dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'secureaccess_data';
    $isAbsolute = str_starts_with($dataDir, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $dataDir) === 1;
    if (!$isAbsolute) {
        throw new RuntimeException('SA_DATA_DIR phải là đường dẫn tuyệt đối tới thư mục dữ liệu nằm ngoài website.');
    }
    $allowCreate = PHP_SAPI === 'cli' && defined('SA_CREATE_DATABASE') && SA_CREATE_DATABASE === true;
    if (!is_dir($dataDir)) {
        if (!$allowCreate) {
            throw new RuntimeException('Không tìm thấy thư mục dữ liệu. Kiểm tra đường dẫn; với cài đặt mới, chạy php tools/setup.php init.');
        }
        if (!mkdir($dataDir, 0700, true) && !is_dir($dataDir)) {
            throw new RuntimeException('Không tạo được thư mục dữ liệu.');
        }
    }
    $dataDir = realpath($dataDir) ?: $dataDir;
    $appRoot = realpath(dirname(__DIR__)) ?: dirname(__DIR__);
    $norm = static fn(string $p): string => strtolower(str_replace('\\', '/', rtrim($p, '/\\')));
    $normalizedData = $norm($dataDir);
    $normalizedApp = $norm($appRoot);
    $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
    if ($normalizedData === $normalizedApp || str_starts_with($normalizedData . '/', $normalizedApp . '/')) {
        throw new RuntimeException('Không được đặt cơ sở dữ liệu trong thư mục website.');
    }
    if ($documentRoot !== '' && realpath($documentRoot) !== false) {
        $normalizedDocumentRoot = $norm((string)realpath($documentRoot));
        if ($normalizedData === $normalizedDocumentRoot || str_starts_with($normalizedData . '/', $normalizedDocumentRoot . '/')) {
            throw new RuntimeException('Thư mục dữ liệu phải nằm ngoài DocumentRoot của máy chủ.');
        }
    }
    $dbPath = $dataDir . DIRECTORY_SEPARATOR . 'secureaccess.sqlite';
    $exists = is_file($dbPath);
    if (!$exists && !$allowCreate) {
        throw new RuntimeException('Không tìm thấy secureaccess.sqlite. Không tự tạo cơ sở dữ liệu trống. Kiểm tra đường dẫn hoặc chạy php tools/setup.php init cho cài đặt mới.');
    }
    if ($exists && filesize($dbPath) === 0) {
        throw new RuntimeException('Tệp cơ sở dữ liệu rỗng. Hãy khôi phục bản sao lưu; ứng dụng sẽ không ghi đè tệp này.');
    }
    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    if (!$exists) {
        @chmod($dbPath, 0600);
    }
    sa_migrate($pdo, $dataDir, !$exists);
} catch (Throwable $error) {
    error_log('SecureAccess database: ' . $error->getMessage());
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Lỗi cơ sở dữ liệu: " . $error->getMessage() . PHP_EOL);
        exit(1);
    }
    http_response_code(500);
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    exit('<h1>Chưa mở được cơ sở dữ liệu</h1><p>Kiểm tra pdo_sqlite và thư mục secureaccess_data ngoài htdocs. Với cài đặt mới, chạy <code>php tools/setup.php init</code>. Xem nhật ký PHP để biết nguyên nhân. Không xóa cơ sở dữ liệu hiện có.</p>');
}
