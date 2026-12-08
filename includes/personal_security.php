<?php
// Personal features: every query is scoped to the authenticated account.
if (!isset($pdo) || !function_exists('q')) { http_response_code(403); exit; }
function personalEvents($me) {
    return q("SELECT created_at AS ts, action AS event, ip_address AS ip FROM audit_logs WHERE user_id=? AND action IN ('LOGIN','LOGOUT','PASSWORD_CHANGE','DENIED','DENIED_RECORD','REPORT_ADD','SHARE_ADD','SHARE_REMOVE') UNION ALL SELECT attempted_at,'LOGIN_FAIL',ip_address FROM login_attempts WHERE email=? COLLATE NOCASE ORDER BY ts DESC LIMIT 100", [$me['id'],$me['email']])->fetchAll();
}
function personalLabel($event) {
    return ['LOGIN'=>'Đăng nhập thành công','LOGOUT'=>'Đăng xuất','LOGIN_FAIL'=>'Đăng nhập không thành công','PASSWORD_CHANGE'=>'Đổi mật khẩu','DENIED'=>'Yêu cầu bị từ chối','DENIED_RECORD'=>'Truy cập dữ liệu bị từ chối','REPORT_ADD'=>'Gửi báo cáo','SHARE_ADD'=>'Cấp quyền chia sẻ','SHARE_REMOVE'=>'Thu hồi chia sẻ'][$event] ?? 'Hoạt động tài khoản';
}
function personalSharesInit() {
    q('CREATE TABLE IF NOT EXISTS personal_shares (id INTEGER PRIMARY KEY, record_id INTEGER NOT NULL REFERENCES records(id) ON DELETE CASCADE, recipient_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE(record_id,recipient_id))');
    q('CREATE INDEX IF NOT EXISTS idx_personal_share_recipient ON personal_shares(recipient_id)');
}
function personalShareAction($a,$me) {
    personalSharesInit();
    if ($a==='share_add') {
        $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $email=val('recipient',150);
        if(!$id || !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Chọn hồ sơ và nhập email hợp lệ.');
        $s=q("INSERT OR IGNORE INTO personal_shares(record_id,recipient_id) SELECT r.id,u.id FROM records r JOIN users u ON u.email=? COLLATE NOCASE WHERE r.id=? AND r.user_id=? AND u.id<>? AND u.status='active'",[$email,$id,$me['id'],$me['id']]);
        if(!$s->rowCount()) throw new RuntimeException('Không thể chia sẻ: kiểm tra hồ sơ, tài khoản nhận hoặc quyền đã tồn tại.');
        audit('SHARE_ADD',(string)$id);
    } else {
        $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if(!$id) deny();
        $s=q('DELETE FROM personal_shares WHERE id=? AND record_id IN (SELECT id FROM records WHERE user_id=?)',[$id,$me['id']]);
        if(!$s->rowCount()) deny();
        audit('SHARE_REMOVE',(string)$id);
    }
    go('sharing');
}
function personalPage($p,$me) {
    switch($p) {
    case 'safety':
        $last=q("SELECT MAX(created_at) FROM audit_logs WHERE user_id=? AND action='LOGIN'",[$me['id']])->fetchColumn();
        $changed=q("SELECT MAX(created_at) FROM audit_logs WHERE user_id=? AND action='PASSWORD_CHANGE'",[$me['id']])->fetchColumn();
        $hash=q('SELECT password FROM users WHERE id=?',[$me['id']])->fetchColumn();
        $hashed=is_string($hash) && password_get_info($hash)['algoName']!=='unknown';
        $failed=(int)q("SELECT COUNT(*) FROM login_attempts WHERE email=? COLLATE NOCASE AND attempted_at > datetime('now','-15 minutes')",[$me['email']])->fetchColumn();
        ?> <section class="personal-banner"><div><span class="pill blue">BẢO MẬT CÁ NHÂN</span><h2>Kiểm tra an toàn tài khoản</h2><p class="muted">Các thông tin dưới đây phản ánh cấu hình và nhật ký hiện có, không phải điểm đánh giá an toàn tuyệt đối.</p></div><?=ico('shield')?></section><section><div class="personal-list">
        <?php foreach([['Tài khoản','Đang hoạt động','good'],['Lưu mật khẩu',$hashed?'Đã nhận diện mã băm':'Cần kiểm tra',$hashed?'good':'warn'],['Giới hạn đăng nhập','5 lần sai / 15 phút (theo email hoặc IP)','blue'],['Đăng nhập sai theo email trong 15 phút',(string)$failed,$failed?'warn':'good'],['Lần đăng nhập gần nhất (UTC)',$last?:'Chưa có nhật ký','neutral'],['Lần đổi mật khẩu gần nhất (UTC)',$changed?:'Chưa có nhật ký','neutral'],['Xác thực hai lớp','Chưa hỗ trợ','warn']] as [$label,$value,$class]):?><div class="personal-item"><strong><?=e($label)?></strong><span class="pill <?=e($class)?>"><?=e($value)?></span></div><?php endforeach;?></div><div class="personal-actions"><a href="?p=profile">Đổi mật khẩu →</a><a href="?p=login_history">Xem lịch sử đăng nhập →</a></div></section><?php
        break;
    case 'password_check': ?>
        <section class="personal-banner"><div><span class="pill blue">CÔNG CỤ CÁ NHÂN</span><h2>Mật khẩu của bạn có khó đoán?</h2><p class="muted">Dùng mật khẩu mẫu. Công cụ chỉ xử lý tại trình duyệt, không gửi hoặc lưu mật khẩu.</p></div><?=ico('roles')?></section>
        <section><label class="field"><span>Nhập mật khẩu mẫu</span><input id="personal-password" type="password" autocomplete="off" maxlength="100" spellcheck="false"></label><div class="personal-meter" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span></div><p id="personal-strength" role="status">Chưa nhập mật khẩu.</p><ul class="personal-checks"><li data-check="0">Từ 12 ký tự và không quá 72 byte</li><li data-check="1">Có chữ hoa</li><li data-check="2">Có chữ thường</li><li data-check="3">Có chữ số</li><li data-check="4">Có ký tự đặc biệt</li></ul><p class="muted">Đây là kiểm tra tiêu chí cơ bản, không xác nhận mật khẩu an toàn. Ưu tiên mật khẩu dài, độc nhất và khó đoán.</p><noscript><p>Hãy bật JavaScript để sử dụng công cụ này.</p></noscript><a href="?p=profile">Đến trang đổi mật khẩu →</a></section><?php break;
    case 'login_history':
        $rows=array_values(array_filter(personalEvents($me),fn($r)=>in_array($r['event'],['LOGIN','LOGIN_FAIL','LOGOUT'],true)));
        ?><section><div class="section-head"><h2>Lịch sử đăng nhập của tôi</h2><?=ico('history')?></div><p class="muted">Chỉ hiển thị hoạt động của tài khoản hiện tại. Địa chỉ IP có thể là localhost; thời gian sử dụng UTC.</p><?php if(!$rows)emptyState('Chưa có hoạt động đăng nhập.');else table(['Thời gian (UTC)','Hoạt động','IP'],array_map(fn($r)=>[$r['ts'],personalLabel($r['event']),$r['ip']],$rows));?></section><?php break;
    case 'notifications':
        $rows=personalEvents($me);
        ?><section><div class="section-head"><h2>Thông báo bảo mật của tôi</h2><?=ico('testing')?></div><p class="muted">Thông báo được tạo từ nhật ký đã lưu. Không phải cảnh báo thời gian thực.</p><?php if(!$rows)emptyState('Chưa có thông báo.');foreach($rows as $r):$warn=in_array($r['event'],['LOGIN_FAIL','DENIED','DENIED_RECORD'],true);?><div class="personal-alert <?=$warn?'alert-warn':'alert-info'?>"><div><?=ico($warn?'testing':'shield')?></div><div><strong><?=e(personalLabel($r['event']))?></strong><p class="muted"><?=e($r['ts'])?> UTC · IP <?=e($r['ip']?:'Không có')?></p></div><span class="pill <?=$warn?'warn':'blue'?>"><?=$warn?'Cần chú ý':'Thông tin'?></span></div><?php endforeach;?></section><?php break;
    case 'sharing':
        personalSharesInit();
        $own=q('SELECT id,title FROM records WHERE user_id=? ORDER BY id DESC',[$me['id']])->fetchAll();
        $sent=q('SELECT s.id,r.title,u.email,s.created_at FROM personal_shares s JOIN records r ON r.id=s.record_id JOIN users u ON u.id=s.recipient_id WHERE r.user_id=? ORDER BY s.id DESC',[$me['id']])->fetchAll();
        $received=q("SELECT r.title,r.content,u.fullname,s.created_at FROM personal_shares s JOIN records r ON r.id=s.record_id JOIN users u ON u.id=r.user_id WHERE s.recipient_id=? AND u.status='active' ORDER BY s.id DESC",[$me['id']])->fetchAll();
        ?><section><div class="section-head"><h2>Chia sẻ hồ sơ của tôi</h2><?=ico('records')?></div><p class="muted">Người nhận chỉ được xem, không được sửa, xóa hoặc chia sẻ tiếp. Bạn có thể thu hồi quyền bất cứ lúc nào.</p><?php if(!$own):emptyState('Hãy tạo hồ sơ trong Quản lý dữ liệu trước.');else:echo form('share_add');?><label class="field"><span>Chọn hồ sơ của bạn</span><select name="id" required><?php foreach($own as $r):?><option value="<?=e($r['id'])?>"><?=e($r['title'])?></option><?php endforeach;?></select></label><?php field('recipient','Email người nhận','email');btn('Chia sẻ quyền xem');endif;?></section><section><h2>Đã chia sẻ</h2><?php if(!$sent)emptyState('Chưa chia sẻ hồ sơ nào.');foreach($sent as $r):?><div class="personal-item"><div><strong><?=e($r['title'])?></strong><p class="muted"><?=e($r['email'])?> · Chỉ xem</p></div><?=form('share_remove')?><input type="hidden" name="id" value="<?=e($r['id'])?>"><?php btn('Thu hồi quyền','danger-btn');?></div><?php endforeach;?></section><section><h2>Hồ sơ được chia sẻ với tôi</h2><?php if(!$received)emptyState('Chưa có hồ sơ được chia sẻ.');foreach($received as $r):?><article class="personal-shared"><h3><?=e($r['title'])?> <span class="pill blue">Chỉ xem</span></h3><p class="muted">Người chia sẻ: <?=e($r['fullname'])?></p><p><?=nl2br(e($r['content']))?></p></article><?php endforeach;?></section><?php break;
    case 'safety_tips': ?>
        <section class="personal-banner"><div><span class="pill blue">HƯỚNG DẪN</span><h2>6 thói quen bảo vệ tài khoản</h2><p class="muted">Những việc đơn giản bạn có thể làm mỗi ngày.</p></div><?=ico('shield')?></section><section class="personal-tips"><?php foreach([['01','Dùng mật khẩu riêng','Không dùng lại mật khẩu Gmail hoặc mạng xã hội. Lưu mật khẩu trong trình quản lý mật khẩu.'],['02','Không chia sẻ mật khẩu','Không gửi mật khẩu, mã xác thực hay ảnh chứa mật khẩu cho người khác.'],['03','Kiểm tra lịch sử đăng nhập','Nếu có hoạt động lạ, đổi mật khẩu và thông báo cho quản trị viên.'],['04','Chia sẻ đúng người','Chỉ cấp quyền xem khi cần và thu hồi khi không còn sử dụng.'],['05','Đăng xuất khi dùng xong','Đặc biệt khi sử dụng máy tính chung.'],['06','Báo cáo dấu hiệu bất thường','Dùng chức năng Báo cáo lỗ hổng; không đưa mật khẩu hoặc dữ liệu thật vào báo cáo.']] as [$n,$title,$desc]):?><article><span><?=e($n)?></span><div><h3><?=e($title)?></h3><p class="muted"><?=e($desc)?></p></div></article><?php endforeach;?><div class="personal-actions"><a href="?p=reports">Gửi báo cáo →</a><a href="?p=safety">Kiểm tra tài khoản →</a></div></section><?php break;
    }
}
