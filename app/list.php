<?php
$home = $page==='home';
$rows = $data['tickets'];
$counts = array_count_values(array_column($rows,'state'));
$filter = is_string($_GET['state']??null) && isset(STATES[$_GET['state']]) ? $_GET['state'] : '';
$canCreate=isset(GRANTS['create'][$role]);
$descriptions = [
    'admin'=>'Bạn có thể xem tất cả phiếu, phân công nhân viên và kiểm tra quyền truy cập.',
    'staff'=>'Bạn có thể xem và trả lời các phiếu được phân công cho mình.',
    'user'=>'Bạn có thể theo dõi phiếu của mình, sửa hoặc xóa phiếu đang chờ tiếp nhận.',
];
?>
<?php if ($home): ?>
<section class="panel banner">
    <div>
        <div class="eyebrow"><?=icon($role,17)?> <?=ROLES[$role]?></div>
        <h2>Xin chào, <?=esc($me['display_name'])?></h2>
        <p><?=$descriptions[$role]?></p>
        <?php if ($canCreate): ?><button data-open="editor" class="btn primary"><?=icon('plus',18)?> Tạo phiếu hỗ trợ</button>
        <?php else: ?><a class="btn primary" href="?page=tickets&amp;state=<?=$role==='admin'?'new':'active'?>"><?=$role==='admin'?'Phân công phiếu':'Xử lý phiếu'?> <?=icon('arrow',17)?></a><?php endif; ?>
    </div>
    <img width="1536" height="1024" src="assets/shield.png" alt="">
</section>
<div class="stats">
    <?php foreach (['tickets'=>'Tổng số phiếu']+STATES as $key=>$label): ?>
    <a class="panel metric" href="?page=tickets<?=$key==='tickets'?'':'&amp;state='.$key?>">
        <span class="tile <?=$key?>"><?=icon($key,22)?></span>
        <div><span><?=$label?></span><strong><?=$key==='tickets'?count($rows):($counts[$key]??0)?></strong></div>
    </a>
    <?php endforeach; ?>
</div>
<?php else: ?>
<?php if ($blockedAction && $role==='staff'): ?>
<section class="ticket-access blocked-write" role="alert" data-return-to="?page=tickets">
    <span class="access-icon"><?=icon('lock',22)?></span>
    <div class="access-text">
        <h2>Phân công đã được thu hồi</h2>
        <p><?php if ($blockedAction==='resolve'): ?><strong>Câu trả lời chưa được gửi.</strong> <?php endif; ?>Bạn không còn quyền xem hoặc trả lời phiếu này. Các phiếu bạn đang phụ trách vẫn có trong danh sách bên dưới.</p>
    </div>
</section>
<?php endif; ?>
<div class="row head-row">
    <div><h2><?=match($role) {'admin'=>'Tất cả phiếu','staff'=>'Phiếu được giao','user'=>'Phiếu của tôi'}?></h2><p class="muted"><?=$descriptions[$role]?></p></div>
    <div class="buttons">
        <button class="btn" data-open="open-ticket"><?=icon('search',17)?>Mở theo mã</button>
        <?php if ($canCreate): ?><button class="btn primary" data-open="editor"><?=icon('plus',17)?>Tạo phiếu</button><?php endif; ?>
    </div>
</div>
<dialog id="open-ticket" aria-labelledby="open-title">
    <div class="row"><h2 id="open-title">Mở phiếu theo mã</h2><button class="plain" data-close aria-label="Đóng"><?=icon('close')?></button></div>
    <form class="stack" method="get" action="./">
        <input type="hidden" name="page" value="ticket">
        <label>Mã phiếu<input name="id" required placeholder="Ví dụ PH-0006 hoặc 6" maxlength="15" pattern="([Pp][Hh]&#45;)?[0-9]+"></label>
        <p class="muted">Máy chủ sẽ kiểm tra quyền của tài khoản hiện tại trước khi mở phiếu.</p>
        <button class="btn primary">Mở phiếu <?=icon('arrow',17)?></button>
    </form>
</dialog>
<?php endif; ?>
<section class="panel data-panel">
    <?php if ($home): ?>
    <div class="row"><h2>Phiếu gần đây</h2><a class="link" href="?page=tickets">Xem tất cả <?=icon('arrow',16)?></a></div>
    <?php else: ?>
    <div class="filters">
        <div class="input-wrap"><?=icon('search',18)?><input type="search" data-search aria-label="Tìm phiếu" placeholder="Tìm theo mã, tiêu đề hoặc tên"></div>
        <select aria-label="Lọc trạng thái" data-state><option value="">Tất cả trạng thái</option>
            <?php foreach(STATES as $key=>$value): ?><option value="<?=$key?>" <?=$filter===$key?'selected':''?>><?=$value?></option><?php endforeach; ?>
        </select>
    </div>
    <?php endif; ?>
    <div class="scroll">
        <table class="compact ticket-list">
            <thead><tr><th>Mã phiếu</th><th>Tiêu đề</th><th><?=$role==='user'?'Nhân viên':'Người gửi'?></th><th>Trạng thái</th><th>Cập nhật</th><th></th></tr></thead>
            <tbody>
                <?php foreach ($home?array_slice($rows,0,5):$rows as $t): ?>
                <tr data-row="<?=$t['state']?>">
                    <td class="code"><?=refCode($t['id'])?></td>
                    <td class="subject"><a href="?page=ticket&amp;id=<?=$t['id']?>"><?=esc($t['subject'])?></a></td>
                    <td><?=esc($role==='user'?($t['agent']??'Chưa phân công'):$t['owner'])?></td>
                    <td><?=badge($t['state'])?></td>
                    <td><?=date('d/m/Y H:i',strtotime($t['updated_at']))?></td>
                    <td><?=icon('chevron',16)?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="empty" data-empty <?=$rows?'hidden':''?>><?=icon('tickets',26)?><span>Không có phiếu phù hợp.</span></div>
</section>
<?php if ($canCreate) ticketEditor(); ?>
