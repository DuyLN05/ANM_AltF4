<?php
if (!defined('SA_WEB_ENTRY')) { http_response_code(403); exit; }

$all = $p === 'audit' && $admin;
$filter = isset($_GET['filter']) && is_string($_GET['filter']) && $_GET['filter'] === 'denied' ? 'denied' : 'all';
$where = $all ? '1=1' : 'a.user_id=?';
$params = $all ? [] : [$me['id']];
if ($filter === 'denied') $where .= " AND a.action LIKE 'DENIED%'";
$events = q('SELECT a.*,u.fullname AS actor_name FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id WHERE '.$where.' ORDER BY a.id DESC LIMIT 200',$params)->fetchAll();
$actionLabels = [
    'LOGIN'=>'Đăng nhập', 'LOGIN_FAIL'=>'Đăng nhập thất bại', 'LOGOUT'=>'Đăng xuất',
    'REGISTER'=>'Đăng ký', 'RECORD_ADD'=>'Tạo hồ sơ', 'RECORD_READ'=>'Đọc hồ sơ',
    'RECORD_EDIT'=>'Sửa hồ sơ', 'RECORD_DELETE'=>'Xóa hồ sơ', 'SHARE_ADD'=>'Cấp quyền đọc',
    'SHARE_REMOVE'=>'Thu hồi quyền đọc', 'ASSIGN'=>'Phân công hồ sơ', 'USER_UPDATE'=>'Cập nhật quyền tài khoản',
    'PASSWORD_CHANGE'=>'Đổi mật khẩu', 'PROFILE_UPDATE'=>'Cập nhật hồ sơ cá nhân',
    'REPORT_ADD'=>'Tạo báo cáo', 'REPORT_RESOLVE'=>'Xử lý báo cáo',
    'LOGIN_FAILED'=>'Đăng nhập thất bại', 'RECORD_CREATED'=>'Tạo hồ sơ',
    'RECORD_UPDATED'=>'Sửa hồ sơ', 'RECORD_DELETED'=>'Xóa hồ sơ',
    'SHARE_GRANTED'=>'Cấp quyền đọc', 'SHARE_REVOKED'=>'Thu hồi quyền đọc',
    'ASSIGNMENT_CHANGED'=>'Phân công hồ sơ', 'ASSIGNMENT_REVOKED'=>'Thu hồi phân công',
    'USER_ACCESS_CHANGED'=>'Cập nhật quyền tài khoản', 'PROFILE_UPDATED'=>'Cập nhật họ tên',
    'PASSWORD_CHANGED'=>'Đổi mật khẩu', 'REPORT_CREATED'=>'Tạo báo cáo',
    'REPORT_RESOLVED'=>'Xử lý báo cáo', 'SESSION_REVOKED'=>'Thu hồi phiên đăng nhập',
    'DEMO_SEEDED_CLI'=>'Tạo dữ liệu mẫu', 'PASSWORD_RESET_CLI'=>'Đặt lại mật khẩu từ máy cục bộ',
];
?>
<section><div class="section-head"><div><h2><?=$all ? 'Nhật ký toàn hệ thống' : 'Nhật ký tài khoản của tôi'?></h2><p class="muted">Tối đa 200 sự kiện gần nhất · Thời gian UTC</p></div><?=uiIcon('audit')?></div>
    <div class="filter-links"><a class="button-link <?=$filter === 'all' ? 'selected' : ''?>" href="<?=e(route($p))?>">Tất cả hoạt động</a><a class="button-link <?=$filter === 'denied' ? 'selected' : ''?>" href="<?=e(route($p,['filter'=>'denied']))?>">Chỉ truy cập bị từ chối</a></div>
    <?php if (!$events): ?><?php uiEmpty('Chưa có sự kiện phù hợp.'); ?><?php else: ?>
    <div class="scroll"><table><thead><tr><th>Thời gian (UTC)</th><?php if ($all): ?><th>Tài khoản</th><?php endif; ?><th>Hành động</th><th>Chi tiết</th><?php if ($all): ?><th>IP</th><?php endif; ?></tr></thead><tbody>
        <?php foreach ($events as $event): ?><tr>
            <td><?=e($event['created_at'])?></td>
            <?php if ($all): ?><td><?=e($event['actor_name'] ?? 'Chưa xác thực')?><small class="table-sub"><?=$event['user_id'] ? '#'.e($event['user_id']) : 'Không gắn tài khoản'?></small></td><?php endif; ?>
            <td><?=str_starts_with($event['action'],'DENIED') ? '<span class="pill bad">Bị từ chối</span>' : '<span class="pill neutral">'.e($actionLabels[$event['action']] ?? $event['action']).'</span>'?><small class="table-sub"><?=e($event['action'])?></small></td>
            <td class="audit-details"><?=e($event['details'] ?? '')?></td>
            <?php if ($all): ?><td><?=e($event['ip_address'] ?? '')?></td><?php endif; ?>
        </tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</section>
