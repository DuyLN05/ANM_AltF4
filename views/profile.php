<?php if (!defined('SA_WEB_ENTRY')) { http_response_code(403); exit; } ?>
<div class="dash-grid">
    <section><div class="section-head"><h2>Thông tin của tôi</h2><?=uiIcon('profile')?></div>
        <div class="v5-profile-card"><?=uiAvatar($me,'v5-avatar-xl')?><div><h2><?=e($me['fullname'])?></h2><p class="muted"><?=e(roleLabel($me['role']))?></p></div></div>
        <dl class="record-meta"><div><dt>Email</dt><dd><?=e($me['email'])?></dd></div><div><dt>Vai trò</dt><dd><?=e(roleLabel($me['role']))?></dd></div></dl>
        <?=form('profile')?><?php uiField('fullname','Họ và tên','text',$me['fullname'],100); uiButton('Lưu thông tin'); ?>
        <p class="table-note">Vai trò do quản trị viên cấp. Bạn không thể tự nâng quyền bằng cách sửa hồ sơ.</p>
    </section>
    <section><div class="section-head"><h2>Đổi mật khẩu</h2><?=uiIcon('permissions')?></div>
        <?=form('password')?><?php uiField('old','Mật khẩu hiện tại','password','',72); uiField('password','Mật khẩu mới','password','',72); ?>
        <p class="hint">Mật khẩu mới từ 12–72 byte. Các phiên đăng nhập khác sẽ bị thu hồi sau khi đổi.</p><?php uiButton('Đổi mật khẩu'); ?>
    </section>
</div>
