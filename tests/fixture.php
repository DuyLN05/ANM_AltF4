<?php
declare(strict_types=1);

// This file is included only by tests/run.php. It never opens the live database.
if (PHP_SAPI !== 'cli' || !defined('SA_TEST_RUNNER') || SA_TEST_RUNNER !== true) {
    http_response_code(404);
    exit;
}

/** @return array{pdo:PDO,users:array,records:array,markers:array} */
function buildTestFixture(string $fixtureDir): array
{
    if (!is_file($fixtureDir . '/test-fixture.marker') ||
        !str_starts_with(basename($fixtureDir), 'secureaccess-tests-')) {
        throw new RuntimeException('Thư mục kiểm thử chưa được đánh dấu an toàn.');
    }
    putenv('SA_DATA_DIR=' . $fixtureDir);
    define('SA_CREATE_DATABASE', true);
    require dirname(__DIR__) . '/config/database.php';
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        throw new RuntimeException('Không khởi tạo được cơ sở dữ liệu kiểm thử.');
    }

    $users = [];
    foreach (['admin' => 'admin', 'admin2' => 'admin', 'staff' => 'staff',
              'staff2' => 'staff', 'alice' => 'user', 'bob' => 'user'] as $key => $role) {
        $password = bin2hex(random_bytes(18)) . 'Aa9!';
        $email = $key . '@fixture.test';
        $s = $pdo->prepare('INSERT INTO users(fullname,email,password,role,status) VALUES(?,?,?,?,?)');
        $s->execute(['Kiểm thử ' . $key, $email, password_hash($password, PASSWORD_DEFAULT), $role, 'active']);
        $users[$key] = ['id' => (int)$pdo->lastInsertId(), 'email' => $email, 'password' => $password];
    }
    $records = [];
    $markers = [];
    foreach (['alice' => 'alice', 'bob' => 'bob', 'staff_own' => 'staff',
              'assigned' => 'alice', 'admin_target' => 'bob'] as $key => $owner) {
        $markers[$key] = 'FIXTURE_' . strtoupper($key) . '_' . bin2hex(random_bytes(10));
        $s = $pdo->prepare('INSERT INTO records(user_id,title,content,assigned_to) VALUES(?,?,?,?)');
        $s->execute([$users[$owner]['id'], 'Hồ sơ thử nghiệm ' . $key,
                     $markers[$key], $key === 'assigned' ? $users['staff']['id'] : null]);
        $records[$key] = (int)$pdo->lastInsertId();
    }
    return ['pdo' => $pdo, 'users' => $users, 'records' => $records, 'markers' => $markers];
}
