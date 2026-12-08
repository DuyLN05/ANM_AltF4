<?php
declare(strict_types=1);
/** Tests use only fresh temporary fixtures, never the installed database. */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require __DIR__ . '/../config/migrations.php';
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "Cần PHP với pdo_sqlite.\n");
    exit(1);
}
$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'secureaccess-migration-' . bin2hex(random_bytes(8));
mkdir($root, 0700, true);
$passed = 0;
$failed = 0;
function checkMigration(bool $ok, string $name): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo '[PASS] ' . $name . PHP_EOL;
    } else {
        $failed++;
        echo '[FAIL] ' . $name . PHP_EOL;
    }
}
function legacyFixture(string $dir): PDO
{
    mkdir($dir, 0700, true);
    $pdo = new PDO('sqlite:' . $dir . '/secureaccess.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec(<<<'SQL'
CREATE TABLE users(id INTEGER PRIMARY KEY AUTOINCREMENT,fullname TEXT NOT NULL,email TEXT NOT NULL COLLATE NOCASE UNIQUE,password TEXT NOT NULL,role TEXT NOT NULL DEFAULT 'user' CHECK(role IN ('admin','user')),status TEXT NOT NULL DEFAULT 'active' CHECK(status IN ('active','locked')),created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE records(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL REFERENCES users(id),title TEXT NOT NULL,content TEXT NOT NULL,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE personal_shares(id INTEGER PRIMARY KEY,record_id INTEGER NOT NULL REFERENCES records(id) ON DELETE CASCADE,recipient_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE(record_id,recipient_id));
CREATE TABLE reports(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL REFERENCES users(id),title TEXT NOT NULL,description TEXT NOT NULL,severity TEXT NOT NULL CHECK(severity IN ('low','medium','high','critical')),status TEXT NOT NULL DEFAULT 'open' CHECK(status IN ('open','resolved')),created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE audit_logs(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,action TEXT NOT NULL,details TEXT,ip_address TEXT,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE security_tests(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL REFERENCES users(id),test_type TEXT NOT NULL,test_mode TEXT NOT NULL CHECK(test_mode IN ('vulnerable','secure')),result TEXT NOT NULL CHECK(result IN ('PASS','FAIL')),details TEXT,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE login_attempts(id INTEGER PRIMARY KEY AUTOINCREMENT,email TEXT NOT NULL,ip_address TEXT NOT NULL,attempted_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE INDEX legacy_users_status_index ON users(status);
CREATE TRIGGER legacy_user_name_audit AFTER UPDATE OF fullname ON users BEGIN INSERT INTO audit_logs(user_id,action,details,ip_address) VALUES(NEW.id,'LEGACY_TRIGGER','name updated','test'); END;
INSERT INTO users(id,fullname,email,password,role,status,created_at) VALUES(1,'Admin fixture','admin@migration.test','fixture-hash-admin','admin','active','2026-01-01 00:00:00'),(2,'Owner fixture','owner@migration.test','fixture-hash-owner','user','active','2026-01-02 00:00:00'),(3,'Reader fixture','reader@migration.test','fixture-hash-reader','user','locked','2026-01-03 00:00:00');
INSERT INTO users(id,fullname,email,password,role) VALUES(100,'Deleted fixture','deleted@migration.test','fixture-hash','user');
DELETE FROM users WHERE id=100;
INSERT INTO records(id,user_id,title,content,created_at) VALUES(41,2,'Preserve record','PRIVATE FIXTURE CONTENT','2026-01-04 00:00:00');
INSERT INTO personal_shares(id,record_id,recipient_id,created_at) VALUES(51,41,3,'2026-01-05 00:00:00');
INSERT INTO reports(id,user_id,title,description,severity) VALUES(61,2,'Preserve report','fixture description','high');
INSERT INTO audit_logs(id,user_id,action,details,ip_address) VALUES(71,2,'LEGACY_EVENT','fixture log','127.0.0.1');
INSERT INTO security_tests(id,user_id,test_type,test_mode,result,details) VALUES(81,2,'IDOR','secure','PASS','Old simulated result, retained only');
INSERT INTO login_attempts(id,email,ip_address) VALUES(91,'owner@migration.test','127.0.0.1');
SQL);
    $pdo->exec('PRAGMA foreign_keys=ON');
    return $pdo;
}
function removeFixture(string $path): void
{
    foreach (new DirectoryIterator($path) as $entry) {
        if ($entry->isDot()) {
            continue;
        }
        if ($entry->isDir() && !$entry->isLink()) {
            removeFixture($entry->getPathname());
        } else {
            unlink($entry->getPathname());
        }
    }
    rmdir($path);
}
try {
    $dir = $root . '/legacy';
    $pdo = legacyFixture($dir);
    $originalUsers = $pdo->query('SELECT id,fullname,email,password,role,status,created_at FROM users ORDER BY id')->fetchAll();
    $originalTables = [];
    foreach (['personal_shares','reports','audit_logs','security_tests','login_attempts'] as $table) {
        $originalTables[$table] = $pdo->query('SELECT * FROM ' . $table . ' ORDER BY id')->fetchAll();
    }
    sa_migrate($pdo, $dir, false);
    checkMigration((int)$pdo->query('PRAGMA user_version')->fetchColumn() === SA_SCHEMA_VERSION, 'Legacy database upgrades to version 2');
    checkMigration($originalUsers === $pdo->query('SELECT id,fullname,email,password,role,status,created_at FROM users ORDER BY id')->fetchAll(), 'Existing IDs, passwords, roles, lock status and timestamps are preserved');
    foreach ($originalTables as $table => $rows) {
        $after = $pdo->query('SELECT * FROM ' . $table . ' ORDER BY id')->fetchAll();
        if ($table === 'personal_shares') { foreach ($after as &$item) unset($item['expires_at']); unset($item); }
        checkMigration($rows === $after, 'Legacy ' . $table . ' rows preserved');
    }
    $record = $pdo->query('SELECT * FROM records WHERE id=41')->fetch();
    checkMigration($record['content'] === 'PRIVATE FIXTURE CONTENT' && (int)$record['user_id'] === 2 && $record['updated_at'] === $record['created_at'] && $record['assigned_to'] === null, 'Record ownership, data and timestamps preserved; assignment initially empty');
    checkMigration((int)$pdo->query('SELECT MIN(auth_version) FROM users')->fetchColumn() === 1, 'Old accounts receive auth_version 1');
    checkMigration($pdo->query('PRAGMA foreign_key_check')->fetch() === false && (int)$pdo->query('PRAGMA foreign_keys')->fetchColumn() === 1, 'Foreign keys valid and enforcement restored');
    checkMigration((int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE name IN ('legacy_users_status_index','legacy_user_name_audit')")->fetchColumn() === 2, 'Custom user index and trigger retained');
    $pdo->exec("INSERT INTO users(fullname,email,password,role) VALUES('Staff fixture','staff@migration.test','fixture-hash-staff','staff')");
    $staffId = (int)$pdo->lastInsertId();
    checkMigration($staffId === 101, 'Staff role accepted and prior AUTOINCREMENT high-water mark retained');
    $pdo->prepare('UPDATE records SET assigned_to=? WHERE id=41')->execute([$staffId]);
    checkMigration((int)$pdo->query('SELECT assigned_to FROM records WHERE id=41')->fetchColumn() === $staffId, 'Staff assignment stored with valid user reference');
    $backupFiles = glob($dir . '/backups/*.sqlite') ?: [];
    checkMigration(count($backupFiles) === 2, 'Backups produced before each structural migration');
    $v1Files = glob($dir . '/backups/*before-v1*.sqlite') ?: [];
    $snapshot = new PDO('sqlite:' . $v1Files[0]);
    checkMigration((int)$snapshot->query('PRAGMA user_version')->fetchColumn() === 0 && $snapshot->query('SELECT password FROM users WHERE id=2')->fetchColumn() === 'fixture-hash-owner', 'Backup contains original schema version and original credentials');
    $snapshot = null;
    $beforeRepeat = hash_file('sha256', $dir . '/secureaccess.sqlite');
    sa_migrate($pdo, $dir, false);
    checkMigration(count(glob($dir . '/backups/*.sqlite') ?: []) === 2 && $beforeRepeat === hash_file('sha256', $dir . '/secureaccess.sqlite'), 'Repeat initialization is idempotent and creates no extra backup');
    $pdo = null;

    $invalidDir = $root . '/invalid-fk';
    $bad = legacyFixture($invalidDir);
    $bad->exec('PRAGMA foreign_keys=OFF');
    $bad->exec("INSERT INTO records(user_id,title,content) VALUES(999,'Orphan fixture','must not be silently repaired')");
    $bad->exec('PRAGMA foreign_keys=ON');
    $rejected = false;
    try {
        sa_migrate($bad, $invalidDir, false);
    } catch (Throwable $error) {
        $rejected = true;
    }
    checkMigration($rejected && (int)$bad->query('PRAGMA user_version')->fetchColumn() === 0, 'Invalid legacy foreign key causes rollback, not a partial upgrade');
    checkMigration(!in_array('auth_version', sa_columns($bad, 'users'), true) && (int)$bad->query('SELECT COUNT(*) FROM records WHERE user_id=999')->fetchColumn() === 1, 'Failed upgrade keeps original schema and problematic record available for diagnosis');
    checkMigration(count(glob($invalidDir . '/backups/*.sqlite') ?: []) === 1 && (int)$bad->query('PRAGMA foreign_keys')->fetchColumn() === 1, 'Failed upgrade keeps backup and restores FK enforcement');
    $bad = null;

    $customDir = $root . '/custom-column';
    $custom = legacyFixture($customDir);
    $custom->exec('ALTER TABLE users ADD COLUMN custom_value TEXT');
    $custom->exec("UPDATE users SET custom_value='DO NOT DROP' WHERE id=2");
    $rejected = false;
    try {
        sa_migrate($custom, $customDir, false);
    } catch (Throwable $error) {
        $rejected = true;
    }
    checkMigration($rejected && $custom->query('SELECT custom_value FROM users WHERE id=2')->fetchColumn() === 'DO NOT DROP', 'Unknown user columns stop migration rather than silently discarding data');
    $custom = null;
} catch (Throwable $error) {
    $failed++;
    fwrite(STDERR, '[ERROR] ' . $error->getMessage() . PHP_EOL);
} finally {
    $pdo = $bad = $custom = $snapshot = null;
    removeFixture($root);
}
echo PHP_EOL . 'Migration: ' . $passed . ' PASS, ' . $failed . ' FAIL.' . PHP_EOL;
exit($failed === 0 ? 0 : 1);
