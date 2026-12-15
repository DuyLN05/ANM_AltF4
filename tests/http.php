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
    $edit=['op'=>'edit','id'=>$id,'subject'=>'Bản nháp của An','body'=>'Đề nghị <bổ sung> & xác nhận'];
    [$status,$html]=$an->request('',['csrf'=>$an->token]+$edit,true);
    $logged=query($db,"SELECT outcome FROM events WHERE actor_id=? AND ticket_id=? AND operation='edit' ORDER BY id DESC LIMIT 1",
        [$actors['an']['id'],$id])->fetchColumn();
    $add('An lưu từ biểu mẫu mở trước khi giao phiếu',403,$status,
        $readRow()===$assigned && (int)$logged===403 && str_contains($html,'Thay đổi chưa được lưu')
        && str_contains($html,'Xem bản nháp') && str_contains($html,'Đề nghị &lt;bổ sung&gt; &amp; xác nhận')
        && str_contains($html,$record['body']) && !str_contains($html,'data-open="editor"'),
        'Có bản nháp, phiếu giữ nguyên, nhật ký ghi 403');
    [$status,$html]=$an->request('',['csrf'=>$an->token,'op'=>'delete','id'=>$id],true);
    $add('An xác nhận xóa sau khi phân công',403,$status,
        $readRow()===$assigned && str_contains($html,'Không thể xóa phiếu') && !str_contains($html,'Xem bản nháp'),
        'Giữ phiếu và giải thích lý do');
    [$status,$html]=$clients['binh']->request('',['csrf'=>$clients['binh']->token]+$edit,true);
    $add('Bình sửa phiếu đã phân công của An',403,$status,
        $readRow()===$assigned && str_contains($html,'Truy cập bị từ chối') && !str_contains($html,'ticket-access')
        && !str_contains($html,$record['body']) && !str_contains($html,$record['subject']) && !str_contains($html,$edit['subject'])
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
