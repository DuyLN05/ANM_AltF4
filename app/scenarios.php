<?php
declare(strict_types=1);

const GROUPS = [
    'KB1'=>['Quyền sở hữu','An tạo phiếu. So sánh quyền xem, sửa và xóa của An với Bình trên cùng phiếu.'],
    'KB2'=>['Phân công và thu hồi','So sánh quyền của Duy trước, trong và sau khi Toàn giao phiếu.'],
    'KB3'=>['Giới hạn vai trò','So sánh quyền xem nhật ký và phân công của người dùng, nhân viên và quản trị viên.'],
    'KB4'=>['Khóa phiếu đã trả lời','Kiểm tra quyền ghi trước và sau phản hồi của nhân viên. Đối chiếu nội dung đã lưu.'],
    'KB5'=>['Phản ánh sự cố và kiểm soát HTTP','Kiểm tra dữ liệu sự cố, ghi chú, phân quyền, biểu mẫu và phiên qua máy chủ HTTP cục bộ.'],
];

function sampleActors(PDO $db): array
{
    $actors = [];
    foreach (['an'=>'user','binh'=>'user','staff'=>'staff','admin'=>'admin'] as $name=>$role) {
        $person = query($db,'SELECT id,role FROM accounts WHERE email=? AND role=?',[$name.'@anm.test',$role])->fetch();
        if (!$person) throw new RuntimeException('Thiếu tài khoản mẫu.');
        $actors[$name] = $person;
    }
    return $actors;
}

