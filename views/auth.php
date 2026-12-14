<?php
if (!defined('SA_WEB_ENTRY')) { http_response_code(403); exit; }
 $register = $p === 'register'; ?>
<div class="auth<?=$register ? '' : ' login-centered'?>">
    <section class="auth-panel"><div class="auth-inner">
        <a class="brand" href="<?=e(route('login'))?>"><span class="brand-icon"><?=uiIcon('shield')?></span><span>Secure<span class="accent">Access</span><small>SECURITY PLATFORM</small></span></a>
        <div class="eyebrow"><span class="dot"></span> KIỂM SOÁT TRUY CẬP DỮ LIỆU</div>
        <h1><?=$register ? 'Tạo tài khoản mới' : 'Chào mừng trở lại'?></h1>
        <p class="muted"><?=$register ? 'Tài khoản đăng ký mới có vai trò Người dùng.' : 'Đăng nhập để mở hồ sơ và chức năng thuộc quyền của bạn.'?></p>
        <?php if ($message !== ''): ?><div class="error" role="alert"><?=e($message)?></div><?php endif; ?>
        <?php if ($flash !== ''): ?><div class="success-message" role="status"><?=e($flash)?></div><?php endif; ?>
        <?=form($register ? 'register' : 'login')?>
        <?php if ($register) uiField('fullname','Họ và tên','text','',100); ?>
        <?php uiField('email','Email','email','',150); uiField('password','Mật khẩu','password','',72); ?>
        <?php if ($register): ?><p class="hint">Mật khẩu từ 12–72 byte; dùng mật khẩu riêng cho tài khoản.</p><?php endif; ?>
        <?php uiButton($register ? 'Đăng ký tài khoản' : 'Đăng nhập'); ?>
        <?php if (!$register): ?>
        <details class="sa-recovery"><summary>Quên mật khẩu?</summary>
            <p>Liên hệ quản trị viên để xác minh tài khoản và nhận mã khôi phục. Mã có hiệu lực trong 15 phút.</p>
            <?=form('recover_password')?>
            <?php uiField('email','Email đã đăng ký','email','',150); ?>
            <label class="field"><span>Mã khôi phục</span><input name="recovery_code" required maxlength="32" autocomplete="one-time-code" spellcheck="false"></label>
            <label class="field"><span>Mật khẩu mới (12–72 byte)</span><input type="password" name="password" required maxlength="72" autocomplete="new-password"></label>
            <label class="field"><span>Nhập lại mật khẩu mới</span><input type="password" name="confirm_password" required maxlength="72" autocomplete="new-password"></label>
            <?php uiButton('Đặt lại mật khẩu'); ?>
        </details>
        <?php endif; ?>
        <p class="auth-switch"><?=$register ? 'Đã có tài khoản?' : 'Chưa có tài khoản?'?> <a href="<?=e(route($register ? 'login' : 'register'))?>"><?=$register ? 'Đăng nhập' : 'Đăng ký'?></a></p>
        <div class="auth-footer"><?=uiIcon('permissions')?> Secure workspace · Kiểm soát truy cập</div>
    </div></section>
    <aside class="hero"><div class="hero-inner">
        <div class="hero-tag">QUẢN TRỊ VIÊN / NHÂN VIÊN / NGƯỜI DÙNG</div>
        <div class="shield-art"><img src="assets/images/v5-hero.svg" width="420" height="320" alt="Khiên bảo vệ quyền truy cập dữ liệu"><span class="float-tag tag-a">RBAC · Theo vai trò</span><span class="float-tag tag-b">IDOR · Theo chủ sở hữu</span></div>
        <h2>Đúng người. Đúng quyền.<br><span>Đúng dữ liệu.</span></h2>
        <p>Quản lý hồ sơ, cấp quyền và giám sát truy cập trong một không gian bảo mật.</p>
        <div class="hero-features"><span><?=uiIcon('shield')?> Xác thực</span><span><?=uiIcon('permissions')?> Phân quyền</span><span><?=uiIcon('audit')?> Nhật ký</span></div>
    </div></aside>
</div>
