<?php
if (!defined('SA_WEB_ENTRY')) { http_response_code(403); exit; }

$rows = q('SELECT r.*,u.fullname AS author_name FROM reports r JOIN users u ON u.id=r.user_id'.($admin ? '' : ' WHERE r.user_id=?').' ORDER BY r.id DESC LIMIT 100', $admin ? [] : [$me['id']])->fetchAll();
?>
<section><div class="section-head"><div><h2>Báo cáo vấn đề truy cập</h2><p class="muted">Ghi rõ tài khoản thử nghiệm, thao tác, kết quả mong đợi và kết quả quan sát được.</p></div><?=uiIcon('reports')?></div>
    <?=form('report')?><?php uiField('title','Tiêu đề','text','',200); uiField('description','Mô tả và các bước tái hiện','textarea','',10000); ?>
    <label class="field"><span>Mức độ ảnh hưởng</span><select name="severity"><option value="low">Thấp</option><option value="medium" selected>Trung bình</option><option value="high">Cao</option><option value="critical">Nghiêm trọng</option></select></label>
    <p class="hint">Không đưa mật khẩu hoặc mã phiên đăng nhập vào báo cáo.</p><?php uiButton('Gửi báo cáo'); ?>
</section>
<?php if (!$rows) uiEmpty('Chưa có báo cáo trong phạm vi quyền của bạn.'); ?>
<?php foreach ($rows as $report): ?>
<section><div class="section-head"><h2>#<?=e($report['id'])?> · <?=e($report['title'])?></h2><div class="pills"><?=uiPill($report['severity'])?> <?=uiPill($report['status'])?></div></div>
    <p><?=nl2br(e($report['description']))?></p><p class="muted">Người tạo: <?=e($report['author_name'])?> · <?=e($report['created_at'])?> UTC</p>
    <?php if ($admin && $report['status'] === 'open'): ?><?=form('resolve')?><?php uiHidden('id',$report['id']); uiButton('Đánh dấu đã xử lý'); ?><?php endif; ?>
</section>
<?php endforeach; ?>
