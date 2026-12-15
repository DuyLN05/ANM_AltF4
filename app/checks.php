<section class="panel">
    <div class="row head-row">
        <div><h2>Kiểm chứng trên phiếu thử</h2>
        <p class="muted">Dùng bốn tài khoản mẫu để chạy trực tiếp các hàm xử lý PHP. Dữ liệu thử sẽ được hoàn tác sau khi đối chiếu.</p></div>
        <form method="post" action="./"><?=hiddenFields('checks')?><button class="btn primary"><?=icon('play',17)?> Chạy kiểm thử</button></form>
    </div>
    <p class="muted">Để kiểm tra cả đăng nhập, phiên và mã HTTP, chạy <code>KIEM_THU.bat</code> trong thư mục dự án.</p>
</section>
<?php if (is_file($saved) && isset($_SESSION['report'])): ?>
    <div class="buttons">
        <a class="btn <?=($_GET['source']??'')!=='http'?'selected':''?>" href="?page=checks">Lần chạy trên web</a>
        <a class="btn <?=($_GET['source']??'')==='http'?'selected':''?>" href="?page=checks&amp;source=http">Báo cáo HTTP</a>
    </div>
<?php endif; ?>
<?php if ($report):
    $total=count($report['cases']);
    $passed=count(array_filter($report['cases'],fn($c)=>$c['pass']));
?>
<div class="row">
    <div><h2 class="<?=$passed===$total?'good':'bad'?>"><?=$passed?>/<?=$total?> phép kiểm tra đạt</h2>
    <p class="muted"><?=esc($report['mode'])?> · <?=date('d/m/Y H:i:s',strtotime($report['time']))?> (UTC+7)</p></div>
    <a class="btn" href="?page=export<?=($_GET['source']??'')==='http'?'&amp;source=http':''?>"><?=icon('download',17)?>Tải CSV</a>
</div>
<?php else: ?><p class="muted">Chưa có kết quả. Chọn Chạy kiểm thử để bắt đầu.</p><?php endif; ?>
<?php foreach (GROUPS as $key=>[$title,$description]):
    $cases=array_filter($report['cases']??[],fn($c)=>$c['group']===$key);
    $success=count(array_filter($cases,fn($c)=>$c['pass']));
    if (!$cases && ($report || $key==='KB5')) continue;
?>
<details class="panel scenario" <?=$cases && ($success!==count($cases)||$key==='KB1')?'open':''?>>
    <summary><span class="tile tickets"><?=esc($key)?></span>
        <span><strong><?=esc($title)?></strong><small><?=esc($description)?></small></span>
        <?php if ($cases): ?><span class="badge <?=$success===count($cases)?'done':'blocked'?>"><?=$success?>/<?=count($cases)?></span><?php endif; ?>
        <?=icon('chevron',18)?>
    </summary>
    <?php if ($cases): ?>
    <div class="scroll"><table class="compact">
        <thead><tr><th>Thao tác</th><th>Dự kiến</th><th>Thực tế</th><th>Đối chiếu</th><th>Kết quả</th></tr></thead>
        <tbody>
            <?php foreach ($cases as $c): ?>
            <tr><td class="subject"><?=esc($c['label'])?></td><td><?=esc($c['expected'])?></td><td><?=esc($c['actual'])?></td>
            <td><?=esc($c['proof'])?></td><td class="<?=$c['pass']?'good':'bad'?>"><?=$c['pass']?'Đạt':'Không đạt'?></td></tr>
            <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php else: ?><p class="muted">Chạy kiểm thử để xem đối chiếu chi tiết.</p><?php endif; ?>
</details>
<?php endforeach; ?>
