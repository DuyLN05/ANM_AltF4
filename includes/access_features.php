<?php
declare(strict_types=1);
if (!defined('SA_WEB_ENTRY')) { http_response_code(403); exit; }
function classificationLabels(): array { return ['private'=>'Riêng tư','internal'=>'Nội bộ','public'=>'Công khai (đã đăng nhập)','restricted'=>'Bảo mật cao']; }
function notifyUser(int $uid,string $message): void {
    q('INSERT INTO notifications(user_id,message) SELECT id,? FROM users WHERE id=?',[$message,$uid]);
}
function grantDuration(bool $allowPermanent=false): int {
    $value=input('duration',10,false);
    if ($allowPermanent && ($value==='' || $value==='0')) return 0;
    if (!in_array($value,['1','24','72','168'],true)) throw new AppError('Thời hạn không hợp lệ.');
    return (int)$value;
}
function saveReadGrant(int $id,int $recipient,int $hours): void {
    $expiry=$hours===0?null:gmdate('Y-m-d H:i:s',time()+3600*$hours);
    q('INSERT INTO personal_shares(record_id,recipient_id,expires_at) VALUES(?,?,?) ON CONFLICT(record_id,recipient_id) DO UPDATE SET expires_at=excluded.expires_at',[$id,$recipient,$expiry]);
}
function handleAccessFeature(string $action): array {
    global $me,$admin,$pdo;
    $uid=(int)$me['id'];
    switch($action) {
        case 'classification':
            $id=postId(); $r=requireRecord($id,'share'); $level=input('classification',20);
            if (!isset(classificationLabels()[$level])) throw new AppError('Phân loại không hợp lệ.');
            if ($level==='restricted') {
                foreach(q('SELECT recipient_id FROM personal_shares WHERE record_id=?',[$id])->fetchAll() as $s) notifyUser((int)$s['recipient_id'],'Quyền chia sẻ hồ sơ #'.$id.' đã kết thúc do thay đổi chính sách.');
                if ($r['assigned_to']!==null) notifyUser((int)$r['assigned_to'],'Phân công hồ sơ #'.$id.' đã được thu hồi.');
                q('DELETE FROM personal_shares WHERE record_id=?',[$id]);
                q('UPDATE records SET assigned_to=NULL WHERE id=?',[$id]);
            }
            q('UPDATE records SET classification=?,updated_at=CURRENT_TIMESTAMP WHERE id=?',[$level,$id]);
            audit('CLASSIFICATION_CHANGED',['record_id'=>$id,'from'=>$r['classification'],'to'=>$level]);
            return [['record',['id'=>$id]],'Đã cập nhật phân loại và chính sách truy cập.'];
        case 'request_add':
            $id=postId('record_id'); $reason=input('reason',1200); $hours=grantDuration();
            // Accept IDs supplied by requester without disclosing whether a record exists.
            if ((int)q("SELECT COUNT(*) FROM access_requests WHERE requester_id=? AND (status='pending' OR created_at>datetime('now','-1 day'))",[$uid])->fetchColumn()>=30) throw new AppError('Đã đạt giới hạn yêu cầu. Hủy yêu cầu cũ hoặc thử lại sau.');
            $insert=q('INSERT OR IGNORE INTO access_requests(requested_record_id,requester_id,reason,duration_hours) VALUES(?,?,?,?)',[$id,$uid,$reason,$hours]);
            if ($insert->rowCount()>0) { $owner=q('SELECT user_id FROM records WHERE id=? AND user_id<>?',[$id,$uid])->fetchColumn(); if ($owner!==false) notifyUser((int)$owner,'Có yêu cầu cấp quyền cho hồ sơ #'.$id.'. Mở mục Yêu cầu cấp quyền để xử lý.'); }
            audit('ACCESS_REQUEST_SENT',['record_id'=>$id]);
            return [['requests'],'Đã ghi nhận yêu cầu. Hệ thống không xác nhận sự tồn tại của hồ sơ khi chưa có quyền.'];
        case 'request_cancel':
            $id=postId();
            if (!q("SELECT 1 FROM access_requests WHERE id=? AND requester_id=? AND status='pending'",[$id,$uid])->fetchColumn()) rejectAccess('request_cancel');
            q("UPDATE access_requests SET status='cancelled',decided_at=CURRENT_TIMESTAMP WHERE id=?",[$id]);
            return [['requests'],'Đã hủy yêu cầu.'];
        case 'request_decide':
            $id=postId(); $decision=input('decision',10);
            if (!in_array($decision,['approved','denied'],true)) throw new AppError('Quyết định không hợp lệ.');
            $req=q("SELECT * FROM access_requests WHERE id=? AND status='pending'",[$id])->fetch();
            if (!$req) rejectAccess('request_decide');
            $r=requireRecord((int)$req['requested_record_id'],'share');
            if ((int)$req['requester_id']===$uid) rejectAccess('request_self_approve');
            if ($decision==='approved') {
                if ($r['classification']==='restricted'||$r['owner_status']!=='active'||(int)$r['user_id']===(int)$req['requester_id']||!q("SELECT 1 FROM users WHERE id=? AND status='active'",[$req['requester_id']])->fetchColumn()) throw new AppError('Không thể cấp quyền theo chính sách hiện tại.');
                saveReadGrant((int)$r['id'],(int)$req['requester_id'],(int)$req['duration_hours']);
            }
            q('UPDATE access_requests SET status=?,decided_at=CURRENT_TIMESTAMP,decided_by=? WHERE id=?',[$decision,$uid,$id]);
            notifyUser((int)$req['requester_id'],$decision==='approved'?'Yêu cầu #'.$id.' được duyệt: quyền xem hồ sơ #'.$r['id'].' trong '.$req['duration_hours'].' giờ.':'Yêu cầu #'.$id.' đã bị từ chối.');
            audit('ACCESS_REQUEST_DECIDED',['request_id'=>$id,'record_id'=>(int)$r['id'],'decision'=>$decision]);
            return [['requests'],'Đã xử lý yêu cầu.'];
        case 'notifications_read':
            q('UPDATE notifications SET read_at=CURRENT_TIMESTAMP WHERE user_id=? AND read_at IS NULL',[$uid]);
            return [['notifications'],'Đã đánh dấu tất cả thông báo là đã đọc.'];
        case 'attachment_add':
            $id=postId(); requireRecord($id,'edit');
            $f=$_FILES['document']??null;
            if (!is_array($f)||($f['error']??null)!==UPLOAD_ERR_OK||!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name'])||!is_string($f['name']??null)) throw new AppError('Chọn tệp hợp lệ (tối đa 2 MB).');
            $size=filesize($f['tmp_name']); $name=basename(str_replace('\\','/',$f['name']));
            if (!$size||$size>2097152||$name===''||strlen($name)>180||preg_match('/[\x00-\x1F\x7F]/',$name)||!preg_match('//u',$name)) throw new AppError('Tệp hoặc tên tệp không hợp lệ.');
            $types=['pdf'=>'application/pdf','txt'=>'text/plain','png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg'];
            $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
            $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
            if (!isset($types[$ext])||$types[$ext]!==$mime) throw new AppError('Chỉ chấp nhận PDF, TXT, PNG, JPEG đúng định dạng.');
            if ((int)q('SELECT COUNT(*) FROM attachments WHERE record_id=?',[$id])->fetchColumn()>=10) throw new AppError('Mỗi hồ sơ tối đa 10 tài liệu.');
            $bytes=file_get_contents($f['tmp_name']); if ($bytes===false||strlen($bytes)!==$size) throw new AppError('Không đọc được tài liệu.');
            $stmt=$pdo->prepare('INSERT INTO attachments(record_id,uploaded_by,filename,mime,bytes,data) VALUES(?,?,?,?,?,?)');
            $stmt->bindValue(1,$id,PDO::PARAM_INT);$stmt->bindValue(2,$uid,PDO::PARAM_INT);$stmt->bindValue(3,$name);$stmt->bindValue(4,$mime);$stmt->bindValue(5,$size,PDO::PARAM_INT);$stmt->bindValue(6,$bytes,PDO::PARAM_LOB);$stmt->execute();
            audit('ATTACHMENT_ADDED',['record_id'=>$id,'attachment_id'=>(int)$pdo->lastInsertId()]);
            return [['record',['id'=>$id]],'Đã tải tài liệu lên.'];
        case 'attachment_remove':
            $id=postId(); requireRecord($id,'edit'); $aid=postId('attachment_id');
            if (!q('SELECT 1 FROM attachments WHERE id=? AND record_id=?',[$aid,$id])->fetchColumn()) rejectAccess('attachment_remove');
            q('DELETE FROM attachments WHERE id=? AND record_id=?',[$aid,$id]);audit('ATTACHMENT_REMOVED',['record_id'=>$id,'attachment_id'=>$aid]);
            return [['record',['id'=>$id]],'Đã xóa tài liệu.'];
    }
    rejectAccess('unknown_feature');
}
function serveAttachment(): void {
    global $pdo;
    $raw=$_GET['id']??null;
    $id=is_string($raw)?filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):false;
    if (!$id) rejectAccess('attachment_download');
    $pdo->beginTransaction();
    $meta=q('SELECT record_id,filename,mime,bytes FROM attachments WHERE id=?',[$id])->fetch();
    if (!$meta) rejectAccess('attachment_download');
    requireRecord((int)$meta['record_id'],'read');
    $data=q('SELECT data FROM attachments WHERE id=?',[$id])->fetchColumn();
    if (!is_string($data)) throw new AppError('Không đọc được tài liệu.',500);
    $pdo->commit();
    audit('ATTACHMENT_DOWNLOADED',['record_id'=>(int)$meta['record_id'],'attachment_id'=>$id]);
    header('Content-Type: application/octet-stream');
    header("Content-Disposition: attachment; filename=\"document\"; filename*=UTF-8''".rawurlencode($meta['filename']));
    header('Content-Length: '.strlen($data));
    if ($_SERVER['REQUEST_METHOD']!=='HEAD') echo $data;
    exit;
}
