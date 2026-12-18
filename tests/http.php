<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/../tools/fixtures.php';
require __DIR__.'/../app/scenarios.php';

final class LocalClient
{
    private CurlHandle $curl;
    public string $token = '';

    public function __construct(private string $base)
    {
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [
            CURLOPT_COOKIEFILE=>'', CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>8,
            CURLOPT_PROXY=>'', CURLOPT_FOLLOWLOCATION=>false,
        ]);
    }

    public function request(string $path='', ?array $form=null, bool $html=false): array
    {
        curl_setopt($this->curl,CURLOPT_URL,$this->base.$path);
        curl_setopt($this->curl,CURLOPT_HTTPHEADER,[$html?'Accept: text/html':'Accept: application/json']);
        if ($form===null) {
            curl_setopt($this->curl,CURLOPT_HTTPGET,true);
        } else {
            curl_setopt($this->curl,CURLOPT_POSTFIELDS,http_build_query($form));
        }
        $raw = curl_exec($this->curl);
        if ($raw===false) throw new RuntimeException(curl_error($this->curl));
        $status = curl_getinfo($this->curl,CURLINFO_HTTP_CODE);
        return [$status,$html?$raw:json_decode($raw,true,512,JSON_THROW_ON_ERROR)];
    }

    public function login(array $sample): void
    {
        [, $guest]=$this->request();
        [$code,$result]=$this->request('', ['op'=>'login','csrf'=>$guest['csrf']]+$sample);
        if ($code!==200 || empty($result['csrf']) || $result['csrf']===$guest['csrf']) {
            throw new RuntimeException('Không tạo được phiên đăng nhập thử.');
        }
        $this->token=$result['csrf'];
    }

    public function send(string $op, array $input): array
    {
        $page = ['list'=>'tickets','view'=>'ticket','audit'=>'audit'][$op]??null;
        if ($page) return $this->request('?'.http_build_query(['page'=>$page]+$input));
        return $this->request('', ['csrf'=>$this->token,'op'=>$op]+$input);
    }

    public function ticketStateHeader(string $path): ?string
    {
        curl_setopt_array($this->curl, [
            CURLOPT_URL=>$this->base.$path, CURLOPT_NOBODY=>true,
            CURLOPT_HEADER=>true, CURLOPT_HTTPHEADER=>['Accept: text/html'],
        ]);
        $headers=curl_exec($this->curl);
        curl_setopt_array($this->curl,[CURLOPT_HEADER=>false,CURLOPT_NOBODY=>false]);
        return is_string($headers) && preg_match('/^X-Ticket-State: (\w+)/mi',$headers,$m) ? $m[1] : null;
    }
}

