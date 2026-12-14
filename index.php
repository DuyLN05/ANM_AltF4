<?php
declare(strict_types=1);
define('SA_WEB_ENTRY', true);
require __DIR__ . '/includes/core.php';
require __DIR__ . '/includes/authorization.php';
require __DIR__ . '/includes/access_features.php';
require __DIR__ . '/includes/actions.php';
require __DIR__ . '/includes/ui.php';

$p = $_GET['p'] ?? ($me ? 'dashboard' : 'login');
$message = '';
$flash = (string)($_SESSION['flash'] ?? '');
unset($_SESSION['flash']);
$record = null;
$pages = ['login', 'register', 'dashboard', 'records', 'record', 'assigned', 'sharing', 'permissions', 'reports', 'profile', 'activity', 'users', 'assignments', 'audit', 'testing', 'session_status', 'requests', 'notifications', 'download'];

try {
    if (!is_string($p) || !in_array($p, $pages, true)) {
        throw new AppError('Đường dẫn không tồn tại hoặc không còn được sử dụng.', 404);
    }
    if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST', 'HEAD'], true)) {
        header('Allow: GET, HEAD, POST');
        throw new AppError('Phương thức yêu cầu không được hỗ trợ.', 405);
    }
    if ($p === 'session_status') {
        header('Content-Type: application/json; charset=UTF-8');
        http_response_code($me ? 200 : 401);
        echo json_encode(['active' => (bool)$me]);
        exit;
    }
    if (!$me && !in_array($p, ['login', 'register'], true)) {
        go('login');
    }
    if ($me && in_array($p, ['login', 'register'], true) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        go('dashboard');
    }
    if (in_array($p, ['users', 'assignments', 'audit'], true)) {
        requireAdmin('page_' . $p);
    }
    if ($p === 'assigned' && !$admin && !$staff) {
        rejectAccess('page_assigned');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $csrf = $_POST['csrf'] ?? '';
        if (!is_string($csrf) || !hash_equals($_SESSION['csrf'], $csrf)) {
            throw new AppError('Phiên biểu mẫu không hợp lệ. Tải lại trang và thực hiện lại thao tác.', 403, 'DENIED_CSRF', ['page' => $p]);
        }
        if (!$me && $p === 'login' && ($_POST['action'] ?? '') === 'recover_password') {
            require __DIR__.'/includes/recover.php';
        }
        $next = handleAction();
        if ($next !== null) {
            go($next[0], $next[1] ?? []);
        }
    }
    if ($p === 'download') {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') throw new AppError('Phương thức không hỗ trợ.',405);
        serveAttachment();
    }
    if ($p === 'record') {
        $rawId = $_GET['id'] ?? '';
        $id = is_string($rawId) ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        if ($id === false) {
            rejectAccess('record_read');
        }
        $record = requireRecord((int)$id);
        audit('RECORD_READ', ['record_id' => (int)$id]);
    }
    render_layout($p, $message, $flash);
} catch (AppError $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($error->auditAction !== null) {
        audit($error->auditAction, $error->auditDetails);
    }
    // No protected view is rendered after authorization or validation fails.
    renderHttpError($error);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('SecureAccess request error: ' . $error->getMessage());
    renderHttpError(new AppError('Không thực hiện được yêu cầu. Hãy thử lại; chi tiết kỹ thuật được lưu trong nhật ký máy chủ.', 500));
}

