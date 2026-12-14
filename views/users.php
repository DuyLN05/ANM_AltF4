<?php
if (!defined('SA_WEB_ENTRY')) { http_response_code(403); exit; }
 $users = q('SELECT id,fullname,email,role,status,created_at FROM users ORDER BY id DESC LIMIT 200')->fetchAll(); ?>
<section><div class="section-head"><div><h2>Tài khoản và vai trò</h2><p class="muted">Đổi vai trò hoặc trạng thái sẽ thu hồi phiên đăng nhập cũ của tài khoản đó.</p></div><?=uiIcon('users')?></div>
    <div class="info-message">Bạn không thể tự khóa hoặc đổi vai trò của chính mình trong phiên này. Hệ thống bảo vệ tài khoản Admin đang hoạt động cuối cùng.</div>
    <div class="scroll"><table><thead><tr><th>Tài khoản</th><th>Vai trò hiện tại</th><th>Trạng thái</th><th>Cập nhật quyền</th></tr></thead><tbody>
        <?php foreach ($users as $person): ?><tr>
            <td><strong><?=e($person['fullname'])?></strong><small class="table-sub"><?=e($person['email'])?></small><small class="table-sub">#<?=e($person['id'])?></small></td>
            <td><?=uiPill($person['role'])?></td><td><?=uiPill($person['status'])?></td>
            <td><?php if ((int)$person['id'] === (int)$me['id']): ?><span class="muted">Tài khoản đang đăng nhập</span><?php else: ?>
                <?=form('user_update')?><?php uiHidden('id',$person['id']); ?>
                <label class="field compact-field"><span class="sr-only">Vai trò của <?=e($person['email'])?></span><select name="role"><?php foreach (['user','staff','admin'] as $role): ?><option value="<?=e($role)?>" <?=$person['role']===$role ? 'selected' : ''?>><?=e(roleLabel($role))?></option><?php endforeach; ?></select></label>
                <label class="field compact-field"><span class="sr-only">Trạng thái của <?=e($person['email'])?></span><select name="status"><option value="active" <?=$person['status']==='active' ? 'selected' : ''?>>Đang hoạt động</option><option value="locked" <?=$person['status']==='locked' ? 'selected' : ''?>>Khóa tài khoản</option></select></label>
                <?php uiButton('Lưu quyền / trạng thái'); ?>
            <?php endif; ?></td>
        </tr><?php endforeach; ?>
    </tbody></table></div><p class="table-note">Tối đa 200 tài khoản gần nhất. Mật khẩu không được hiển thị trong trang quản trị.</p>
</section>
