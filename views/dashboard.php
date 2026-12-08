<?php
if (!defined('SA_WEB_ENTRY')) { http_response_code(403); exit; }
$visible = visibleRecords('all');
$own = visibleRecords('own');
$shared = visibleRecords('shared');
$assigned = ($admin || $staff) ? visibleRecords('assigned') : [];
$unread = (int)q('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL', [$me['id']])->fetchColumn();
$sentPending = (int)q("SELECT COUNT(*) FROM access_requests WHERE requester_id=? AND status='pending'", [$me['id']])->fetchColumn();
$incoming = (int)q("SELECT COUNT(*) FROM access_requests a JOIN records r ON r.id=a.requested_record_id WHERE a.status='pending' AND a.requester_id<>?".($admin?'':' AND r.user_id=?'),$admin?[$me['id']]:[$me['id'],$me['id']])->fetchColumn();
$reportCount = (int)q('SELECT COUNT(*) FROM reports'.($admin ? '' : ' WHERE user_id=?'), $admin ? [] : [$me['id']])->fetchColumn();
// Same data scope as the activity/audit pages. Only two clearly defined event groups are charted.
$events = q("SELECT SUM(CASE WHEN action='RECORD_READ' THEN 1 ELSE 0 END) AS reads, SUM(CASE WHEN action LIKE 'DENIED%' THEN 1 ELSE 0 END) AS denied FROM audit_logs".($admin?'':' WHERE user_id=?'),$admin?[]:[$me['id']])->fetch();
$reads = (int)($events['reads'] ?? 0); $denied = (int)($events['denied'] ?? 0); $total = $reads+$denied;
$percent = $total ? round(100*$reads/$total) : 0;
$roleDescription = ['admin'=>'Quản lý tài khoản, phân công hồ sơ và giám sát hệ thống.', 'staff'=>'Xử lý hồ sơ được giao, quản lý dữ liệu của mình.', 'user'=>'Quản lý dữ liệu cá nhân và yêu cầu quyền xem khi cần.'];
if ($admin) {
    $accounts = (int)q('SELECT COUNT(*) FROM users')->fetchColumn();
    $metrics = [['Hồ sơ truy cập được',count($visible),'Tối đa 200 hồ sơ','records','data'],['Tài khoản hệ thống',$accounts,'Tất cả tài khoản','users','access'],['Chờ phê duyệt',$incoming,'Yêu cầu cần xử lý','requests','report'],['Sự cố đã ghi nhận',$reportCount,'Báo cáo toàn hệ thống','reports','test']];
    $shortcuts = [['Phân công hồ sơ','assignments'],['Quản lý tài khoản','users'],['Duyệt yêu cầu','requests'],['Nhật ký hệ thống','audit']];
} elseif ($staff) {
    $metrics = [['Hồ sơ được giao',count($assigned),'Tối đa 200 hồ sơ','assigned','data'],['Hồ sơ của tôi',count($own),'Tối đa 200 hồ sơ','records','access'],['Chờ phê duyệt',$sentPending,'Yêu cầu do bạn gửi','requests','report'],['Thông báo mới',$unread,'Chưa đọc','notifications','test']];
    $shortcuts = [['Hồ sơ được giao','assigned'],['Hồ sơ dữ liệu','records'],['Yêu cầu cấp quyền','requests'],['Thông báo','notifications']];
} else {
    $metrics = [['Hồ sơ của tôi',count($own),'Tối đa 200 hồ sơ','records','data'],['Được chia sẻ',count($shared),'Tối đa 200 hồ sơ','sharing','access'],['Chờ phê duyệt',$sentPending,'Yêu cầu do bạn gửi','requests','report'],['Thông báo mới',$unread,'Chưa đọc','notifications','test']];
    $shortcuts = [['Tạo hoặc mở hồ sơ','records'],['Dữ liệu được chia sẻ','sharing'],['Yêu cầu cấp quyền','requests'],['Hoạt động của tôi','activity']];
}
$levels = ['private'=>0,'internal'=>0,'public'=>0,'restricted'=>0];
foreach ($visible as $r) if (isset($levels[$r['classification']])) ++$levels[$r['classification']];
?>
<section class="v5-hero-card">
    <div class="v5-hero-copy"><span class="v5-kicker"><span class="dot"></span><?=e(roleLabel($me['role']))?> · Không gian bảo mật</span><h2>Chào bạn, <?=e($me['fullname'])?></h2><p><?=e($roleDescription[$me['role']] ?? '')?></p><a class="v5-cta" href="<?=e(route($admin?'users':($staff?'assigned':'records')))?>"><?=$admin?'Quản lý hệ thống':($staff?'Mở hồ sơ được giao':'Mở hồ sơ của tôi')?> →</a></div>
    <img class="v5-hero-art" src="assets/images/v5-hero.svg" alt="" width="620" height="320">
