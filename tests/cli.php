<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/../tools/cli_common.php';
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "Cần PHP với pdo_sqlite.\n");
    exit(1);
}
// An isolated in-memory DB exercises the actual CLI promotion function.
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec('PRAGMA foreign_keys=ON');
$schema = file_get_contents(__DIR__ . '/../config/schema.sqlite.sql');
if ($schema === false) {
    throw new RuntimeException('Missing test schema.');
}
$pdo->exec($schema);
$pdo->exec("INSERT INTO users(id,fullname,email,password,role) VALUES(1,'Owner','owner@cli.test','unchanged-owner-hash','user'),(2,'Staff','staff@cli.test','unchanged-staff-hash','staff'),(3,'Other staff','other@cli.test','unchanged-other-hash','staff')");
$pdo->exec("INSERT INTO records(id,user_id,title,content,assigned_to,updated_at) VALUES(11,1,'Assigned to target','Private fixture',2,'2000-01-01 00:00:00'),(12,1,'Assigned to other','Other private fixture',3,'2000-01-01 00:00:00')");
$results = [];
try {
    $result = sa_cli_admin($pdo, 'staff@cli.test', 'Ignored existing name', true);
    $account = $pdo->query('SELECT * FROM users WHERE id=2')->fetch();
    $record = $pdo->query('SELECT * FROM records WHERE id=11')->fetch();
    $results['CLI promotion changes role and revokes existing sessions'] = $account['role'] === 'admin' && (int)$account['auth_version'] === 2;
    $results['Leaving Staff revokes assigned-record grant in the same transaction'] = $record['assigned_to'] === null && (int)$record['user_id'] === 1 && $record['updated_at'] !== '2000-01-01 00:00:00';
    $results['Existing credential and profile preserved'] = $account['password'] === 'unchanged-staff-hash' && $account['fullname'] === 'Staff' && $result['password'] === null;
    $results['Other staff assignment unaffected'] = (int)$pdo->query('SELECT assigned_to FROM records WHERE id=12')->fetchColumn() === 3;
    $pdo->exec("UPDATE users SET role='user',auth_version=auth_version+1 WHERE id=2");
    $pdo->exec("UPDATE users SET role='staff',auth_version=auth_version+1 WHERE id=2");
    $results['Later return to Staff cannot revive old assignment'] = (int)$pdo->query('SELECT COUNT(*) FROM records WHERE assigned_to=2')->fetchColumn() === 0;
    $results['Foreign key validity retained'] = $pdo->query('PRAGMA foreign_key_check')->fetch() === false;
} catch (Throwable $error) {
    $results['Unexpected exception: ' . $error->getMessage()] = false;
}
$failed = 0;
foreach ($results as $name => $pass) {
    echo ($pass ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    if (!$pass) $failed++;
}
echo 'CLI policy: ' . (count($results) - $failed) . ' PASS, ' . $failed . ' FAIL.' . PHP_EOL;
exit($failed ? 1 : 0);
