<?php
/** HTML-only presentation helpers. Authorization is enforced by the router and policy. */
declare(strict_types=1);
if (!defined('SA_WEB_ENTRY')) { http_response_code(403); exit; }

function uiIcon(string $name): string
{
    $paths = [
        'shield'=>'M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z M9 12l2 2 4-4',
        'dashboard'=>'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
        'records'=>'M4 7c0-5 16-5 16 0v10c0 5-16 5-16 0z M4 7c0 5 16 5 16 0 M4 12c0 5 16 5 16 0',
        'profile'=>'M16 8a4 4 0 1 1-8 0 4 4 0 0 1 8 0z M4 21v-2a8 8 0 0 1 16 0v2',
        'testing'=>'M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z M12 7v5 M12 16h.01',
        'reports'=>'M5 3h10l4 4v14H5z M14 3v5h5 M8 12h8 M8 16h8',
        'activity'=>'M3 12a9 9 0 1 0 3-6 M3 4v8h8 M12 7v5l4 2',
        'users'=>'M15 8a4 4 0 1 1-8 0 4 4 0 0 1 8 0z M3 21v-2a8 8 0 0 1 16 0v2 M19 4a4 4 0 0 1 0 8 M21 15l2 3v3',
        'permissions'=>'M4 10h16v11H4z M8 10V6a4 4 0 0 1 8 0v4 M12 14v3',
        'audit'=>'M6 3h12v18H6z M9 7h6 M9 11h6 M9 15h6',
        'sharing'=>'M18 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6z M6 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z M18 22a3 3 0 1 0 0-6 3 3 0 0 0 0 6z M8.5 10.5l7-4 M8.5 13.5l7 4',
        'assigned'=>'M5 4h14v17H5z M9 4V2h6v2 M8 12l3 3 5-6',
        'requests'=>'M5 3h14v18H5z M8 8h8 M8 12h8 M8 16h4',
        'notifications'=>'M5 17h14l-2-3V8a5 5 0 0 0-10 0v6z M10 20h4',
        'logout'=>'M10 3H4v18h6 M9 12h12 M17 8l4 4-4 4',
    ];
    $path = $paths[$name] ?? $paths[$name === 'assignments' ? 'assigned' : 'shield'];
    return '<svg class="icon" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'.$path.'"/></svg>';
}