// Fixed test inputs, independent expectations. Both the HTTP runner and the web runner
// exercise the same scenarios. The browser never supplies an identity or target here.
function scenarios(PDO $db, array $actors, callable $send): array
{
    $cases = [];
    $key = 'KB1';
    $tag = 'Phòng Tin học '.bin2hex(random_bytes(8));
    $draft = ['location'=>$tag,'tasks'=>['network','projector']];
    $modified = ['location'=>'Phòng A203','tasks'=>['fan','light'],'body'=>'Đèn cạnh bảng bị nhấp nháy.'];
    $agent = $actors['staff']['id'];
    $owner = $actors['an']['id'];
    $state = fn(int $id) => query($db,'SELECT * FROM tickets WHERE id=?',[$id])->fetch();
    $run = function(string $label,string $who,string $op,array $input,int $expected,?callable $verify=null)
        use (&$cases,&$key,$send,$state): array {
        $id = $input['id'] ?? 0;
        $before = $id ? $state($id) : null;
        [$actual,$result] = $send($who,$op,$input);
        $detail = [];
        $ok = $actual === $expected;
        if ($expected === 403) {
            $private = isset($result['error']) && count($result)===1;
            $ok = $ok && $private;
            $detail[] = $private ? 'Chỉ trả lỗi' : 'Phản hồi ngoài dự kiến';
            if ($id) {
                $same = $before && $before === $state($id);
                $ok = $ok && $same;
                $detail[] = $same ? 'Phiếu giữ nguyên' : 'Sai trạng thái phiếu';
            }
        }
        if ($verify) {
            [$pass,$proof] = $verify($result);
            $ok = $ok && $pass;
            $detail[] = $pass ? $proof : 'Không khớp kiểm tra bổ sung';
        }
        $cases[] = ['group'=>$key,'label'=>$label,'expected'=>$expected,'actual'=>$actual,
            'proof'=>implode(' · ',$detail),'pass'=>$ok];
        return $result;
    };
    $new = $run('An tạo phiếu, máy chủ xác định chủ sở hữu','an','create',$draft+['owner_id'=>$actors['binh']['id']],200,
        fn($r)=>[($state($r['id']??0)['owner_id']??null)===$owner,'Chủ phiếu là An']);
    $id = $new['id'] ?? 0;
    if (!$id || ($state($id)['location']??null)!==$tag) throw new RuntimeException('Không tạo được phiếu đối chứng.');
    $ref = ['id'=>$id];
    $run('An đọc phiếu nhiều sự cố, không ghi chú','an','view',$ref,200,fn($r)=>[
        ($r['ticket']['body']??null)==='' && ($r['ticket']['tasks']??null)===$draft['tasks']
        && ($r['ticket']['location']??null)===$tag,'Đủ hai mục và địa điểm, ghi chú trống']);
    $run('Bình đọc phiếu của An','binh','view',$ref,403);
    $run('Danh sách của Bình không chứa phiếu của An','binh','list',[],200,
        fn($r)=>[isset($r['tickets']) && !in_array($id,array_column($r['tickets'],'id')),'Đã lọc danh sách']);
    $run('Bình sửa phiếu của An','binh','edit',$ref+$modified,403);
    $run('Bình xóa phiếu của An','binh','delete',$ref,403);
    $run('An sửa phiếu đang chờ','an','edit',$ref+$modified,200,function() use ($state,$id,$modified) {
        $saved=$state($id);
        return [$saved['body']===$modified['body'] && $saved['location']===$modified['location']
            && json_decode($saved['tasks'],true)===$modified['tasks'],'Đã lưu địa điểm, sự cố và ghi chú'];
    });
    $run('An xóa phiếu đang chờ','an','delete',$ref,200,fn()=>[$state($id)===false,'Không còn phiếu']);

    $key='KB2';
    $new = $run('An gửi phiếu mới','an','create',$draft,200,fn($r)=>[isset($r['id']),'Có mã phiếu']);
    $id = $new['id'] ?? 0;
    if (!$id || ($state($id)['location']??null)!==$tag) throw new RuntimeException('Thiếu phiếu đối chứng.');
    $ref=['id'=>$id];
    $grant=$ref+['agent_id'=>$agent];
    $revoke=$ref+['agent_id'=>0];
    $answer=$ref+['answer'=>'Đã khôi phục kết nối mạng và kiểm tra máy chiếu.'];
    $run('Duy đọc khi chưa được giao','staff','view',$ref,403);
    $run('Toàn giao phiếu cho Duy','admin','assign',$grant,200,fn()=>[$state($id)['agent_id']===$agent,'Đã gán đúng nhân viên']);
    $run('Duy đọc phiếu được giao','staff','view',$ref,200,fn($r)=>[($r['ticket']['location']??null)===$tag
        && ($r['ticket']['tasks']??null)===$draft['tasks'],'Đúng địa điểm và các mục cần xử lý']);
    $run('An sửa khi đã có người xử lý','an','edit',$ref+$modified,403);
    $run('Duy xóa phiếu được giao','staff','delete',$ref,403);
    $run('Toàn thu hồi phiếu','admin','assign',$revoke,200,fn()=>[$state($id)['agent_id']===null,'Đã bỏ phân công']);
    $run('Duy mở lại sau thu hồi','staff','view',$ref,403);
    $run('Duy gửi trả lời sau thu hồi','staff','resolve',$answer,403);

    $key='KB3';
    $run('An xem nhật ký hệ thống','an','audit',[],403);
    $run('Duy xem nhật ký hệ thống','staff','audit',[],403);
    $run('Toàn xem nhật ký hệ thống','admin','audit',[],200,
        fn($r)=>[in_array(403,array_column($r['events']??[],'outcome')),'Có sự kiện từ chối']);
    $run('An tự giao phiếu','an','assign',$grant,403);
    $run('Duy tự nhận phiếu','staff','assign',$grant,403);
    $run('Toàn phân công lại cho Duy','admin','assign',$grant,200,fn()=>[$state($id)['agent_id']===$agent,'Đã lưu phân công']);

    $key='KB4';
    $run('An tự trả lời với tư cách nhân viên','an','resolve',$answer,403);
    $run('Duy trả lời lần đầu','staff','resolve',$answer,200,fn()=>[$state($id)['answer']===$answer['answer'],'Đã lưu phản hồi']);
    $run('Duy ghi đè câu trả lời','staff','resolve',$ref+['answer'=>'Ghi đè'],403);
    $run('An xóa phiếu đã trả lời','an','delete',$ref,403);
    $run('Toàn thu hồi phiếu đã trả lời','admin','assign',$revoke,403);
    $run('An xem phản hồi đã lưu','an','view',$ref,200,fn($r)=>[($r['ticket']['answer']??null)===$answer['answer'],'Đúng phản hồi ban đầu']);
    return $cases;
}

function runInternal(PDO $db): array
{
    $actors = sampleActors($db);
    $db->beginTransaction();
    try {
        $cases = scenarios($db,$actors,fn($who,$op,$data)=>dispatch($db,$actors[$who],$op,$data));
    } finally {
        $db->rollBack();
    }
    return ['mode'=>'Nghiệp vụ PHP · giao dịch hoàn tác','time'=>date(DATE_ATOM),'cases'=>$cases];
}

function writeReportCsv($stream, array $report): void
{
    fwrite($stream,"\xEF\xBB\xBF");
    fputcsv($stream,['Thời gian','Môi trường','Kịch bản','Thao tác','Dự kiến','Thực tế','Đối chiếu','Kết quả'],',','"','');
    foreach ($report['cases'] as $c) {
        fputcsv($stream,[$report['time'],$report['mode'],$c['group'],$c['label'],$c['expected'],$c['actual'],
            $c['proof'],$c['pass']?'Đạt':'Không đạt'],',','"','');
    }
}
