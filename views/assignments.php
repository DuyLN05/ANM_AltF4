<?php
if (!defined('SA_WEB_ENTRY')) { http_response_code(403); exit; }

$rows = visibleRecords('all');
$staffRows = q("SELECT id,fullname,email FROM users WHERE role='staff' AND status='active' ORDER BY fullname,id")->fetchAll();
?>
<section><div class="section-head"><div><h2>Phân công xử lý hồ sơ</h2><p class="muted">Mỗi hồ sơ có tối đa một nhân viên phụ trách. Chủ sở hữu không thay đổi.</p></div><?=uiIcon('assigned')?></div>
    <?php if (!$staffRows): ?><div class="info-message">Chưa có Nhân viên đang hoạt động. Vào <a href="<?=e(route('users'))?>">Quản lý tài khoản</a> để cấp vai trò Nhân viên cho một tài khoản phù hợp.</div><?php endif; ?>
    <?php if (!$rows): ?><?php uiEmpty('Chưa có hồ sơ để phân công.'); ?><?php else: ?>
    <div class="scroll"><table><thead><tr><th>Hồ sơ</th><th>Chủ sở hữu</th><th>Phụ trách hiện tại</th><th>Phân công mới</th></tr></thead><tbody>
        <?php foreach ($rows as $row): ?><tr>
            <td><a href="<?=e(route('record',['id'=>$row['id']]))?>">#<?=e($row['id'])?> · <?=e($row['title'])?></a></td>
            <td><?=e($row['owner_name'] ?? ('Tài khoản #'.$row['user_id']))?></td>
            <td><?=e($row['assigned_name'] ?? 'Chưa phân công')?></td>
            <td><?=form('assign')?><?php uiHidden('id',$row['id']); ?><label class="field compact-field"><span class="sr-only">Nhân viên cho hồ sơ #<?=e($row['id'])?></span><select name="staff_id"><option value="">Không phân công / Thu hồi</option><?php foreach ($staffRows as $person): ?><option value="<?=e($person['id'])?>" <?=(int)($row['assigned_to'] ?? 0)===(int)$person['id'] ? 'selected' : ''?>><?=e($person['fullname'].' · '.$person['email'])?></option><?php endforeach; ?></select></label><?php uiButton('Lưu phân công'); ?></td>
        </tr><?php endforeach; ?>
    </tbody></table></div><p class="table-note">Hiển thị tối đa 200 hồ sơ gần nhất. Việc thu hồi có hiệu lực ở lần truy cập máy chủ tiếp theo.</p>
    <?php endif; ?>
</section>
