<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__.'/cli_common.php';
require __DIR__.'/../config/database.php';
try {
    $email = sa_cli_email($argv[1] ?? '');
    $code = bin2hex(random_bytes(16));
    $pdo->exec('CREATE TABLE IF NOT EXISTS account_recovery(user_id INTEGER PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE, digest TEXT NOT NULL, version INTEGER NOT NULL, expires INTEGER NOT NULL)');
    $stmt = $pdo->prepare("INSERT OR REPLACE INTO account_recovery(user_id,digest,version,expires) SELECT id,?,auth_version,? FROM users WHERE email=? COLLATE NOCASE AND status='active'");
    $stmt->execute([hash('sha256',$code), time()+900, $email]);
    if (!$stmt->rowCount()) throw new RuntimeException('Không tìm thấy tài khoản đang hoạt động.');
    echo "Ma khoi phuc (15 phut): $code\n";
} catch(Throwable $error) { fwrite(STDERR,$error->getMessage().PHP_EOL); exit(1); }
