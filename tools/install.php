<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/fixtures.php';

$file = __DIR__.'/../private/local.php';
try {
    $settings = installerConfig();
    $root = database($settings);
    $name = 'anm_secureaccess';
    $root->exec("CREATE DATABASE IF NOT EXISTS `anm_secureaccess` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $root->exec("USE `anm_secureaccess`");
    createSchema($root);
    if (is_file($file)) {
        $existing = require $file;
        $count = database($existing)->query('SELECT COUNT(*) FROM accounts')->fetchColumn();
        if (!$count) throw new RuntimeException('Cấu hình đã có nhưng thiếu dữ liệu. Hãy kiểm tra bản sao lưu.');
        echo "Đã kiểm tra cấu trúc. Giữ nguyên dữ liệu và tài khoản.\n";
    } else {
        if ($root->query('SELECT COUNT(*) FROM accounts')->fetchColumn()) {
            throw new RuntimeException('Đã có dữ liệu. Hãy khôi phục private/local.php của bản cài này.');
        }
        $config = [
            'database' => $name, 'port' => $settings['port'],
            'user' => 'anm15_'.bin2hex(random_bytes(5)), 'password' => bin2hex(random_bytes(24)),
        ];
        $login = "'".$config['user']."'@'127.0.0.1'";
        $root->exec("CREATE USER $login IDENTIFIED BY '".$config['password']."'");
        foreach (['accounts'=>'SELECT','tickets'=>'SELECT,INSERT,UPDATE,DELETE','events'=>'SELECT,INSERT'] as $table => $rights) {
            $root->exec("GRANT $rights ON `anm_secureaccess`.$table TO $login");
        }
        database($config)->query('SELECT id FROM accounts LIMIT 1');
        if (!is_writable(dirname($file))) throw new RuntimeException('Không thể ghi vào private.');
        $config['samples'] = seed($root);
        if (!file_put_contents($file, "<?php\nreturn ".var_export($config,true).";\n", LOCK_EX)) {
            throw new RuntimeException('Không lưu được cấu hình tại private/local.php.');
        }
        echo "Đã khởi tạo 4 tài khoản và 6 phiếu mẫu.\n";
    }
    echo "Mở http://localhost/ANM_SecureAccess/\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Cài đặt thất bại. '.$e->getMessage().PHP_EOL);
    exit(1);
}
