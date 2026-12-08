<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

function sa_cli_email(string $email): string
{
    $email = strtolower(trim($email));
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Email không hợp lệ.');
    }
    return $email;
}

function sa_cli_password(): string
{
    // 24 random bytes; no password passed in command arguments or source code.
    return rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
}

function sa_cli_audit(PDO $pdo, ?int $userId, string $action, string $details): void
{
    $statement = $pdo->prepare('INSERT INTO audit_logs(user_id,action,details,ip_address) VALUES(?,?,?,?)');
    $statement->execute([$userId, $action, $details, 'local-cli']);
}

function sa_cli_admin(PDO $pdo, string $email, string $name, bool $requireExisting = false): array
{
    $email = sa_cli_email($email);
    $name = trim($name);
    if ($name === '' || strlen($name) > 150) {
        throw new InvalidArgumentException('Tên cần từ 1 đến 150 byte.');
    }
    $pdo->beginTransaction();
    try {
        $statement = $pdo->prepare('SELECT id,role,status FROM users WHERE email=?');
        $statement->execute([$email]);
        $account = $statement->fetch();
        $password = null;
        if ($account) {
            if ($account['status'] !== 'active') {
                throw new RuntimeException('Tài khoản đang bị khóa. Không tự động mở khóa hoặc đổi quyền.');
            }
            $id = (int)$account['id'];
            if ($account['role'] !== 'admin') {
                // Match the web policy: leaving Staff revokes its assignments.
                // Otherwise a later return to Staff could reactivate stale grants.
                if ($account['role'] === 'staff') {
                    $pdo->prepare('UPDATE records SET assigned_to=NULL,updated_at=CURRENT_TIMESTAMP WHERE assigned_to=?')->execute([$id]);
                }
                $pdo->prepare("UPDATE users SET role='admin',auth_version=auth_version+1 WHERE id=?")->execute([$id]);
                sa_cli_audit($pdo, $id, 'ADMIN_GRANTED_CLI', 'Operator granted admin role; previous sessions invalidated.');
            }
        } else {
            if ($requireExisting) {
                throw new RuntimeException('Không tìm thấy tài khoản. Đăng ký trước hoặc dùng php tools/setup.php admin email@example.test.');
            }
            $password = sa_cli_password();
            $pdo->prepare("INSERT INTO users(fullname,email,password,role) VALUES(?,?,?,'admin')")
                ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
            $id = (int)$pdo->lastInsertId();
            sa_cli_audit($pdo, $id, 'ADMIN_CREATED_CLI', 'Operator created administrator.');
        }
        $pdo->commit();
        return ['id' => $id, 'email' => $email, 'password' => $password];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}
