<div class="head-row"><h2>Hoạt động trên hệ thống</h2><p class="muted">Tối đa 200 sự kiện gần nhất, theo giờ Việt Nam. Nhật ký không lưu nội dung phiếu.</p></div>
<section class="panel data-panel">
    <div class="filters">
        <div class="input-wrap"><?=icon('search',18)?><input type="search" data-search aria-label="Tìm sự kiện" placeholder="Tìm tài khoản, thao tác, mã phiếu"></div>
        <select data-state aria-label="Lọc kết quả"><option value="">Tất cả kết quả</option><option value="200">Cho phép</option><option value="403">Từ chối</option><option value="409">Đã phân công</option><option value="422">Dữ liệu sai</option></select>
    </div>
    <div class="scroll">
        <table class="compact audit-list">
            <thead><tr><th>Thời gian</th><th>Tài khoản</th><th>Vai trò</th><th>Thao tác</th><th>Phiếu</th><th>Kết quả</th></tr></thead>
            <tbody>
                <?php foreach ($data['events'] as $event): $code=(int)$event['outcome']; ?>
                <tr data-row="<?=$code?>">
                    <td><?=date('d/m/Y H:i:s',strtotime($event['occurred_at']))?></td>
                    <td><?=esc($event['display_name'])?></td><td><?=ROLES[$event['role']]?></td>
                    <td><?=esc(OPERATIONS[$event['operation']]??'Khác')?></td>
                    <td class="code"><?=$event['ticket_id']?refCode($event['ticket_id']):'—'?></td>
                    <td><span class="badge <?=$code===200?'done':'blocked'?>"><?=$code?> · <?=match($code){200=>'Cho phép',403=>'Từ chối',409=>'Đã phân công',default=>'Dữ liệu sai'}?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="empty" data-empty <?=$data['events']?'hidden':''?>><?=icon('audit',26)?><span>Chưa có sự kiện phù hợp.</span></div>
</section>
