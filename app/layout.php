<!doctype html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#070f20">
    <title><?=esc(PAGES[$page]??($page==='login'?'Đăng nhập':'Thông báo'))?> · SecureAccess</title>
    <link rel="icon" href="assets/mark.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/site.css">
    <link rel="stylesheet" href="assets/workspace.css">
    <script defer src="assets/site.js"></script>
</head>
<body class="<?=$me?'workspace':'welcome'?>">
<?php if (!$me && $page==='login'): require __DIR__.'/login.php'; else: ?>
<?php if ($me): $role=$me['role']; ?>
    <button class="scrim" aria-label="Đóng trình đơn" data-menu></button>
    <aside class="sidebar">
        <div class="row"><?=brand()?><button class="mobile plain" data-menu aria-label="Đóng"><?=icon('close')?></button></div>
        <nav aria-label="Chính">
        <?php foreach (['Không gian làm việc'=>['home','tickets'],'Kiểm soát truy cập'=>['matrix','checks','audit']] as $group=>$items): ?>
            <p class="eyebrow"><?=esc($group)?></p>
            <?php foreach ($items as $item):
                if (in_array($item,['checks','audit'],true) && !isset(GRANTS[$item][$role])) continue;
                $current=($page==='ticket'?'tickets':$page)===$item;
            ?>
            <a href="?page=<?=$item?>" <?=$current?'aria-current="page"':''?>><?=icon($item)?><?=PAGES[$item]?></a>
            <?php endforeach; ?>
        <?php endforeach; ?>
        </nav>
        <div class="side-bottom">
            <div class="identity"><span class="tile <?=$role?>"><?=icon($role)?></span><div><strong><?=esc($me['display_name'])?></strong><small><?=ROLES[$role]?></small></div></div>
            <form action="./" method="post"><?=hiddenFields('logout')?><button class="plain"><?=icon('logout',18)?>Đăng xuất</button></form>
        </div>
    </aside>
    <main class="main">
        <header class="top"><div class="buttons"><button class="plain mobile" data-menu aria-label="Mở trình đơn"><?=icon('menu')?></button><h1><?=esc(PAGES[$page]??'Thông báo')?></h1></div><div class="online">Hệ thống trực tuyến</div></header>
        <div class="content">
            <?php if ($notice): ?><div class="flash" role="status"><?=icon('done')?><?=esc($notice)?></div><?php endif; ?>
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
        'home','tickets'=>'list', 'ticket'=>'detail','matrix'=>'matrix','audit'=>'audit','checks'=>'checks'
    }.'.php';
endif; ?>
<?php if ($me): ?></div></main><?php endif; ?>
<?php endif; ?>
</body>
</html>