</section>
<div class="v5-metrics">
    <?php foreach ($metrics as $m): ?><section class="v5-metric"><div class="v5-metric-label"><?=uiIcon($m[3])?> <span><?=e($m[0])?></span></div><strong class="v5-number"><?=e($m[1])?></strong><small><?=e($m[2])?></small><a href="<?=e(route($m[3]))?>">Xem chi tiết →</a><img src="assets/images/dashboard-<?=e($m[4])?>.svg" alt="" width="160" height="120"></section><?php endforeach; ?>
</div>
<div class="v5-insights">
    <section><div class="section-head"><div><h2>Nhật ký truy cập</h2><p class="muted"><?=$admin?'Toàn hệ thống':'Tài khoản của bạn'?> · Tất cả thời gian</p></div><?=uiIcon('activity')?></div>
    <div class="v5-chart-row"><svg class="v5-donut" viewBox="0 0 140 140" role="img" aria-label="<?=e($reads)?> lượt đọc hồ sơ, <?=e($denied)?> yêu cầu bị từ chối"><circle cx="70" cy="70" r="54" fill="none" stroke="#263d59" stroke-width="13"/><?php if($total): ?><circle cx="70" cy="70" r="54" fill="none" stroke="#fb7185" stroke-width="13"/><circle cx="70" cy="70" r="54" fill="none" stroke="#42e5ae" stroke-width="13" pathLength="100" stroke-dasharray="<?=e($reads/$total*100)?> 100" transform="rotate(-90 70 70)"/><?php endif; ?><text x="70" y="68" text-anchor="middle" class="v5-donut-num"><?=e($total)?></text><text x="70" y="86" text-anchor="middle" class="v5-donut-text">Sự kiện</text></svg><div class="v5-legend"><div><i class="v5-green"></i><span>Đọc hồ sơ thành công</span><strong><?=e($reads)?></strong></div><div><i class="v5-red"></i><span>Yêu cầu bị từ chối</span><strong><?=e($denied)?></strong></div><small><?=$total ? e($percent).'% sự kiện thuộc nhóm đọc hồ sơ' : 'Chưa có sự kiện trong hai nhóm.'?></small></div></div><p class="table-note">Chỉ thống kê RECORD_READ và DENIED*. Không phải điểm an toàn hay tỷ lệ toàn bộ yêu cầu HTTP.</p><a href="<?=e(route($admin?'audit':'activity'))?>">Xem nhật ký →</a></section>
    <section><div class="section-head"><div><h2>Phân loại hồ sơ</h2><p class="muted">Trong <?=count($visible)?> hồ sơ đang hiển thị (tối đa 200)</p></div><?=uiIcon('records')?></div><div class="v5-levels"><?php foreach($levels as $key=>$n): ?><div><span><?=e(classificationLabels()[$key])?></span><strong><?=e($n)?></strong><progress class="v5-level-<?=e($key)?>" max="<?=max(1,count($visible))?>" value="<?=e($n)?>" aria-label="<?=e(classificationLabels()[$key])?>"></progress></div><?php endforeach; ?></div><a href="<?=e(route('records'))?>">Mở quản lý dữ liệu →</a></section>
</div>
<div class="v5-insights"><section><div class="section-head"><h2>Thao tác nhanh</h2><?=uiIcon('dashboard')?></div><div class="v5-shortcuts"><?php foreach($shortcuts as $item): ?><a href="<?=e(route($item[1]))?>"><?=uiIcon($item[1])?><span><?=e($item[0])?></span><b>→</b></a><?php endforeach; ?></div></section><section><div class="section-head"><h2>Quyền và công việc</h2><?=uiIcon('permissions')?></div><div class="role-summary"><?=uiAvatar($me,'v5-avatar-lg')?><div><h3><?=e(roleLabel($me['role']))?></h3><p class="muted"><?=e($roleDescription[$me['role']] ?? '')?></p></div></div><div class="v5-inline-links"><a class="button-link" href="<?=e(route('permissions'))?>">Ma trận quyền →</a><a class="button-link" href="<?=e(route('testing'))?>">Kiểm chứng phân quyền →</a></div></section></div>
<section><div class="section-head"><div><h2>Hồ sơ gần đây</h2><p class="muted">Dữ liệu trong phạm vi quyền của bạn</p></div><a href="<?=e(route('records'))?>">Xem danh sách →</a></div><?php uiRecordTable(array_slice($visible,0,5)); ?></section>
