<?php
$adminHome=$page==='home' && ($me['role']??null)==='admin';
$pageTitle=$adminHome?'Bảng điều hành':(PAGES[$page]??($page==='login'?'Đăng nhập':'Thông báo'));
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#070f20">
    <title><?=esc($pageTitle)?> · SecureAccess</title>
    <link rel="icon" href="assets/mark.svg" type="image/svg+xml">
    <link rel="stylesheet" href="<?=assetUrl('site.css')?>">
    <link rel="stylesheet" href="<?=assetUrl('workspace.css')?>">
    <?php if ($adminHome): ?><link rel="stylesheet" href="<?=assetUrl('dashboard.css')?>"><?php endif; ?>
    <script defer src="<?=assetUrl('site.js')?>"></script>
</head>
<body class="<?=$me?'workspace':'welcome'?>">
<?php if (!$me && $page==='login'): require __DIR__.'/login.php'; else: ?>
<?php if ($me):
    $role=$me['role'];
    $legacyPage=$role==='admin' && (($page==='tickets' && ($_GET['archive']??'')==='1')
        || ($page==='ticket' && $data['ticket']['tasks']===null));
?>
    <button class="scrim" aria-label="Đóng trình đơn" data-menu></button>
    <aside class="sidebar">
        <div class="row"><?=brand()?><button class="mobile plain" data-menu aria-label="Đóng"><?=icon('close')?></button></div>
        <nav aria-label="Chính">
        <?php foreach (['Sự cố trường học'=>['home','tickets'],'Kiểm soát truy cập'=>['matrix','checks','audit']] as $group=>$items): ?>
            <p class="eyebrow"><?=esc($group)?></p>
            <?php foreach ($items as $item):
                if (in_array($item,['checks','audit'],true) && !isset(GRANTS[$item][$role])) continue;
                $current=($page==='ticket'?'tickets':$page)===$item;
            ?>
            <a href="?page=<?=$item?>" <?=$current && !$legacyPage?'aria-current="page"':''?>><?=icon($item)?><?=$role==='admin' && $item==='home'?'Bảng điều hành':PAGES[$item]?></a>
            <?php if ($item==='tickets' && $role==='admin'): ?>
            <a href="?page=tickets&amp;archive=1" <?=$legacyPage?'aria-current="page"':''?>><?=icon('archive')?>Phiếu cũ</a>
            <?php endif; ?>
            <?php endforeach; ?>
        <?php endforeach; ?>
        </nav>
        <div class="side-bottom">
            <div class="identity"><span class="tile <?=$role?>"><?=icon($role)?></span><div><strong><?=esc($me['display_name'])?></strong><small><?=ROLES[$role]?></small></div></div>
            <form action="./" method="post"><?=hiddenFields('logout')?><button class="plain"><?=icon('logout',18)?>Đăng xuất</button></form>
        </div>
    </aside>
    <main class="main">
        <header class="top">
            <div class="buttons"><button class="plain mobile" data-menu aria-label="Mở trình đơn"><?=icon('menu')?></button><h1><?=esc($pageTitle)?></h1></div>
            <?php if ($adminHome): ?>
                <div class="dashboard-time"><?=icon('calendar',16)?><?=date('d/m/Y')?> <span>·</span> <?=date('H:i')?>
                    <a class="plain" aria-label="Làm mới dữ liệu" title="Làm mới dữ liệu" href="?page=home<?=in_array($_GET['archive']??null,['0','1'],true)?'&amp;archive='.$_GET['archive']:''?>"><?=icon('refresh',17)?></a>
                </div>
            <?php else: ?><div class="online">Hệ thống trực tuyến</div><?php endif; ?>
        </header>
        <div class="content">
            <?php if ($notice): ?><div class="flash" role="status"><?=icon('done')?><?=esc($notice)?></div><?php endif; ?>
            <?php if ($adminHome && $error): ?><div class="alert" role="alert"><?=icon('lock')?><?=esc($error)?></div><?php endif; ?>
<?php endif; ?>
<?php if ($page==='error'): ?>
    <section class="panel failure">
        <?=icon('lock',40)?><p class="eyebrow">HTTP <?=http_response_code()?></p>
        <h2><?=http_response_code()===403?'Truy cập bị từ chối':'Không thể mở yêu cầu'?></h2>
        <p><?=esc($error)?></p>
        <a class="btn" href="<?=$me?'?page=tickets':'./'?>"><?=icon('back',16)?> <?=$me?'Về danh sách phiếu':'Về trang chủ'?></a>
    </section>
<?php else:
    require __DIR__.'/'.match($page) {
        'home'=>$adminHome?'dashboard':'list','tickets'=>'list', 'ticket'=>'detail','matrix'=>'matrix','audit'=>'audit','checks'=>'checks'
    }.'.php';
endif; ?>
<?php if ($me): ?></div></main><?php endif; ?>
<?php endif; ?>
</body>
</html>
