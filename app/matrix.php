<div class="head-row">
    <h2>Quyền theo vai trò và từng phiếu</h2>
    <p class="muted">Cột được tô sáng là vai trò hiện tại của bạn. Mọi quyền đều được kiểm tra tại máy chủ.</p>
</div>
<section class="panel data-panel">
    <div class="scroll">
        <table class="matrix">
            <thead><tr><th>Thao tác</th><?php foreach(ROLES as $key=>$name): ?><th class="<?=$role===$key?'mine':''?>"><?=esc($name)?></th><?php endforeach; ?></tr></thead>
            <tbody>
            <?php foreach(GRANTS as $action=>$rules): ?>
                <tr><td><strong><?=OPERATIONS[$action]?></strong></td>
                <?php foreach(ROLES as $key=>$name): ?>
                    <td class="<?=$role===$key?'mine':''?>">
                        <?php if(isset($rules[$key])): ?><span class="allowed"><?=icon('check',17)?><?=SCOPE_NAMES[$rules[$key]]?></span>
                        <?php else: ?><span class="denied"><?=icon('minus',17)?>Không cho phép</span><?php endif; ?>
                    </td>
                <?php endforeach; ?></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<div class="note"><?=icon('lock',18)?><p>Phiếu thuộc về người gửi. Khi quản trị viên thu hồi phân công, nhân viên mất quyền đọc và trả lời từ yêu cầu tiếp theo. Phiếu đã trả lời chỉ còn quyền xem trong phạm vi tương ứng.</p></div>
