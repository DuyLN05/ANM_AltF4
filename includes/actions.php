<?php
declare(strict_types=1);
if (!defined('SA_WEB_ENTRY')) {
    http_response_code(403);
    exit;
}

/**
 * Whitelisted commands; no client-supplied role, owner, or user_id is trusted.
 * All authenticated writes acquire a SQLite writer lock then re-read the actor.
 * This keeps authorization and the corresponding mutation in one transaction.
 */
function handleAction(): ?array
{
    global $pdo, $me, $admin, $staff;
    $action = input('action', 40);

    if ($action === 'register' && !$me) {
        $fullname = input('fullname', 100);
        $email = emailInput();
        $hash = password_hash(newPassword(), PASSWORD_DEFAULT);
        try {
            q("INSERT INTO users(fullname,email,password,role,status,auth_version) VALUES(?,?,?,'user','active',1)", [$fullname, $email, $hash]);
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? null) === 19) {
                throw new AppError('Không thể đăng ký với email này. Hãy dùng email khác hoặc đăng nhập tài khoản đã có.');
            }
            throw $error;
        }
        audit('REGISTER', ['new_user_id' => (int)$pdo->lastInsertId()]);
        $_SESSION['flash'] = 'Đã tạo tài khoản Người dùng. Bạn có thể đăng nhập.';
        return ['login'];
    }

    if ($action === 'login' && !$me) {
        $email = emailInput();
        $password = input('password', 72, true, false);
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $pdo->beginTransaction();
        // Take the writer lock so parallel failed attempts cannot skip the limit.
        q("DELETE FROM login_attempts WHERE attempted_at < datetime('now','-1 day')");
        $emailAttempts = (int)q("SELECT COUNT(*) FROM login_attempts WHERE attempted_at > datetime('now','-15 minutes') AND email=?", [$email])->fetchColumn();
        $ipAttempts = (int)q("SELECT COUNT(*) FROM login_attempts WHERE attempted_at > datetime('now','-15 minutes') AND ip_address=?", [$ip])->fetchColumn();
        if ($emailAttempts >= 5 || $ipAttempts >= 30) {
            throw new AppError('Có quá nhiều lần đăng nhập sai. Vui lòng thử lại sau 15 phút.', 429);
        }
        $user = q('SELECT * FROM users WHERE email=? COLLATE NOCASE', [$email])->fetch();
        // The dummy bcrypt hash still performs a password check for unknown accounts.
        $dummy = '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
        $validPassword = password_verify($password, $user ? $user['password'] : $dummy);
        if (!$user || !$validPassword || $user['status'] !== 'active' || !in_array($user['role'], ['admin', 'staff', 'user'], true)) {
            q('INSERT INTO login_attempts(email,ip_address) VALUES(?,?)', [$email, $ip]);
            audit('LOGIN_FAILED');
            $pdo->commit();
            throw new AppError('Email, mật khẩu hoặc trạng thái tài khoản không hợp lệ.', 422);
        }
        $pdo->commit();
        session_regenerate_id(true);
        $_SESSION = [
            'uid' => (int)$user['id'], 'auth_version' => (int)$user['auth_version'],
            'started' => time(), 'last' => time(), 'csrf' => bin2hex(random_bytes(32)),
        ];
        $me = $user;
        audit('LOGIN');
        return ['dashboard'];
    }

    if (!$me) {
        rejectAccess('unauthenticated_' . $action);
    }
    $allowed = ['logout', 'record_add', 'record_edit', 'record_delete', 'share_add', 'share_remove', 'assign', 'user_update', 'profile', 'password', 'report', 'resolve', 'classification', 'request_add', 'request_decide', 'request_cancel', 'notifications_read', 'attachment_add', 'attachment_remove'];
    if (!in_array($action, $allowed, true)) {
        rejectAccess('unknown_action');
    }

    $pdo->beginTransaction();
    // No value is changed here; obtaining the write lock makes revocations atomic.
    q('UPDATE users SET auth_version=auth_version WHERE id=?', [$me['id']]);
    $fresh = q('SELECT id,fullname,email,role,status,auth_version,created_at FROM users WHERE id=?', [$me['id']])->fetch();
    if (!$fresh || $fresh['status'] !== 'active'
        || (int)$fresh['auth_version'] !== (int)$_SESSION['auth_version']
        || !in_array($fresh['role'], ['admin', 'staff', 'user'], true)) {
        $pdo->rollBack();
        clearSession();
        $me = false;
        $admin = $staff = false;
        return ['login'];
    }
    $me = $fresh;
    $admin = $me['role'] === 'admin';
    $staff = $me['role'] === 'staff';
    $next = ['dashboard'];
    $flash = '';

    switch ($action) {
        case 'classification': case 'request_add': case 'request_decide': case 'request_cancel': case 'notifications_read': case 'attachment_add': case 'attachment_remove':
            [$next,$flash] = handleAccessFeature($action);
            break;
        case 'logout':
            audit('LOGOUT');
            $pdo->commit();
            clearSession();
            $me = false;
            return ['login'];

        case 'record_add':
            q('INSERT INTO records(user_id,title,content,updated_at) VALUES(?,?,?,CURRENT_TIMESTAMP)', [
                $me['id'], input('title', 200), input('content', 10000),
            ]);
            $id = (int)$pdo->lastInsertId();
            audit('RECORD_CREATED', ['record_id' => $id]);
            $next = ['record', ['id' => $id]];
            $flash = 'Đã tạo hồ sơ thuộc quyền sở hữu của bạn.';
            break;

        case 'record_edit':
            $id = postId();
            requireRecord($id, 'edit');
            q('UPDATE records SET title=?,content=?,updated_at=CURRENT_TIMESTAMP WHERE id=?', [
                input('title', 200), input('content', 10000), $id,
            ]);
            audit('RECORD_UPDATED', ['record_id' => $id]);
            $next = ['record', ['id' => $id]];
            $flash = 'Đã lưu thay đổi. Chủ sở hữu và quyền phân công không thay đổi từ biểu mẫu này.';
            break;

        case 'record_delete':
            $id = postId();
            requireRecord($id, 'delete');
            if (input('confirm_delete', 1, false) !== '1') {
                throw new AppError('Hãy đánh dấu xác nhận trước khi xóa hồ sơ.');
            }
            q('DELETE FROM records WHERE id=?', [$id]);
            audit('RECORD_DELETED', ['record_id' => $id]);
            $next = ['records'];
            $flash = 'Đã xóa hồ sơ và các quyền chia sẻ của hồ sơ đó.';
            break;

        case 'share_add':
            $id = postId();
            $record = requireRecord($id, 'share');
            if ($record['classification'] === 'restricted') throw new AppError('Hồ sơ bảo mật cao không được chia sẻ.');
            if ($record['owner_status'] !== 'active') {
                throw new AppError('Chủ sở hữu đang bị khóa. Chưa thể tạo quyền chia sẻ cho hồ sơ này.');
            }
            $recipient = q("SELECT id FROM users WHERE email=? COLLATE NOCASE AND status='active'", [emailInput('recipient_email')])->fetch();
            if (!$recipient || (int)$recipient['id'] === (int)$record['user_id']) {
                throw new AppError('Không thể chia sẻ. Kiểm tra email; người nhận phải là tài khoản khác đang hoạt động.');
            }
            $duration = grantDuration(true);
            saveReadGrant($id,(int)$recipient['id'],$duration);
            notifyUser((int)$recipient['id'],'Bạn được cấp quyền đọc hồ sơ #'.$id.'. Kiểm tra mục Được chia sẻ với tôi.');
            audit('SHARE_GRANTED', ['record_id' => $id, 'recipient_id' => (int)$recipient['id'], 'permission' => 'read']);
            $next = ['record', ['id' => $id]];
            $flash = 'Đã chia sẻ quyền xem hồ sơ.';
            break;

        case 'share_remove':
            $id = postId();
            requireRecord($id, 'share');
            $recipientId = postId('recipient_id');
            $deleted = q('DELETE FROM personal_shares WHERE record_id=? AND recipient_id=?', [$id, $recipientId]);
            if ($deleted->rowCount()>0) notifyUser($recipientId,'Quyền chia sẻ hồ sơ #'.$id.' đã được thu hồi.');
            audit('SHARE_REVOKED', ['record_id' => $id, 'recipient_id' => $recipientId]);
            $next = ['record', ['id' => $id]];
            $flash = 'Đã thu hồi quyền chia sẻ. Quyền sở hữu hoặc phân công độc lập, nếu có, vẫn được áp dụng.';
            break;

        case 'assign':
            requireAdmin('assign');
            $id = postId();
            $record = requireRecord($id, 'assign');
            $staffId = postId('staff_id', true);
            if ($staffId !== null && $record['classification'] === 'restricted') throw new AppError('Không phân công hồ sơ bảo mật cao.');
            if ($staffId !== null && !q("SELECT 1 FROM users WHERE id=? AND role='staff' AND status='active'", [$staffId])->fetchColumn()) {
                throw new AppError('Chỉ được phân công cho tài khoản Nhân viên đang hoạt động.');
            }
            q('UPDATE records SET assigned_to=?,updated_at=CURRENT_TIMESTAMP WHERE id=?', [$staffId, $id]);
            if ($staffId !== null && $staffId !== (int)$record['assigned_to']) notifyUser($staffId,'Bạn được giao hồ sơ #'.$id.'.');
            if ($record['assigned_to'] !== null && $staffId !== (int)$record['assigned_to']) notifyUser((int)$record['assigned_to'],'Phân công hồ sơ #'.$id.' đã thay đổi.');
            audit($staffId === null ? 'ASSIGNMENT_REVOKED' : 'ASSIGNMENT_CHANGED', [
                'record_id' => $id, 'previous_staff_id' => $record['assigned_to'], 'staff_id' => $staffId,
            ]);
            $next = ['assignments'];
            $flash = $staffId === null ? 'Đã thu hồi phân công hồ sơ.' : 'Đã phân công hồ sơ cho Nhân viên.';
            break;

        case 'user_update':
            requireAdmin('user_update');
            $id = postId();
            $role = input('role', 10);
            $status = input('status', 10);
            if (!in_array($role, ['admin', 'staff', 'user'], true) || !in_array($status, ['active', 'locked'], true)) {
                throw new AppError('Vai trò hoặc trạng thái tài khoản không hợp lệ.');
            }
            $target = q('SELECT id,role,status FROM users WHERE id=?', [$id])->fetch();
            if (!$target) {
                throw new AppError('Không tìm thấy tài khoản.', 404);
            }
            $changed = $target['role'] !== $role || $target['status'] !== $status;
            if ($changed && $id === (int)$me['id']) {
                throw new AppError('Không thể tự đổi vai trò hoặc khóa tài khoản quản trị đang sử dụng.', 409, 'DENIED', ['operation' => 'self_admin_change']);
            }
            if ($changed && $target['role'] === 'admin' && $target['status'] === 'active'
                && ($role !== 'admin' || $status !== 'active')
                && (int)q("SELECT COUNT(*) FROM users WHERE role='admin' AND status='active'")->fetchColumn() <= 1) {
                throw new AppError('Hệ thống phải còn ít nhất một Admin đang hoạt động.', 409, 'DENIED', ['operation' => 'last_admin_change']);
            }
            if ($changed) {
                q('UPDATE users SET role=?,status=?,auth_version=auth_version+1 WHERE id=?', [$role, $status, $id]);
                if ($target['role'] === 'staff' && $role !== 'staff') {
                    q('UPDATE records SET assigned_to=NULL,updated_at=CURRENT_TIMESTAMP WHERE assigned_to=?', [$id]);
                }
                audit('USER_ACCESS_CHANGED', ['target_id' => $id, 'old_role' => $target['role'], 'role' => $role, 'old_status' => $target['status'], 'status' => $status]);
            }
            $next = ['users'];
            $flash = $changed ? 'Đã cập nhật quyền. Các phiên cũ bị thu hồi ở yêu cầu kế tiếp.' : 'Tài khoản đã có đúng vai trò và trạng thái đã chọn.';
            break;

        case 'profile':
            q('UPDATE users SET fullname=? WHERE id=?', [input('fullname', 100), $me['id']]);
            audit('PROFILE_UPDATED');
            $next = ['profile'];
            $flash = 'Đã cập nhật họ tên.';
            break;

        case 'password':
            $hash = (string)q('SELECT password FROM users WHERE id=?', [$me['id']])->fetchColumn();
            if (!password_verify(input('old', 72, true, false), $hash)) {
                throw new AppError('Mật khẩu hiện tại không đúng.');
            }
            $newHash = password_hash(newPassword(), PASSWORD_DEFAULT);
            q('UPDATE users SET password=?,auth_version=auth_version+1 WHERE id=?', [$newHash, $me['id']]);
            audit('PASSWORD_CHANGED');
            $pdo->commit();
            $_SESSION['auth_version'] = (int)$me['auth_version'] + 1;
            session_regenerate_id(true);
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            $_SESSION['flash'] = 'Đã đổi mật khẩu và thu hồi các phiên đăng nhập khác.';
            return ['profile'];

        case 'report':
            $severity = input('severity', 10);
            if (!in_array($severity, ['low', 'medium', 'high', 'critical'], true)) {
                throw new AppError('Mức độ báo cáo không hợp lệ.');
            }
            q('INSERT INTO reports(user_id,title,description,severity) VALUES(?,?,?,?)', [
                $me['id'], input('title', 200), input('description', 10000), $severity,
            ]);
            audit('REPORT_CREATED', ['report_id' => (int)$pdo->lastInsertId()]);
            $next = ['reports'];
            $flash = 'Đã gửi báo cáo cho quản trị viên.';
            break;

        case 'resolve':
            requireAdmin('resolve_report');
            $id = postId();
            if (!q('SELECT 1 FROM reports WHERE id=?', [$id])->fetchColumn()) {
                throw new AppError('Không tìm thấy báo cáo.', 404);
            }
            q("UPDATE reports SET status='resolved' WHERE id=?", [$id]);
            audit('REPORT_RESOLVED', ['report_id' => $id]);
            $next = ['reports'];
            $flash = 'Đã đánh dấu báo cáo được xử lý.';
            break;
    }
    $pdo->commit();
    if ($flash !== '') {
        $_SESSION['flash'] = $flash;
    }
    return $next;
}
