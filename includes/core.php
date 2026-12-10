<?php
declare(strict_types=1);

if (!defined('SA_WEB_ENTRY')) {
    http_response_code(403);
    exit;
}

// This package is an offline coursework lab served by the student's XAMPP.
$localAddresses = ['127.0.0.1', '::1', '::ffff:127.0.0.1'];
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', $localAddresses, true)
    || preg_match('/^(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]{1,5})?$/i', $_SERVER['HTTP_HOST'] ?? '') !== 1) {
    http_response_code(403);
    exit('SecureAccess chỉ chạy trên localhost.');
}

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; connect-src 'self'; object-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
ini_set('display_errors', '0');
require __DIR__ . '/../config/database.php';

$sessionDir = $dataDir . DIRECTORY_SEPARATOR . 'sessions';
if (!is_dir($sessionDir) && !mkdir($sessionDir, 0700, true) && !is_dir($sessionDir)) {
    http_response_code(500);
    exit('Không tạo được thư mục phiên đăng nhập. Kiểm tra quyền ghi thư mục dữ liệu.');
}
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');
ini_set('session.gc_maxlifetime', '1800');
session_save_path($sessionDir);
session_name('SA15SESSID');
$cookiePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/') . '/';
if ($cookiePath === './') {
    $cookiePath = '/';
}
session_set_cookie_params([
    'lifetime' => 0,
    'path' => $cookiePath,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();

class AppError extends RuntimeException
{
    public int $status;
    public ?string $auditAction;
    public array $auditDetails;

    public function __construct(string $message, int $status = 422, ?string $auditAction = null, array $auditDetails = [])
    {
        parent::__construct($message);
        $this->status = $status;
        $this->auditAction = $auditAction;
        $this->auditDetails = $auditDetails;
    }
}

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function q(string $sql, array $params = []): PDOStatement
{
    global $pdo;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function route(string $page, array $params = []): string
{
    return 'index.php?' . http_build_query(['p' => $page] + $params, '', '&', PHP_QUERY_RFC3986);
}

function go(string $page, array $params = []): void
{
    header('Location: ' . route($page, $params), true, 303);
    exit;
}

function token(): string
{
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

function form(string $action): string
{
    global $p;
    $params = [];
    if ($p === 'record' && isset($_GET['id']) && is_string($_GET['id'])) {
        $params['id'] = $_GET['id'];
    }
    return '<form method="post" action="' . e(route($p, $params)) . '">' . token()
        . '<input type="hidden" name="action" value="' . e($action) . '">';
}

function roleLabel(string $role): string
{
    return ['admin' => 'Quản trị viên', 'staff' => 'Nhân viên', 'user' => 'Người dùng'][$role] ?? 'Không xác định';
}

function audit(string $action, $details = [], ?int $actorId = null): void
{
    global $me;
    $details = is_array($details)
        ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)
        : (string)$details;
    q('INSERT INTO audit_logs(user_id,action,details,ip_address) VALUES(?,?,?,?)', [
        $actorId ?? ($me ? (int)$me['id'] : null), $action, mbSafeLimit((string)$details, 3000),
        $_SERVER['REMOTE_ADDR'] ?? 'CLI',
    ]);
}

function mbSafeLimit(string $text, int $bytes): string
{
    // No mbstring dependency in a standard XAMPP installation.
    return strlen($text) <= $bytes ? $text : substr($text, 0, $bytes);
}

function rejectAccess(string $operation, array $details = []): void
{
    throw new AppError('Bạn không có quyền thực hiện thao tác này hoặc dữ liệu không còn khả dụng.', 403, 'DENIED', ['operation' => $operation] + $details);
}

function input(string $key, int $maxBytes = 200, bool $required = true, bool $trim = true): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) {
        throw new AppError('Dữ liệu nhập không hợp lệ.');
    }
    $value = $trim ? trim($value) : $value;
    if (($required && $value === '') || strlen($value) > $maxBytes || str_contains($value, "\0")) {
        throw new AppError('Vui lòng nhập đầy đủ thông tin và không vượt giới hạn độ dài.');
    }
    return $value;
}

function postId(string $key = 'id', bool $allowBlank = false): ?int
{
    $value = input($key, 20, !$allowBlank);
    if ($allowBlank && $value === '') {
        return null;
    }
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        throw new AppError('Mã dữ liệu không hợp lệ.');
    }
    return $id;
}

function newPassword(): string
{
    $password = input('password', 72, true, false);
    if (strlen($password) < 12) {
        throw new AppError('Mật khẩu phải từ 12 đến 72 byte. Nên dùng một cụm từ dài, riêng cho đồ án.');
    }
    return $password;
}

function emailInput(string $key = 'email'): string
{
    $email = strtolower(input($key, 150));
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        throw new AppError('Địa chỉ email không hợp lệ.');
    }
    return $email;
}

