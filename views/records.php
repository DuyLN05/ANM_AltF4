<?php
if (!defined('SA_WEB_ENTRY')) { http_response_code(403); exit; }

$mode = $p === 'assigned' ? 'assigned' : ($p === 'sharing' ? 'shared' : 'all');
$search=is_string($_GET['q']??null)?substr(trim($_GET['q']),0,200):'';
$level=is_string($_GET['level']??null)?$_GET['level']:'';
$rows = visibleRecords($mode,$search,$level);
?>
<?php if ($p === 'records'): ?>
<section><div class="section-head"><div><h2>Tạo hồ sơ của tôi</h2><p class="muted">Chủ sở hữu được máy chủ tự động gán là tài khoản đang đăng nhập.</p></div><?=uiIcon('records')?></div>
    <?=form('record_add')?><?php uiField('title','Tiêu đề','text','',200); uiField('content','Nội dung','textarea','',10000); uiButton('Tạo hồ sơ'); ?>
</section>
<?php elseif ($p === 'sharing'): ?>
<div class="info-message">Chia sẻ cấp quyền đọc. Nếu bạn còn có quyền sở hữu, quyền quản trị hoặc quyền phân công, các quyền đó vẫn được áp dụng độc lập. Quyền đọc qua chia sẻ tạm ngưng khi chủ sở hữu bị khóa.</div>
<?php elseif ($p === 'assigned'): ?>
<div class="info-message"><?=$admin ? 'Danh sách hồ sơ đã được phân công. Thay đổi người phụ trách tại mục Phân công hồ sơ.' : 'Bạn có thể xem và sửa hồ sơ được giao; quyền phân công không cho phép xóa hoặc chia sẻ hồ sơ của người khác.'?></div>
<?php endif; ?>
<section><div class="section-head"><h2><?=$p === 'assigned' ? 'Danh sách được phân công' : ($p === 'sharing' ? 'Hồ sơ chia sẻ với bạn' : 'Danh sách hồ sơ')?></h2><span class="pill blue"><?=count($rows)?> hồ sơ đang hiển thị</span></div><form method="get" class="sa-filter"><input type="hidden" name="p" value="<?=e($p)?>"><label class="field"><span>Tìm tên hoặc mã hồ sơ</span><input name="q" value="<?=e($search)?>" maxlength="200" placeholder="Tìm hồ sơ..."></label><label class="field"><span>Phân loại</span><select name="level"><option value="">Tất cả</option><?php foreach(classificationLabels() as $k=>$v): ?><option value="<?=e($k)?>" <?=$level===$k?'selected':''?>><?=e($v)?></option><?php endforeach; ?></select></label><button class="primary" type="submit">Tìm kiếm</button><a href="<?=e(route($p))?>">Xóa bộ lọc</a></form><?php uiRecordTable($rows); ?></section>
