<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/cli_common.php';
$command = $argv[1] ?? 'help';
$help = <<<'HELP'
SecureAccess — công cụ cài đặt cục bộ (không mở qua trình duyệt)
  php tools/setup.php init
      Tạo cơ sở dữ liệu mới nếu chưa có, hoặc nâng cấp dữ liệu hiện có.
  php tools/setup.php admin admin@example.test "Tên quản trị viên"
      Tạo admin mới với mật khẩu ngẫu nhiên, hoặc cấp quyền cho tài khoản đang hoạt động.
      Không thay đổi mật khẩu của tài khoản đã tồn tại.
  php tools/setup.php demo
      Tạo 4 tài khoản mẫu + hồ sơ, phân công và chia sẻ mẫu; không ghi đè tài khoản cũ.
  php tools/setup.php reset-password email@example.test
      Đặt mật khẩu ngẫu nhiên mới và vô hiệu hóa các phiên cũ; không mở khóa tài khoản.
  php tools/backup.php
      Sao lưu nhất quán cơ sở dữ liệu vào secureaccess_data/backups.

Mật khẩu mới chỉ được in một lần. Lưu riêng trước khi đóng Terminal.
Không dùng tài khoản mẫu cho dữ liệu thật. Tệp SQLite luôn nằm ngoài htdocs.
HELP;
if (!in_array($command, ['init','admin','demo','reset-password'], true)) {
    echo $help . PHP_EOL;
    exit(in_array($command, ['help','--help','-h'], true) ? 0 : 1);
}
// Initialization is explicit and available to the local command line only.
define('SA_CREATE_DATABASE', in_array($command, ['init','admin','demo'], true));
require __DIR__ . '/../config/database.php';
try {
    if ($command === 'init') {
        echo "Sẵn sàng. Dữ liệu: " . $dbPath . PHP_EOL;
        echo 'Tài khoản hiện có: ' . $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() . PHP_EOL;
        echo 'Hồ sơ hiện có: ' . $pdo->query('SELECT COUNT(*) FROM records')->fetchColumn() . PHP_EOL;
        echo "Dữ liệu cũ được giữ lại. Nếu đã nâng cấp, bản sao lưu nằm trong secureaccess_data/backups." . PHP_EOL;
        exit;
    }
    if ($command === 'admin') {
        $created = sa_cli_admin($pdo, $argv[2] ?? '', $argv[3] ?? 'Quản trị viên');
        echo "Quản trị viên: " . $created['email'] . ' (ID ' . $created['id'] . ')' . PHP_EOL;
        if ($created['password'] !== null) {
            echo "Mật khẩu mới (lưu ngay): " . $created['password'] . PHP_EOL;
        } else {
            echo "Giữ nguyên mật khẩu hiện tại. Nếu vừa cấp quyền, hãy đăng nhập lại." . PHP_EOL;
        }
        exit;
    }
    if ($command === 'reset-password') {
        $email = sa_cli_email($argv[2] ?? '');
        $statement = $pdo->prepare('SELECT id FROM users WHERE email=?');
        $statement->execute([$email]);
        $id = $statement->fetchColumn();
        if ($id === false) {
            throw new RuntimeException('Không tìm thấy tài khoản.');
        }
        $password = sa_cli_password();
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE users SET password=?,auth_version=auth_version+1 WHERE id=?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
        sa_cli_audit($pdo, (int)$id, 'PASSWORD_RESET_CLI', 'Operator reset password; previous sessions invalidated.');
        $pdo->commit();
        echo "Đã đổi mật khẩu cho " . $email . PHP_EOL;
        echo "Mật khẩu mới (lưu ngay): " . $password . PHP_EOL;
        exit;
    }
    // Fixed addresses identify fixtures; actual passwords are random per install.
    $fixtures = [
        'admin' => ['Admin mẫu', 'admin.demo@secureaccess.test', 'admin'],
        'staff' => ['Nhân viên mẫu', 'staff.demo@secureaccess.test', 'staff'],
        'user_a' => ['Người dùng A', 'user.a.demo@secureaccess.test', 'user'],
        'user_b' => ['Người dùng B', 'user.b.demo@secureaccess.test', 'user'],
    ];
    $accounts = [];
    $output = [];
    $pdo->beginTransaction();
    foreach ($fixtures as $key => [$name, $email, $role]) {
        $statement = $pdo->prepare('SELECT id,role,status FROM users WHERE email=?');
        $statement->execute([$email]);
        $existing = $statement->fetch();
        if ($existing) {
            if ($existing['role'] !== $role || $existing['status'] !== 'active') {
                throw new RuntimeException('Tài khoản mẫu ' . $email . ' đã bị đổi quyền hoặc khóa. Giữ nguyên dữ liệu; hãy chọn cơ sở dữ liệu thực hành riêng.');
            }
            $accounts[$key] = (int)$existing['id'];
            $output[] = $email . ' | đã tồn tại, giữ nguyên mật khẩu';
        } else {
            $password = sa_cli_password();
            $pdo->prepare('INSERT INTO users(fullname,email,password,role) VALUES(?,?,?,?)')
                ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
            $accounts[$key] = (int)$pdo->lastInsertId();
            $output[] = $email . ' | ' . $role . ' | mật khẩu: ' . $password;
        }
    }
    $recordSpecs = [
        'a_private' => [$accounts['user_a'], '[Mẫu] Hồ sơ riêng của A', 'Chỉ A và quản trị viên được truy cập hồ sơ này.', null],
        'b_private' => [$accounts['user_b'], '[Mẫu] Hồ sơ riêng của B', 'Dùng mã hồ sơ này để thử truy cập bằng tài khoản A: máy chủ phải từ chối.', null],
        'a_assigned' => [$accounts['user_a'], '[Mẫu] Hồ sơ A giao nhân viên', 'Nhân viên được phân công có thể xem/sửa; không được xóa hoặc chia sẻ hồ sơ của A.', $accounts['staff']],
        'b_shared' => [$accounts['user_b'], '[Mẫu] Hồ sơ B chia sẻ cho A', 'A chỉ có quyền xem bản chia sẻ. Quyền sửa/xóa vẫn thuộc chủ sở hữu và quản trị viên.', null],
        'staff_own' => [$accounts['staff'], '[Mẫu] Hồ sơ riêng của nhân viên', 'Nhân viên có các quyền chủ sở hữu với hồ sơ do chính mình tạo.', null],
    ];
    $records = [];
    $createdSharedRecord = false;
    foreach ($recordSpecs as $key => [$owner, $title, $content, $assigned]) {
        $statement = $pdo->prepare('SELECT id FROM records WHERE user_id=? AND title=? ORDER BY id LIMIT 1');
        $statement->execute([$owner, $title]);
        $existing = $statement->fetchColumn();
        if ($existing !== false) {
            $records[$key] = (int)$existing;
            continue;
        }
        $pdo->prepare('INSERT INTO records(user_id,title,content,assigned_to,updated_at) VALUES(?,?,?,?,CURRENT_TIMESTAMP)')
            ->execute([$owner, $title, $content, $assigned]);
        $records[$key] = (int)$pdo->lastInsertId();
        if ($key === 'b_shared') {
            $createdSharedRecord = true;
        }
    }
    // Do not recreate a share that a user intentionally revoked after seeding.
    if ($createdSharedRecord) {
        $pdo->prepare('INSERT INTO personal_shares(record_id,recipient_id) VALUES(?,?)')
            ->execute([$records['b_shared'], $accounts['user_a']]);
    }
    sa_cli_audit($pdo, $accounts['admin'], 'DEMO_SEEDED_CLI', 'Operator created missing sample accounts and records; existing data and passwords preserved.');
    $pdo->commit();
    echo "TÀI KHOẢN MẪU — lưu mật khẩu trước khi đóng Terminal" . PHP_EOL;
    echo implode(PHP_EOL, $output) . PHP_EOL . PHP_EOL;
    echo "MÃ HỒ SƠ DÙNG ĐỂ THỬ QUYỀN" . PHP_EOL;
    foreach ($records as $key => $id) {
        echo $key . ': ' . $id . PHP_EOL;
    }
    echo PHP_EOL . "Chạy lại lệnh sẽ giữ nguyên tài khoản, hồ sơ, mật khẩu và những quyền đã thu hồi." . PHP_EOL;
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Lỗi: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