function clearSession(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function requireAdmin(string $operation): void
{
    global $me;
    if (!$me || $me['role'] !== 'admin' || $me['status'] !== 'active') {
        rejectAccess($operation);
    }
}

function latestTestReport(): ?array
{
    global $dataDir, $me;
    if (!$me || $me['role'] !== 'admin') {
        return null;
    }
    $path = $dataDir . '/test-results/latest.json';
    if (!is_file($path) || filesize($path) > 2 * 1024 * 1024) {
        return null;
    }
    $raw = file_get_contents($path);
    $report = $raw !== false ? json_decode($raw, true) : null;
    if (!is_array($report) || ($report['schema_version'] ?? null) !== 1
        || ($report['suite'] ?? '') !== 'HTTP_ACCESS_CONTROL'
        || ($report['isolated'] ?? false) !== true
        || !is_array($report['summary'] ?? null) || !is_array($report['cases'] ?? null)) {
        return null;
    }
    foreach (['total', 'passed', 'failed', 'errors'] as $key) {
        if (!is_int($report['summary'][$key] ?? null) || $report['summary'][$key] < 0) {
            return null;
        }
    }
    if ($report['summary']['total'] !== count($report['cases']) || count($report['cases']) > 1000
        || $report['summary']['total'] !== $report['summary']['passed'] + $report['summary']['failed'] + $report['summary']['errors']) {
        return null;
    }
    foreach (['run_id', 'finished_at_utc', 'php_version'] as $key) {
        if (!is_string($report[$key] ?? null) || strlen($report[$key]) > 200) {
            return null;
        }
    }
    $observed = ['PASS' => 0, 'FAIL' => 0, 'ERROR' => 0];
    foreach ($report['cases'] as $case) {
        if (!is_array($case) || !is_string($case['status'] ?? null) || !isset($observed[$case['status']])) {
            return null;
        }
        foreach (['id', 'name', 'category'] as $key) {
            if (!is_string($case[$key] ?? null)) {
                return null;
            }
        }
        foreach (['expected', 'actual'] as $key) {
            if (!isset($case[$key]) || (!is_scalar($case[$key]) && !is_array($case[$key]))) {
                return null;
            }
        }
        if (!is_array($case['evidence'] ?? null)) {
            return null;
        }
        foreach ($case['evidence'] as $evidence) {
            if (!is_string($evidence)) {
                return null;
            }
        }
        ++$observed[$case['status']];
    }
    if ($observed['PASS'] !== $report['summary']['passed'] || $observed['FAIL'] !== $report['summary']['failed'] || $observed['ERROR'] !== $report['summary']['errors']) {
        return null;
    }
    $report['stale'] = !is_string($report['source_sha256'] ?? null) || !hash_equals(appSourceFingerprint(), $report['source_sha256']);
    return $report;
}

function appSourceFingerprint(): string
{
    $paths = ['index.php', 'includes/core.php', 'includes/authorization.php', 'includes/actions.php', 'config/database.php', 'config/migrations.php', 'config/schema.sqlite.sql', 'config/schema.v2.sql', 'includes/access_features.php'];
    sort($paths, SORT_STRING);
    $bytes = '';
    foreach ($paths as $path) {
        $bytes .= $path . "\n" . hash_file('sha256', dirname(__DIR__) . '/' . $path) . "\n";
    }
    return hash('sha256', $bytes);
}

function renderHttpError(AppError $error): void
{
    global $me;
    http_response_code($error->status);
    $title = [403 => 'Truy cập bị từ chối', 404 => 'Không tìm thấy trang', 409 => 'Thao tác chưa được phép', 422 => 'Thông tin chưa hợp lệ', 500 => 'Không thực hiện được yêu cầu'][$error->status] ?? 'Yêu cầu chưa hoàn tất';
    echo '<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'
        . e($title) . ' | SecureAccess</title><link rel="stylesheet" href="assets/css/secureaccess-v3.css"><link rel="stylesheet" href="assets/css/coursework.css"><link rel="stylesheet" href="assets/css/access-plus.css"><link rel="stylesheet" href="assets/css/v6.css?v=6"><script src="assets/js/v6.js?v=6" defer></script></head><body class="error-page"><main><section class="sa-error"><img class="sa-error-art" src="assets/images/dashboard-access.svg" alt=""><p class="eyebrow">SECUREACCESS / ' . $error->status . '</p><h1>'
        . e($title) . '</h1><p>' . e($error->getMessage()) . '</p><a class="button-link" href="index.php">Về trang chính</a>' . ($error->status===403 && $me ? ' <a class="button-link" href="index.php?p=requests">Yêu cầu cấp quyền</a>' : '') . '</section></main></body></html>';
}

$me = false;
$now = time();
$expired = isset($_SESSION['uid']) && (
    $now - (int)($_SESSION['last'] ?? 0) > 1800
    || $now - (int)($_SESSION['started'] ?? 0) > 28800
);
if ($expired) {
    clearSession();
}
if (isset($_SESSION['uid'])) {
    $candidate = q('SELECT id,fullname,email,role,status,auth_version,created_at FROM users WHERE id=?', [(int)$_SESSION['uid']])->fetch();
    if (!$candidate || $candidate['status'] !== 'active'
        || !in_array($candidate['role'], ['admin', 'staff', 'user'], true)
        || (int)$candidate['auth_version'] !== (int)($_SESSION['auth_version'] ?? 0)) {
        if ($candidate) {
            audit('SESSION_REVOKED', ['reason' => 'status_or_version_changed'], (int)$candidate['id']);
        }
        clearSession();
    } else {
        $me = $candidate;
    }
}
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
if (($_GET['p'] ?? '') !== 'session_status') {
    $_SESSION['last'] = $now;
}
$admin = $me && $me['role'] === 'admin';
$staff = $me && $me['role'] === 'staff';

