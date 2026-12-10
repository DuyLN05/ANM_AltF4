<?php
if (!defined('SA_WEB_ENTRY')) { http_response_code(403); exit; }
$email = emailInput();
$code = strtolower(input('recovery_code',64));
$password = newPassword();
if ($password !== input('confirm_password',72,true,false) || str_contains($password,"\0")) {
    throw new AppError('Vui lòng kiểm tra lại hai ô mật khẩu.');
}
$invalid = 'Mã khôi phục không hợp lệ hoặc đã hết hạn.';
if (!preg_match('/^[0-9a-f]{32}$/D',$code) || !q("SELECT 1 FROM sqlite_master WHERE type='table' AND name='account_recovery'")->fetchColumn()) {
    throw new AppError($invalid);
}
$digest = hash('sha256',$code);
$id = q("SELECT u.id FROM users u JOIN account_recovery r ON r.user_id=u.id WHERE u.email=? COLLATE NOCASE AND u.status='active' AND r.digest=? AND r.expires>? AND u.auth_version=r.version",[$email,$digest,time()])->fetchColumn();
if (!$id) throw new AppError($invalid);
$hash = password_hash($password,PASSWORD_DEFAULT);
$pdo->beginTransaction();
$stmt = q("UPDATE users SET password=?,auth_version=auth_version+1 WHERE id=? AND status='active' AND EXISTS (SELECT 1 FROM account_recovery WHERE user_id=users.id AND digest=? AND expires>? AND version=users.auth_version)",[$hash,$id,$digest,time()]);
if (!$stmt->rowCount()) throw new AppError($invalid);
q('DELETE FROM account_recovery WHERE user_id=?',[$id]);
audit('PASSWORD_RECOVERED',[],(int)$id);
$pdo->commit();
$_SESSION['flash'] = 'Đã đặt lại mật khẩu. Bạn có thể đăng nhập bằng mật khẩu mới.';
go('login');