function httpChecks(PDO $db, string $base, array $samples): array
{
    $actors=sampleActors($db);
    foreach ($samples as $name=>$sample) {
        $clients[$name]=new LocalClient($base);
        $clients[$name]->login($sample);
    }
    $cases=scenarios($db,$actors,fn($who,$op,$data)=>$clients[$who]->send($op,$data));
    $add=function(string $label,int $expected,int $actual,bool $ok,string $proof) use (&$cases) {
        $cases[]=['group'=>'KB5','label'=>$label,'expected'=>$expected,'actual'=>$actual,
            'pass'=>$ok && $expected===$actual,'proof'=>$ok?$proof:'Sai điều kiện đối chiếu'];
    };
    $an=$clients['an'];
    $admin=$clients['admin'];
    $record=query($db,'SELECT * FROM tickets WHERE owner_id=? AND agent_id IS NULL ORDER BY id LIMIT 1',[$actors['an']['id']])->fetch();
    $id=$record['id'];
    $path='?page=ticket&id=PH-'.str_pad((string)$id,4,'0',STR_PAD_LEFT);
    $reports=$db->query('SELECT * FROM tickets ORDER BY id')->fetchAll();
    $valid=['location'=>'Phòng thí nghiệm','tasks'=>['network','socket','water']];
    foreach ([
        'Phiếu chỉ có tiêu đề và nội dung'=>['subject'=>'Hỗ trợ','body'=>'Nội dung'],
        'Thiếu danh sách sự cố'=>['location'=>'Phòng A'],
        'Địa điểm chỉ có khoảng trắng'=>['location'=>'   ']+$valid,
        'Địa điểm quá dài'=>['location'=>str_repeat('Đ',121)]+$valid,
        'Mã sự cố ngoài danh mục'=>['tasks'=>['power','unknown']]+$valid,
        'Mã sự cố lặp lại'=>['tasks'=>['fan','fan']]+$valid,
        'Danh sách sự cố sai cấu trúc'=>['tasks'=>[['fan']]]+$valid,
        'Ghi chú sai cấu trúc'=>['body'=>['text']]+$valid,
        'Ghi chú dài hơn 4.000 ký tự'=>['body'=>str_repeat('Đ',4001)]+$valid,
    ] as $label=>$form) {
        [$status,$json]=$an->send('create',$form);
        $add($label,422,$status,isset($json['error']) && $reports===$db->query('SELECT * FROM tickets ORDER BY id')->fetchAll(),
            'Không tạo phiếu');
    }
    [$status,$json]=$an->send('edit',['id'=>$id,'location'=>'Phòng B','tasks'=>['other']]);
    $add('Sửa phiếu với mục ngoài danh sách',422,$status,
        $record===query($db,'SELECT * FROM tickets WHERE id=?',[$id])->fetch(),'Phiếu giữ nguyên');
    [$status,$html]=$an->request('?page=tickets',null,true);
    $add('Biểu mẫu phản ánh sự cố của trường',200,$status,
        substr_count($html,'name="tasks[]"')===16 && str_contains($html,'name="location" required')
        && substr_count($html,'role="tab"')===4 && substr_count($html,'role="tabpanel"')===4
        && str_contains($html,'data-clear-tasks') && str_contains($html,'data-note-count')
        && str_contains($html,'Ghi chú thêm') && !str_contains($html,'name="subject"'),'Đủ 4 nhóm, 16 mục và trường địa điểm');
    [$status,$html]=$an->request($path,null,true);
    $add('Mở lại phiếu để chỉnh sửa',200,$status,str_contains($html,'value="projector" checked')
        && str_contains($html,'value="audio" checked') && str_contains($html,'value="Phòng đa năng"')
        && str_contains($html,'aria-controls="tasks-equipment" aria-selected="true"')
        && str_contains($html,'Ghi chú của người gửi'),'Mở đúng nhóm và giữ lựa chọn, địa điểm, ghi chú');
    [$status,$json]=$an->send('create',$valid+['body'=>'   ','subject'=>'Tiêu đề tự nhập']);
    $sampleId=$json['id']??0;
    $created=query($db,'SELECT * FROM tickets WHERE id=?',[$sampleId])->fetch();
    $add('Gửi nhiều nhóm với ghi chú trống',200,$status,$created && $created['body']===''
        && $created['subject']==='Mất kết nối mạng hoặc Wi-Fi và 2 sự cố khác'
        && json_decode($created['tasks'],true)===$valid['tasks'],'Tiêu đề tự động và đủ các mục');
    [$status,$html]=$admin->request('?page=ticket&id='.$sampleId,null,true);
    $add('Quản trị viên đọc phiếu nhiều nhóm',200,$status,str_contains($html,$valid['location'])
        && str_contains($html,'Mất kết nối mạng hoặc Wi-Fi') && str_contains($html,'Ổ cắm hoặc công tắc bị hỏng')
        && str_contains($html,'Rò rỉ nước hoặc tắc đường ống') && !str_contains($html,'Ghi chú của người gửi'),
        'Đủ ba sự cố, không hiện ghi chú rỗng');
    [$status,$html]=$admin->request('?page=tickets&group=electricity',null,true);
    $add('Mở danh sách theo nhóm Điện',200,$status,str_contains($html,'value="electricity" selected')
        && str_contains($html,'data-groups="it electricity facilities"'),'Đúng nhóm lọc và phiếu liên nhóm');
    [$status,$html]=$admin->request('',null,true);
    $add('Mở tổng quan của quản trị viên',200,$status,substr_count($html,'?page=tickets&amp;group=')===4
        && str_contains($html,'Phản ánh theo nhóm sự cố'),'Có liên kết đến bốn nhóm');
    $add('Bảng điều hành ưu tiên phiếu chờ lâu nhất',200,$status,
        str_contains($html,'Bảng điều hành') && str_contains($html,'id="days-7"') && str_contains($html,'id="days-14"')
        && str_contains($html,'data-open="assign-5"') && str_contains($html,'data-open="assign-'.$sampleId.'"')
        && strpos($html,'data-open="assign-5"')<strpos($html,'data-open="assign-'.$sampleId.'"')
        && str_contains($html,'Ổ cắm hoặc công tắc bị hỏng') && str_contains($html,'Rò rỉ nước hoặc tắc đường ống'),
        'Phiếu gửi trước đứng trước, có biểu đồ và chi tiết phân công');
    foreach (['an'=>'Người gửi','staff'=>'Nhân viên'] as $who=>$label) {
        [$status,$otherHome]=$clients[$who]->request('?page=home&archive=1',null,true);
        $add($label.' mở trang chủ',200,$status,!str_contains($otherHome,'Bảng điều hành')
            && !str_contains($otherHome,'name="from_queue"') && !str_contains($otherHome,'data-agent-filter')
            && str_contains($otherHome,'Xin chào'),'Không hiển thị dashboard quản trị');
    }
    $note=str_repeat('Đ',3998)."\nA";
    [$status]=$an->send('edit',['id'=>$sampleId,'body'=>str_replace("\n","\r\n",$note)]+$valid);
    $add('Ghi chú 4.000 ký tự có xuống dòng',200,$status,
        query($db,'SELECT body FROM tickets WHERE id=?',[$sampleId])->fetchColumn()===$note,
        'Lưu đầy đủ và tính mỗi lần xuống dòng là một ký tự');
    $assign=['id'=>$sampleId,'agent_id'=>$actors['staff']['id'],'from_queue'=>'school'];
    $assignee=fn()=>query($db,'SELECT agent_id FROM tickets WHERE id=?',[$sampleId])->fetchColumn();
    [$status]=$clients['staff']->send('assign',$assign);
    $add('Nhân viên gửi biểu mẫu phân công nhanh',403,$status,$assignee()===null,'Phiếu vẫn chờ phân công');
    [$status]=$admin->request('', ['op'=>'assign','csrf'=>$admin->token]+$assign,true);
    $add('Quản trị viên phân công nhanh',303,$status,$assignee()===$actors['staff']['id'],'Đã giao đúng nhân viên');
    [$status,$json]=$admin->send('assign',$assign);
    $add('Phân công nhanh từ danh sách đã cũ',409,$status,$assignee()===$actors['staff']['id']
        && isset($json['error']),'Giữ nguyên người phụ trách');
    [$status,$html]=$admin->request('?page=tickets&state=active&agent='.$actors['staff']['id'],null,true);
    $add('Lọc nhân viên từ bảng điều hành',200,$status,
        str_contains($html,'value="'.$actors['staff']['id'].'" selected') && str_contains($html,'value="active" selected')
        && str_contains($html,'data-agent="'.$actors['staff']['id'].'"'),'Đã chọn đúng nhân viên và trạng thái');
    $admin->send('assign',['id'=>$sampleId,'agent_id'=>0]);
    $an->send('delete',['id'=>$sampleId]);
    query($db,'INSERT INTO tickets(owner_id,subject,body) VALUES(?,?,?)',[$actors['an']['id'],'Phiếu trước nâng cấp','Nội dung cũ']);
    $oldId=(int)$db->lastInsertId();
    [$status,$html]=$an->request('?page=tickets&archive=1',null,true);
    [, $current]=$an->request('?page=tickets',null,true);
    [, $other]=$clients['binh']->request('?page=tickets&archive=1',null,true);
    $add('Phiếu cũ được tách riêng theo quyền',200,$status,str_contains($html,'Phiếu trước nâng cấp')
        && !str_contains($current,'Phiếu trước nâng cấp') && !str_contains($other,'Phiếu trước nâng cấp'),
        'Chỉ chủ phiếu thấy trong danh sách cũ của mình');
    [$status,$oldHome]=$admin->request('?page=home&archive=1',null,true);
    $add('Bảng điều hành lọc riêng phiếu cũ',200,$status,str_contains($oldHome,'Phiếu trước nâng cấp')
        && str_contains($oldHome,'name="from_queue" value="legacy"')
        && !str_contains($oldHome,'Phản ánh theo nhóm sự cố') && !str_contains($oldHome,$record['subject']),
        'Không trộn số liệu theo mẫu trường học');
    $an->send('delete',['id'=>$oldId]);
    $guest=new LocalClient($base);
    [$status,$json]=$guest->request($path);
    $add('Khách chưa đăng nhập mở phiếu',401,$status,isset($json['error']) && count($json)===1,'Chỉ trả lỗi');
    [$status,$html]=$an->request($path,null,true);
    $add('An mở mã phiếu có số 0 phía trước',200,$status,str_contains($html,$record['body']),'HTML có nội dung được phép');
    [$status,$html]=$clients['binh']->request($path,null,true);
    $add('Bình mở cùng mã qua biểu mẫu HTML',403,$status,
        !str_contains($html,$record['body']) && !str_contains($html,$record['subject']) && str_contains($html,'Truy cập bị từ chối'),
        'Không trả tiêu đề hay nội dung');
    [$status,$json]=$an->request('', ['op'=>'delete','id'=>$id]);
    $add('Gửi biểu mẫu thiếu mã CSRF',403,$status,
        $record===query($db,'SELECT * FROM tickets WHERE id=?',[$id])->fetch(),'Phiếu giữ nguyên');
    [$status,$json]=$clients['staff']->request('?page=checks');
    $add('Nhân viên mở trang kiểm thử',403,$status,isset($json['error']) && count($json)===1,'Không cấp báo cáo');
    [$status,$json]=$an->send('checks',[]);
    $add('Người dùng yêu cầu chạy kiểm thử',403,$status,isset($json['error']) && count($json)===1,'Không có kết quả');
    [$status,$json]=$an->request('?page=export');
    $add('Người dùng tải minh chứng',403,$status,isset($json['error']) && count($json)===1,'Không cấp tệp');
    [$status,$json]=$admin->send('assign',['id'=>$id,'agent_id'=>$actors['binh']['id']]);
    $add('Quản trị viên chọn người ngoài nhóm nhân viên',422,$status,
        $record===query($db,'SELECT * FROM tickets WHERE id=?',[$id])->fetch(),'Phiếu giữ nguyên');

    // An opened the form before assignment. Submit it under the same session.
    $beforeState=$an->ticketStateHeader($path);
    $admin->send('assign',['id'=>$id,'agent_id'=>$actors['staff']['id']]);
    $readRow=fn()=>query($db,'SELECT * FROM tickets WHERE id=?',[$id])->fetch();
    $assigned=$readRow();
    $afterState=$an->ticketStateHeader($path);
    [$status,$html]=$an->request($path,null,true);
    $add('An quay lại phiếu vừa được phân công',200,$status,
        $beforeState==='new' && $afterState==='active' && str_contains($html,'Phiếu đã được phân công')
        && !str_contains($html,'data-open="editor"') && !str_contains($html,'data-open="remove"'),
        'Đã chuyển sang chế độ chỉ xem');
    $edit=['op'=>'edit','id'=>$id,'location'=>'Phòng A304','tasks'=>['light','door'],'body'=>'Đề nghị <bổ sung> & xác nhận'];
    [$status,$html]=$an->request('',['csrf'=>$an->token]+$edit,true);
    $logged=query($db,"SELECT outcome FROM events WHERE actor_id=? AND ticket_id=? AND operation='edit' ORDER BY id DESC LIMIT 1",
        [$actors['an']['id'],$id])->fetchColumn();
    $add('An lưu từ biểu mẫu mở trước khi giao phiếu',403,$status,
        $readRow()===$assigned && (int)$logged===403 && str_contains($html,'Thay đổi chưa được lưu')
        && str_contains($html,'Xem bản nháp') && str_contains($html,'Đề nghị &lt;bổ sung&gt; &amp; xác nhận')
        && str_contains($html,$edit['location']) && str_contains($html,'Đèn hỏng hoặc nhấp nháy') && str_contains($html,'Cửa hoặc khóa bị kẹt')
        && str_contains($html,$record['body']) && !str_contains($html,'data-open="editor"'),
        'Có bản nháp, phiếu giữ nguyên, nhật ký ghi 403');
    [$status,$html]=$an->request('',['csrf'=>$an->token,'op'=>'delete','id'=>$id],true);
    $add('An xác nhận xóa sau khi phân công',403,$status,
        $readRow()===$assigned && str_contains($html,'Không thể xóa phiếu') && !str_contains($html,'Xem bản nháp'),
        'Giữ phiếu và giải thích lý do');
    [$status,$html]=$clients['binh']->request('',['csrf'=>$clients['binh']->token]+$edit,true);
    $add('Bình sửa phiếu đã phân công của An',403,$status,
        $readRow()===$assigned && str_contains($html,'Truy cập bị từ chối') && !str_contains($html,'ticket-access')
        && !str_contains($html,$record['body']) && !str_contains($html,$record['location']) && !str_contains($html,$edit['location'])
        && $clients['binh']->ticketStateHeader($path)===null,
        'Không lộ nội dung, trạng thái hoặc bản nháp');
    // Both tabs were open when one actor changed the assignment or answered first.
    $staff=$clients['staff'];
    [$opened,$view]=$staff->request($path,null,true);
    $admin->send('assign',['id'=>$id,'agent_id'=>0]);
    $revoked=$readRow();
    $noState=$staff->ticketStateHeader($path)===null;
    [$status,$html]=$staff->request($path,null,true);
    $add('Duy quay lại phiếu sau khi Toàn thu hồi phân công',403,$status,
        $opened===200 && str_contains($view,'data-watch-ticket') && $noState && $revoked['agent_id']===null
        && str_contains($html,'Phân công đã được thu hồi') && str_contains($html,'data-return-to="?page=tickets"')
        && !str_contains($html,$record['body']) && !str_contains($html,$record['subject']) && !str_contains($html,'name="answer"'),
        'Chỉ thấy thông báo và danh sách được phép xem');
    [$status,$html]=$staff->request('',['csrf'=>$staff->token,'op'=>'resolve','id'=>$id,'answer'=>'Nội dung viết trước khi thu hồi'],true);
    $add('Duy gửi trả lời từ biểu mẫu đã bị thu hồi quyền',403,$status,
        $readRow()===$revoked && str_contains($html,'Câu trả lời chưa được gửi')
        && !str_contains($html,'Nội dung viết trước khi thu hồi') && !str_contains($html,$record['body'])
        && !str_contains($html,$record['subject']),
        'Không lưu câu trả lời, không trả lại nội dung phiếu');
    $admin->send('assign',['id'=>$id,'agent_id'=>$actors['staff']['id']]);
    [$opened,$view]=$admin->request($path,null,true);
    $staff->send('resolve',['id'=>$id,'answer'=>'Đã hỗ trợ xong.']);
    $answered=$readRow();
    [$status,$html]=$admin->request($path,null,true);
    $add('Toàn quay lại phiếu sau khi Duy trả lời',200,$status,
        $opened===200 && str_contains($view,'data-watch-ticket') && str_contains($view,'Thu hồi phân công')
        && $admin->ticketStateHeader($path)==='done' && str_contains($html,'Phiếu đã được trả lời')
        && str_contains($html,'href="#ticket-answer"') && str_contains($html,'id="ticket-answer"')
        && !str_contains($html,'name="agent_id"'),'Hiển thị phản hồi và ẩn biểu mẫu phân công');
    [$status,$html]=$admin->request('',['csrf'=>$admin->token,'op'=>'assign','id'=>$id,'agent_id'=>0],true);
    $logged=query($db,"SELECT outcome FROM events WHERE actor_id=? AND ticket_id=? AND operation='assign' ORDER BY id DESC LIMIT 1",
        [$actors['admin']['id'],$id])->fetchColumn();
    $add('Toàn thu hồi phân công sau khi Duy trả lời',403,$status,
        $readRow()===$answered && (int)$logged===403 && str_contains($html,'Không thể thu hồi phân công')
        && str_contains($html,'Đã hỗ trợ xong.') && str_contains($html,'Xem phản hồi') && str_contains($html,'role="alert"')
        && !str_contains($html,'name="agent_id"') && !str_contains($html,'Truy cập bị từ chối'),
        'Giữ nguyên phiếu và phản hồi, giải thích tại chỗ, nhật ký ghi 403');
    [$status,$html]=$an->request('',['csrf'=>$an->token]+$edit,true);
    $add('An lưu từ biểu mẫu cũ sau khi Duy trả lời',403,$status,
        $readRow()===$answered && str_contains($html,'đã trả lời phiếu') && str_contains($html,'Đã hỗ trợ xong.')
        && str_contains($html,'Xem bản nháp') && !str_contains($html,'data-open="remove"'),
        'Hiện phản hồi và giữ nguyên phiếu');

    $baseline=$db->query('SELECT * FROM tickets ORDER BY id')->fetchAll();
    [$status,$report]=$admin->send('checks',[]);
    $add('Quản trị viên chạy bộ kiểm thử trong giao dịch',200,$status,
        count($report['cases']??[])===29 && !in_array(false,array_column($report['cases'],'pass'),true)
        && $baseline===$db->query('SELECT * FROM tickets ORDER BY id')->fetchAll(),'29 phép kiểm tra đạt, dữ liệu được hoàn tác');
    [$status,$csv]=$admin->request('?page=export',null,true);
    $add('Quản trị viên tải CSV của phiên hiện tại',200,$status,
        str_contains($csv,'KB1') && str_contains($csv,'KB4') && substr_count($csv,"\n")===30,'Có 29 dòng và tiêu đề');
    [$status,$json]=$an->send('logout',[]);
    $add('An đăng xuất',200,$status,($json['logged_out']??false)===true,'Đã kết thúc phiên');
    [$status,$json]=$an->request($path);
    $add('An mở lại phiếu sau đăng xuất',401,$status,isset($json['error']) && count($json)===1,'Không trả dữ liệu');
    return $cases;
}

