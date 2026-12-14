<?php
if (!defined('SA_WEB_ENTRY')) { http_response_code(403); exit; }

if (!is_array($record)) { uiEmpty('Không thể mở hồ sơ.'); return; }
$canEdit = canRecord($record, 'edit');
$canDelete = canRecord($record, 'delete');
$canShare = canRecord($record, 'share');
?>
<a class="back-link" href="<?=e(route('records'))?>">← Trở lại danh sách hồ sơ</a>
<section><div class="section-head"><h2>#<?=e($record['id'])?> · <?=e($record['title'])?></h2><span class="pill good">Được phép xem</span></div>
    <dl class="record-meta"><div><dt>Chủ sở hữu</dt><dd><?=e($record['owner_name'] ?? ('Tài khoản #'.$record['user_id']))?></dd></div><div><dt>Người được phân công</dt><dd><?=e($record['assigned_name'] ?? 'Chưa phân công')?></dd></div><div><dt>Ngày tạo (UTC)</dt><dd><?=e($record['created_at'])?></dd></div><div><dt>Cập nhật (UTC)</dt><dd><?=e($record['updated_at'] ?? $record['created_at'])?></dd></div></dl>
    <p><span class="pill blue"><?=e(classificationLabels()[$record['classification']])?></span></p>
    <div class="record-content"><?=nl2br(e($record['content']))?></div>
</section>
<?php if ($canEdit): ?>
<section><div class="section-head"><h2>Chỉnh sửa nội dung</h2><?=uiIcon('records')?></div>
    <?=form('record_edit')?><?php uiHidden('id',$record['id']); uiField('title','Tiêu đề','text',$record['title'],200); uiField('content','Nội dung','textarea',$record['content'],10000); uiButton('Lưu thay đổi'); ?>
</section>
<?php else: ?><div class="info-message">Bạn được phép đọc hồ sơ này. Tài khoản hiện tại không có quyền sửa hoặc xóa.</div><?php endif; ?>
<?php if ($canShare): ?>
<section><h2>Phân loại quyền truy cập</h2><p class="muted">Riêng tư: theo sở hữu, phân công, chia sẻ. Nội bộ: thêm quyền đọc cho Staff. Công khai: thêm quyền đọc cho mọi tài khoản đang hoạt động. Bảo mật cao: chỉ chủ sở hữu và Admin; thu hồi chia sẻ và phân công cũ.</p><?=form('classification')?><?php uiHidden('id',$record['id']); ?><label class="field"><span>Mức bảo mật</span><select name="classification"><?php foreach(classificationLabels() as $k=>$v): ?><option value="<?=e($k)?>" <?=$record['classification']===$k?'selected':''?>><?=e($v)?></option><?php endforeach; ?></select></label><?php uiButton('Cập nhật phân loại'); ?></section>
<?php endif; ?>
<section><h2>Tài liệu đính kèm</h2><p class="muted">Mỗi hồ sơ tối đa 10 tài liệu, mỗi tệp tối đa 2 MB. PDF, TXT, PNG, JPEG. Máy chủ kiểm tra quyền ở mỗi lần tải.</p>
<?php if($canEdit): ?><form method="post" enctype="multipart/form-data" action="<?=e(route('record',['id'=>$record['id']]))?>"><?=token()?><?php uiHidden('action','attachment_add');uiHidden('id',$record['id']); ?><label class="field"><span>Chọn tài liệu</span><input type="file" name="document" accept=".pdf,.txt,.png,.jpg,.jpeg" required></label><?php uiButton('Tải lên'); ?><?php endif; ?>
<?php $files=q('SELECT id,filename,bytes FROM attachments WHERE record_id=? ORDER BY id DESC',[$record['id']])->fetchAll(); if(!$files) uiEmpty('Chưa có tài liệu.'); foreach($files as $file): ?><div class="sa-notice"><div><strong><?=e($file['filename'])?></strong><small class="table-sub"><?=e(number_format($file['bytes']/1024,1))?> KB</small></div><a class="button-link" href="<?=e(route('download',['id'=>$file['id']]))?>">Tải xuống</a><?php if($canEdit): ?><?=form('attachment_remove')?><?php uiHidden('id',$record['id']);uiHidden('attachment_id',$file['id']);uiButton('Xóa tệp','danger-btn'); ?><?php endif; ?></div><?php endforeach; ?></section>
<?php if ($canShare): ?>
<section><div class="section-head"><div><h2>Chia sẻ chỉ đọc</h2><p class="muted">Người nhận phải có tài khoản đang hoạt động trong hệ thống.</p></div><?=uiIcon('sharing')?></div>
    <?php if (($record['owner_status'] ?? 'active') === 'active' && $record['classification']!=='restricted'): ?>
        <?=form('share_add')?><?php uiHidden('id',$record['id']); uiField('recipient_email','Email người nhận','email','',150); ?><label class="field"><span>Thời hạn</span><select name="duration"><option value="24">24 giờ</option><option value="1">1 giờ</option><option value="72">3 ngày</option><option value="168">7 ngày</option><option value="0">Không giới hạn (đến khi thu hồi)</option></select></label><?php uiButton('Cấp quyền đọc'); ?>
    <?php else: ?><div class="info-message">Chính sách hiện tại không cho phép cấp thêm quyền chia sẻ.</div><?php endif; ?>
    <?php $shares = q('SELECT s.recipient_id,s.created_at,s.expires_at,u.fullname,u.email,u.status FROM personal_shares s JOIN users u ON u.id=s.recipient_id WHERE s.record_id=? ORDER BY s.id DESC',[$record['id']])->fetchAll(); ?>
    <?php if ($shares): ?><div class="scroll section-spacer"><table><thead><tr><th>Người nhận</th><th>Trạng thái</th><th>Hết hạn (UTC)</th><th>Thao tác</th></tr></thead><tbody>
        <?php foreach ($shares as $share): ?><tr><td><strong><?=e($share['fullname'])?></strong><small class="table-sub"><?=e($share['email'])?></small></td><td><?=uiPill($share['status'])?><?=$share['expires_at']!==null && $share['expires_at']<=gmdate('Y-m-d H:i:s')?' · Hết hạn':''?></td><td><?=e($share['expires_at']??'Không giới hạn')?></td><td><?=form('share_remove')?><?php uiHidden('id',$record['id']); uiHidden('recipient_id',$share['recipient_id']); uiButton('Thu hồi quyền đọc','danger-btn'); ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php else: ?><p class="table-note">Hồ sơ chưa được chia sẻ cho tài khoản khác.</p><?php endif; ?>
</section>
<?php endif; ?>
<?php if ($admin): ?><div class="info-message">Bạn có thể thay đổi nhân viên phụ trách tại <a href="<?=e(route('assignments'))?>">Phân công hồ sơ</a>.</div><?php endif; ?>
<?php if ($canDelete): ?>
<section class="danger-zone"><h2>Xóa hồ sơ</h2><p class="muted">Thao tác xóa cả nội dung và các quyền chia sẻ gắn với hồ sơ.</p><?=form('record_delete')?><?php uiHidden('id',$record['id']); ?><label class="checkbox-field"><input type="checkbox" name="confirm_delete" value="1" required><span>Tôi xác nhận muốn xóa hồ sơ này.</span></label><?php uiButton('Xóa hồ sơ','danger-btn'); ?></section>
<?php endif; ?>
