<?php
declare(strict_types=1);

const SA_SCHEMA_VERSION = 2;

/** Consistent online snapshot, including WAL data; never a raw copy of a live DB. */
function sa_backup(PDO $pdo, string $dataDir, string $reason = 'manual'): string
{
    $backupDir = $dataDir . DIRECTORY_SEPARATOR . 'backups';
    if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true) && !is_dir($backupDir)) {
        throw new RuntimeException('Không tạo được thư mục sao lưu.');
    }
    $safeReason = preg_replace('/[^a-z0-9_-]/i', '', $reason) ?: 'backup';
    $path = $backupDir . DIRECTORY_SEPARATOR . 'secureaccess-' . $safeReason . '-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.sqlite';
    $pdo->exec('VACUUM INTO ' . $pdo->quote($path));
    @chmod($path, 0600);
    $check = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    if ($check->query('PRAGMA quick_check')->fetchColumn() !== 'ok') {
        throw new RuntimeException('Bản sao lưu không vượt qua kiểm tra tính toàn vẹn.');
    }
    $check = null;
    return $path;
}

function sa_columns(PDO $pdo, string $table): array
{
    // Callers supply internal constant identifiers only.
    $columns = $pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC);
    return array_column($columns, 'name');
}

function sa_migrate_v1(PDO $pdo, string $dataDir, bool $newDatabase): void
{
    $version = (int)$pdo->query('PRAGMA user_version')->fetchColumn();
    if ($version === 2) return;
    if ($version > 1) {
        throw new RuntimeException('Cơ sở dữ liệu thuộc phiên bản mới hơn ứng dụng. Không hạ cấp tự động.');
    }
    if ($version === 1) {
        if (!in_array('auth_version', sa_columns($pdo, 'users'), true) || !in_array('assigned_to', sa_columns($pdo, 'records'), true)) {
            throw new RuntimeException('Phiên bản cơ sở dữ liệu không khớp cấu trúc. Hãy kiểm tra bản sao lưu.');
        }
        return;
    }
    $lock = fopen($dataDir . DIRECTORY_SEPARATOR . '.migration.lock', 'c');
    if ($lock === false) {
        throw new RuntimeException('Không mở được khóa nâng cấp dữ liệu.');
    }
    $locked = false;
    $deadline = microtime(true) + 10;
    do {
        $locked = flock($lock, LOCK_EX | LOCK_NB);
        if (!$locked) {
            usleep(100000);
        }
    } while (!$locked && microtime(true) < $deadline);
    if (!$locked) {
        fclose($lock);
        throw new RuntimeException('Một tiến trình khác đang nâng cấp. Hãy thử lại sau.');
    }
    $transaction = false;
    try {
        // A concurrent first request may have completed while we waited.
        $version = (int)$pdo->query('PRAGMA user_version')->fetchColumn();
        if ($version === 1 || $version === 2) {
            return;
        }
        if ($version !== 0) {
            throw new RuntimeException('Không hỗ trợ nâng cấp phiên bản cơ sở dữ liệu này.');
        }
        if ($pdo->query('PRAGMA quick_check')->fetchColumn() !== 'ok') {
            throw new RuntimeException('Cơ sở dữ liệu không vượt qua kiểm tra tính toàn vẹn. Không thay đổi dữ liệu.');
        }
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
        if (!$newDatabase && !in_array('users', $tables, true)) {
            throw new RuntimeException('Đây không phải cơ sở dữ liệu SecureAccess hợp lệ; bảng users bị thiếu.');
        }
        $schema = file_get_contents(__DIR__ . '/schema.sqlite.sql');
        if ($schema === false) {
            throw new RuntimeException('Thiếu tệp schema.sqlite.sql.');
        }
        $userColumns = in_array('users', $tables, true) ? sa_columns($pdo, 'users') : [];
        $required = ['id','fullname','email','password','role','status','created_at'];
        if ($userColumns && array_diff($required, $userColumns)) {
            throw new RuntimeException('Bảng users thiếu cột cần thiết; dừng nâng cấp để bảo vệ dữ liệu.');
        }
        if ($userColumns && array_diff($userColumns, array_merge($required, ['auth_version']))) {
            throw new RuntimeException('Bảng users có cột tùy chỉnh chưa được hỗ trợ; dừng nâng cấp để không mất dữ liệu.');
        }
        $recordsColumns = in_array('records', $tables, true) ? sa_columns($pdo, 'records') : [];
        if ($recordsColumns && array_diff(['id','user_id','title','content','created_at'], $recordsColumns)) {
            throw new RuntimeException('Bảng records thiếu cột cần thiết; dừng nâng cấp.');
        }
        if (!$newDatabase) {
            sa_backup($pdo, $dataDir, 'before-v1');
        }
        // SQLite's documented rebuild procedure: disable FKs BEFORE BEGIN, create
        // replacement, copy, drop old table, rename new table, check all FKs.
        $pdo->exec('PRAGMA foreign_keys = OFF');
        $pdo->exec('BEGIN IMMEDIATE');
        $transaction = true;
        if ($userColumns) {
            $objects = $pdo->query("SELECT sql FROM sqlite_master WHERE tbl_name='users' AND type IN ('index','trigger') AND sql IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
            $sequence = $pdo->query("SELECT seq FROM sqlite_sequence WHERE name='users'")->fetchColumn();
            $pdo->exec("CREATE TABLE users_v1_new (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                fullname TEXT NOT NULL,
                email TEXT NOT NULL COLLATE NOCASE UNIQUE,
                password TEXT NOT NULL,
                role TEXT NOT NULL DEFAULT 'user' CHECK(role IN ('admin','staff','user')),
                status TEXT NOT NULL DEFAULT 'active' CHECK(status IN ('active','locked')),
                auth_version INTEGER NOT NULL DEFAULT 1 CHECK(auth_version >= 1),
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )");
            $authExpression = in_array('auth_version', $userColumns, true) ? 'auth_version' : '1';
            $pdo->exec('INSERT INTO users_v1_new(id,fullname,email,password,role,status,auth_version,created_at) SELECT id,fullname,email,password,role,status,' . $authExpression . ',created_at FROM users');
            $pdo->exec('DROP TABLE users');
            $pdo->exec('ALTER TABLE users_v1_new RENAME TO users');
            foreach ($objects as $sql) {
                $pdo->exec($sql);
            }
            if ($sequence !== false) {
                $statement = $pdo->prepare("UPDATE sqlite_sequence SET seq=MAX(seq, ?) WHERE name='users'");
                $statement->execute([(int)$sequence]);
            }
        }
        if ($recordsColumns) {
            if (!in_array('assigned_to', $recordsColumns, true)) {
                $pdo->exec('ALTER TABLE records ADD COLUMN assigned_to INTEGER REFERENCES users(id) ON DELETE SET NULL');
            }
            if (!in_array('updated_at', $recordsColumns, true)) {
                // SQLite ADD COLUMN cannot use CURRENT_TIMESTAMP; existing values
                // are initialized here and application writes set updated_at.
                $pdo->exec('ALTER TABLE records ADD COLUMN updated_at TEXT');
                $pdo->exec('UPDATE records SET updated_at=created_at WHERE updated_at IS NULL');
            }
        }
        $pdo->exec($schema);
        if ($pdo->query('PRAGMA foreign_key_check')->fetch() !== false) {
            throw new RuntimeException('Khóa ngoại không hợp lệ. Đã hủy nâng cấp; cơ sở dữ liệu cũ được giữ nguyên.');
        }
        $pdo->exec('PRAGMA user_version = ' . 1);
        $pdo->exec('COMMIT');
        $transaction = false;
    } catch (Throwable $error) {
        if ($transaction) {
            $pdo->exec('ROLLBACK');
        }
        throw $error;
    } finally {
        $pdo->exec('PRAGMA foreign_keys = ON');
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** Version 2 adds columns and tables only; never rebuilds existing user records. */
function sa_migrate(PDO $pdo, string $dataDir, bool $newDatabase): void
{
    $version = (int)$pdo->query('PRAGMA user_version')->fetchColumn();
    if ($version === 0) sa_migrate_v1($pdo, $dataDir, $newDatabase);
    $version = (int)$pdo->query('PRAGMA user_version')->fetchColumn();
    if ($version === 2) return;
    if ($version !== 1) throw new RuntimeException('Phiên bản dữ liệu không được hỗ trợ.');
    $lock = fopen($dataDir . DIRECTORY_SEPARATOR . '.migration.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('Không khóa được quá trình nâng cấp.');
    $transaction = false;
    try {
        if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() === 2) return;
        if ($pdo->query('PRAGMA quick_check')->fetchColumn() !== 'ok') throw new RuntimeException('Dữ liệu không toàn vẹn.');
        sa_backup($pdo, $dataDir, 'before-v2');
        $sql = file_get_contents(__DIR__ . '/schema.v2.sql');
        if ($sql === false) throw new RuntimeException('Thiếu schema.v2.sql');
        $pdo->exec('BEGIN IMMEDIATE'); $transaction = true;
        $pdo->exec($sql);
        if ($pdo->query('PRAGMA foreign_key_check')->fetch() !== false) throw new RuntimeException('Khóa ngoại không hợp lệ.');
        $pdo->exec('PRAGMA user_version=2');
        $pdo->exec('COMMIT'); $transaction = false;
    } catch (Throwable $e) {
        if ($transaction) $pdo->exec('ROLLBACK');
        throw $e;
    } finally { flock($lock, LOCK_UN); fclose($lock); }
}