function runTests(): int
{
    $settings=installerConfig();
    $root=database($settings);
    $suffix=bin2hex(random_bytes(6));
    $name='anm15_test_'.$suffix;
    $username='anm15_t_'.$suffix;
    $login="'$username'@'127.0.0.1'";
    $process=null;
    $userCreated=false;
    $sessions=__DIR__.'/../private/'.$name;
    $root->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    try {
        $root->exec("USE `$name`");
        createSchema($root);
        $samples=seed($root);
        $config=['database'=>$name,'user'=>$username,'password'=>bin2hex(random_bytes(24)),'port'=>$settings['port']];
        $root->exec("CREATE USER $login IDENTIFIED BY '".$config['password']."'");
        $userCreated=true;
        foreach (['accounts'=>'SELECT','tickets'=>'SELECT,INSERT,UPDATE,DELETE','events'=>'SELECT,INSERT'] as $table=>$rights) {
            $root->exec("GRANT $rights ON `$name`.$table TO $login");
        }
        $probe=stream_socket_server('tcp://127.0.0.1:0',$err,$message);
        if (!$probe) throw new RuntimeException($message);
        $address=stream_socket_get_name($probe,false);
        fclose($probe);
        $env=['ANM_HTTP_DB'=>json_encode($config,JSON_THROW_ON_ERROR)];
        foreach (['SYSTEMROOT','PATH','TEMP','TMP','WINDIR'] as $key) {
            if (getenv($key)!==false) $env[$key]=getenv($key);
        }
        $log=__DIR__.'/../private/http-test.log';
        if (!mkdir($sessions,0700)) throw new RuntimeException('Không tạo được thư mục phiên độc lập.');
        $process=proc_open([PHP_BINARY,'-d','session.save_path='.$sessions,'-S',$address,__DIR__.'/router.php'],
            [['pipe','r'],['file',$log,'w'],['file',$log,'a']],$pipes,dirname(__DIR__),$env,['bypass_shell'=>true]);
        if (!is_resource($process)) throw new RuntimeException('Không thể mở máy chủ PHP thử.');
        fclose($pipes[0]);
        for ($i=0;$i<60;$i++) {
            if (!proc_get_status($process)['running']) throw new RuntimeException('Máy chủ thử không hoạt động.');
            $socket=@stream_socket_client('tcp://'.$address,$err,$message,0.1);
            if ($socket) {fclose($socket);break;}
            usleep(50000);
        }
        if (!$socket) throw new RuntimeException('Hết thời gian chờ máy chủ thử.');
        $cases=httpChecks($root,"http://$address/",$samples);
        $report=['mode'=>'HTTP · PHP cục bộ · CSDL thử độc lập','time'=>date(DATE_ATOM),'php'=>PHP_VERSION,
            'mysql'=>$root->getAttribute(PDO::ATTR_SERVER_VERSION),'cases'=>$cases];
        $dir=__DIR__.'/../docs/';
        $out=fopen($dir.'http-results.csv','wb');
        if (!$out) throw new RuntimeException('Không thể ghi CSV.');
        writeReportCsv($out,$report);
        fclose($out);
        if (!file_put_contents($dir.'http-results.json',json_encode($report,
            JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),LOCK_EX)) throw new RuntimeException('Không thể ghi JSON.');
        $failed=0;
        foreach ($cases as $case) {
            if (!$case['pass']) $failed++;
            printf("%s %s | %d/%d | %s\n",$case['pass']?'PASS':'FAIL',$case['group'],$case['expected'],$case['actual'],$case['label']);
        }
        printf("%d/%d đạt. Minh chứng tại docs/http-results.json và docs/http-results.csv\n",count($cases)-$failed,count($cases));
        return $failed>0?1:0;
    } finally {
        if (is_resource($process)) {proc_terminate($process);proc_close($process);}
        if ($userCreated) $root->exec("DROP USER $login");
        $root->exec("DROP DATABASE `$name`");
        if (is_dir($sessions)) {
            foreach (glob($sessions.'/sess_*') as $file) unlink($file);
            rmdir($sessions);
        }
    }
}

try {
    exit(runTests());
} catch (Throwable $e) {
    fwrite(STDERR,'Không hoàn tất kiểm thử. '.$e->getMessage()."\nXem private/http-test.log nếu có.\n");
    exit(2);
}