/** Display-only avatar: no image upload or additional personal data storage. */
function uiAvatar(array $user, string $extra = ''): string
{
    $words = preg_split('/\s+/u', trim((string)$user['fullname']), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $initials = '';
    foreach (array_slice($words, -2) as $word) {
        if (preg_match('/^\X/u', $word, $m)) $initials .= $m[0];
    }
    return '<span class="v5-avatar '.e($extra).'" aria-hidden="true">'.e($initials ?: 'SA').'</span>';
}

function uiPill(string $value): string
{
    $classes = ['PASS'=>'good','FAIL'=>'bad','ERROR'=>'bad','active'=>'good','locked'=>'bad','admin'=>'blue','staff'=>'warn','user'=>'neutral','low'=>'neutral','medium'=>'warn','high'=>'bad','critical'=>'bad','open'=>'warn','resolved'=>'good'];
    $labels = ['active'=>'Đang hoạt động','locked'=>'Đã khóa','admin'=>'Admin','staff'=>'Nhân viên','user'=>'Người dùng','low'=>'Thấp','medium'=>'Trung bình','high'=>'Cao','critical'=>'Nghiêm trọng','open'=>'Chưa xử lý','resolved'=>'Đã xử lý'];
    return '<span class="pill '.($classes[$value] ?? 'neutral').'">'.e($labels[$value] ?? $value).'</span>';
}

function uiField(string $name, string $label, string $type = 'text', string $value = '', int $max = 200): void
{
    $autocomplete = $type === 'email' ? 'email' : ($name === 'old' ? 'current-password' : ($type === 'password' ? 'new-password' : 'off'));
    if ($type === 'password' && ($GLOBALS['p'] ?? '') === 'login') $autocomplete = 'current-password';
    echo '<label class="field"><span>'.e($label).'</span>';
    if ($type === 'textarea') {
        echo '<textarea name="'.e($name).'" required maxlength="'.$max.'" rows="5">'.e($value).'</textarea>';
    } else {
        echo '<input name="'.e($name).'" type="'.e($type).'" value="'.e($type === 'password' ? '' : $value).'" required maxlength="'.$max.'" autocomplete="'.e($autocomplete).'">';
    }
    echo '</label>';
}

function uiHidden(string $name, $value): void
{
    echo '<input type="hidden" name="'.e($name).'" value="'.e($value).'">';
}

function uiButton(string $label, string $class = 'primary'): void
{
    echo '<button type="submit" class="'.e($class).'">'.e($label).'</button></form>';
}

function uiEmpty(string $message): void
{
    echo '<div class="empty">'.e($message).'</div>';
}

function uiNav(): array
{
    global $admin, $staff;
    $nav = ['dashboard'=>'Tổng quan', 'records'=>'Hồ sơ dữ liệu'];
    if ($staff || $admin) $nav['assigned'] = 'Hồ sơ được giao';
    $nav += ['sharing'=>'Được chia sẻ với tôi', 'requests'=>'Yêu cầu cấp quyền', 'notifications'=>'Thông báo', 'permissions'=>'Ma trận quyền', 'testing'=>'Kiểm chứng phân quyền', 'reports'=>'Báo cáo sự cố', 'activity'=>'Hoạt động của tôi', 'profile'=>'Tài khoản của tôi'];
    if ($admin) $nav += ['assignments'=>'Phân công hồ sơ', 'users'=>'Quản lý tài khoản', 'audit'=>'Nhật ký toàn hệ thống'];
    return $nav;
}

function uiRecordTable(array $rows): void
{
    global $me;
    if (!$rows) { uiEmpty('Chưa có hồ sơ trong phạm vi quyền truy cập này.'); return; }
    echo '<div class="scroll"><table><thead><tr><th>Hồ sơ</th><th>Chủ sở hữu</th><th>Phân loại</th><th>Quyền hiện tại</th><th>Thao tác</th></tr></thead><tbody>';
    foreach ($rows as $row) {
        $owner = (int)$row['user_id'] === (int)$me['id'];
        echo '<tr><td><strong>'.e($row['title']).'</strong><small class="table-sub">#'.e($row['id']).' · '.e($row['updated_at'] ?? $row['created_at']).' UTC</small></td>';
        echo '<td>'.e($row['owner_name'] ?? ('Tài khoản #'.$row['user_id'])).($owner ? '<small class="table-sub">Hồ sơ của bạn</small>' : '').'</td>';
        echo '<td>'.'<span class="v5-class v5-class-'.e($row['classification']).'">'.e(classificationLabels()[$row['classification']] ?? 'Riêng tư').'</span></td>';
        echo '<td><div class="pills"><span class="pill good">Xem</span>';
        if (canRecord($row, 'edit')) echo '<span class="pill blue">Sửa</span>';
        if (canRecord($row, 'delete')) echo '<span class="pill warn">Xóa</span>';
        echo '</div></td><td><a class="button-link" href="'.e(route('record', ['id'=>$row['id']])).'">Mở hồ sơ →</a></td></tr>';
    }
    echo '</tbody></table></div><p class="table-note">Hiển thị tối đa 200 hồ sơ gần nhất trong phạm vi quyền của tài khoản.</p>';
}

function render_view(string $p): void
{
    global $me, $admin, $staff, $record, $message, $flash;
    $map = [
        'dashboard'=>'dashboard.php', 'records'=>'records.php', 'record'=>'record.php',
        'assigned'=>'records.php', 'sharing'=>'records.php', 'permissions'=>'permissions.php',
        'testing'=>'testing.php', 'reports'=>'reports.php', 'users'=>'users.php',
        'assignments'=>'assignments.php', 'activity'=>'activity.php', 'audit'=>'activity.php',
        'profile'=>'profile.php', 'requests'=>'requests.php', 'notifications'=>'notifications.php',
    ];
    if (!isset($map[$p])) { echo '<section><h2>Trang không tồn tại</h2><a href="'.e(route('dashboard')).'">Về tổng quan</a></section>'; return; }
    require __DIR__.'/../views/'.$map[$p];
}

function render_layout(string $p, string $message = '', string $flash = ''): void
{
    global $me, $admin, $staff;
    $nav = uiNav();
    $role = $me ? (string)$me['role'] : 'guest';
    $unread = $me ? (int)q('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL', [$me['id']])->fetchColumn() : 0;
    $space = ['admin'=>'QUẢN TRỊ HỆ THỐNG', 'staff'=>'KHÔNG GIAN NHÂN VIÊN', 'user'=>'KHÔNG GIAN CÁ NHÂN'][$role] ?? '';

    $title = $nav[$p] ?? ($p === 'record' ? 'Chi tiết hồ sơ' : ($p === 'register' ? 'Đăng ký' : 'Đăng nhập'));
    $descriptions = [
        'dashboard'=>'Kiểm soát dữ liệu theo vai trò và quyền sở hữu.',
        'records'=>'Chỉ hiển thị hồ sơ mà tài khoản của bạn được phép truy cập.',
        'record'=>'Xem nội dung và thực hiện thao tác trong phạm vi được cấp.',
        'assigned'=>'Hồ sơ được quản trị viên phân công cho nhân viên xử lý.',
        'sharing'=>'Quyền chia sẻ cho phép đọc nội dung hồ sơ.',
        'permissions'=>'Quy định quyền của Quản trị viên, Nhân viên và Người dùng.',
        'testing'=>'Kiểm tra thao tác hợp lệ và yêu cầu truy cập vượt quyền.',
        'reports'=>'Ghi nhận vấn đề về quyền truy cập để quản trị viên xử lý.',
        'activity'=>'Theo dõi thao tác và các lần bị từ chối của tài khoản hiện tại.',
        'audit'=>'Theo dõi truy cập được phép, bị từ chối và thay đổi quyền.',
        'assignments'=>'Cấp hoặc thu hồi quyền xử lý hồ sơ cho nhân viên.',
        'users'=>'Quản lý vai trò, khóa tài khoản và thu hồi phiên đăng nhập.',
        'requests'=>'Gửi và xử lý yêu cầu cấp quyền xem có thời hạn.',
        'notifications'=>'Theo dõi các thay đổi quyền của tài khoản.',
        'profile'=>'Cập nhật thông tin cá nhân và đổi mật khẩu.',
    ];
    ?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?=e($title)?> | SecureAccess</title>
    <link rel="stylesheet" href="assets/css/secureaccess-v3.css">
    <link rel="stylesheet" href="assets/css/coursework.css">
    <link rel="stylesheet" href="assets/css/access-plus.css">
    <link rel="stylesheet" href="assets/css/v5.css?v=5">
    <link rel="stylesheet" href="assets/css/v6.css?v=6">
    <script src="assets/js/v6.js?v=6" defer></script>
    <script src="assets/js/app.js" defer></script>
    <script src="assets/js/v5.js?v=5" defer></script>
</head>
<body class="<?=$me ? 'workspace' : 'auth-page'?> v5 role-<?=e($role)?>" data-authenticated="<?=$me ? '1' : '0'?>">
<div class="v5-fireflies" aria-hidden="true"><?php for ($i=0; $i<24; $i++): ?><i></i><?php endfor; ?></div>
<?php if (!$me): ?>
    <?php require __DIR__.'/../views/auth.php'; ?>
<?php else: ?>
    <a class="skip-link" href="#main-content">Bỏ qua menu, đến nội dung</a>
    <aside class="sidebar" id="v5-sidebar">
        <a class="brand" href="<?=e(route('dashboard'))?>"><span class="brand-icon"><?=uiIcon('shield')?></span><span>Secure<span class="accent">Access</span><small>SECURITY PLATFORM</small></span></a>
        <div class="v5-workspace-label"><span class="dot"></span><?=e($space)?></div>
        <div class="nav-label">KHÔNG GIAN LÀM VIỆC</div>
        <nav aria-label="Điều hướng chính">
            <?php foreach ($nav as $key=>$label): ?>
                <?php if ($key === 'permissions'): ?><div class="nav-label admin-label">KIỂM SOÁT &amp; BẢO MẬT</div><?php endif; ?>
                <?php if ($key === 'assignments'): ?><div class="nav-label admin-label">QUẢN TRỊ</div><?php endif; ?>
                <a class="nav-link <?=($p === $key || ($p === 'record' && $key === 'records')) ? 'active' : ''?>" <?=($p === $key) ? 'aria-current="page"' : ''?> href="<?=e(route($key))?>"><?=uiIcon($key)?><span><?=e($label)?></span><?php if ($key === 'notifications' && $unread): ?><span class="v5-count"><?=e(min(99,$unread))?><?=$unread>99?'+':''?></span><?php endif; ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-bottom"><div class="local"><span class="dot"></span> Không gian cục bộ</div><?=form('logout')?><button class="logout" type="submit"><?=uiIcon('logout')?> Đăng xuất</button></form></div>
    </aside>
    <button class="v5-menu-scrim" type="button" aria-label="Đóng menu" hidden></button>
    <main id="main-content">
        <header class="topbar"><button type="button" class="v5-menu-toggle" aria-controls="v5-sidebar" aria-expanded="false" aria-label="Mở menu" hidden><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/></svg></button><div class="breadcrumb">SecureAccess <span>/</span> <strong><?=e($title)?></strong></div><div class="v5-header-actions"><a class="v5-bell" href="<?=e(route('notifications'))?>" aria-label="Thông báo: <?=e($unread)?> chưa đọc"><?=uiIcon('notifications')?><?php if ($unread): ?><span class="v5-count"><?=e(min(99,$unread))?><?=$unread>99?'+':''?></span><?php endif; ?></a><a class="account" href="<?=e(route('profile'))?>"><?=uiAvatar($me)?><div><strong><?=e($me['fullname'])?></strong><small><?=e(roleLabel($me['role']))?></small></div><?=uiPill($me['role'])?></a></div></header>
        <div class="page-head"><div><div class="eyebrow">SECUREACCESS / <?=e(['admin'=>'CONTROL CENTER','staff'=>'TEAM WORKSPACE','user'=>'MY WORKSPACE'][$role] ?? 'WORKSPACE')?></div><h1><?=e($title)?></h1><p class="muted"><?=e($descriptions[$p] ?? '')?></p></div><span class="local-chip"><span class="dot"></span> Kiểm tra quyền tại máy chủ</span></div>
        <?php if ($message !== ''): ?><div class="error" role="alert"><?=e($message)?></div><?php endif; ?>
        <?php if ($flash !== ''): ?><div class="success-message" role="status"><?=e($flash)?></div><?php endif; ?>
        <div class="v5-content"><?php render_view($p); ?></div>
        <footer class="footer">SecureAccess · Access Control <span>Quản lý quyền và dữ liệu</span></footer>
    </main>
<?php endif; ?>
</body>
</html>
<?php
}
