<?php
declare(strict_types=1);
ini_set('display_errors','0');
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'; object-src 'none'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'],true) ||
    !preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:[0-9]+)?$/iD',$_SERVER['HTTP_HOST']??'')) {
    http_response_code(403);
    exit('Chỉ dùng bản thực hành trên localhost.');
}
require __DIR__.'/app/database.php';
require __DIR__.'/app/tickets.php';
require __DIR__.'/app/scenarios.php';
require __DIR__.'/app/ui.php';

function sendJson(int $status, array $result): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    exit;
}

function go(string $page, string $message=''): never
{
    if ($message !== '') $_SESSION['notice']=$message;
    header('Location: ./'.$page,true,303);
    exit;
}

// A previously open form may be stale. Never use the old page as proof of access.
function staleTicketPage(PDO $db, array $actor, string $op, array $input): ?array
{
    $id=ticketId($input['id']??null);
    if (!$id) return null;
    if ($actor['role']==='staff' && in_array($op,['view','resolve'],true) && isset($_SESSION['staffViews'][$id])) {
        // A duplicate reply may have failed while the employee still has read access.
        if ($op==='resolve' && findTicket($db,$actor,'view',$id)) return null;
        return ['tickets',['tickets'=>ticketList($db,$actor)],$op];
    }
    $ownerWrite=$actor['role']==='user' && in_array($op,['edit','delete'],true);
    $assignment=$actor['role']==='admin' && $op==='assign';
    if (!$ownerWrite && !$assignment) return null;
    $current=findTicket($db,$actor,'view',$id);
    if (!$current) return null;
    if ($ownerWrite && ($current['owner_id']!==$actor['id'] || ticketState($current)==='new')) return null;
    if ($assignment && ticketState($current)!=='done') return null;
    $action=$assignment && ($input['agent_id']??null)==='0' ? 'revoke' : $op;
    return ['ticket',['ticket'=>$current],$action];
}

$api = ($_SERVER['HTTP_ACCEPT']??'')==='application/json';
$method = $_SERVER['REQUEST_METHOD'];
$post = $method==='POST';
$me = null;
$data = [];
$error = '';
$notice = '';
$blockedAction = null;
$page = 'login';
$op = '';
try {
    $file=__DIR__.'/private/local.php';
    if (!defined('ANM_TEST_CONFIG') && !is_file($file)) {
        throw new HttpFault('Hãy bật MySQL và chạy CAI_DAT.bat trong thư mục dự án.',503);
    }
    $settings = defined('ANM_TEST_CONFIG') ? ANM_TEST_CONFIG : require $file;
    $db = database($settings);
    session_name('ANM15SID');
    ini_set('session.use_strict_mode','1');
    session_set_cookie_params(['path'=>rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'])),'/').'/',
        'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off','httponly'=>true,'samesite'=>'Strict']);
    if (!session_start()) throw new HttpFault('PHP không tạo được phiên. Kiểm tra thư mục lưu phiên trên máy chủ.',503);
    if (isset($_SESSION['uid']) && time()-($_SESSION['last']??0)>1800) {
        $_SESSION=[];
        session_regenerate_id(true);
    }
    $_SESSION['last']=time();
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    $notice=$_SESSION['notice']??'';
    unset($_SESSION['notice']);
    $queueError=$_SESSION['queue_error']??'';
    unset($_SESSION['queue_error']);
    if (isset($_SESSION['uid'])) {
        $me = query($db,'SELECT id,display_name,role,email FROM accounts WHERE id=?',[$_SESSION['uid']])->fetch() ?: null;
    }
    if (!in_array($method,['GET','POST','HEAD'],true)) throw new HttpFault('Phương thức không được hỗ trợ.',405);
    if ($post) {
        $op = is_string($_POST['op']??null) ? $_POST['op'] : '';
        if (!is_string($_POST['csrf']??null) || !hash_equals($_SESSION['csrf'],$_POST['csrf'])) {
            throw new HttpFault('Biểu mẫu đã hết hạn. Hãy tải lại trang.',403);
        }
        if ($op==='logout') {
            $_SESSION=[];
            session_destroy();
            if ($api) sendJson(200,['logged_out'=>true]);
            go('');
        }
        if (!$me && $op==='login') {
            $email=trim(is_string($_POST['email']??null)?$_POST['email']:'');
            $password=is_string($_POST['password']??null)?$_POST['password']:'';
            $account=query($db,'SELECT id,password_hash FROM accounts WHERE email=?',[$email])->fetch();
            if (!$account || strlen($password)>72 || !password_verify($password,$account['password_hash'])) {
                throw new HttpFault('Email hoặc mật khẩu chưa đúng.',401);
            }
            session_regenerate_id(true);
            $_SESSION=['uid'=>$account['id'],'last'=>time(),'csrf'=>bin2hex(random_bytes(32))];
            if ($api) sendJson(200,['csrf'=>$_SESSION['csrf']]);
            go('');
        }
    }
    if (!$me) {
        if ($post || isset($_GET['page'])) throw new HttpFault('Hãy đăng nhập để tiếp tục.',401);
        if ($api) sendJson(200,['csrf'=>$_SESSION['csrf']]);
    } else {
        $page = $_GET['page']??'home';
        if (!is_string($page) || !isset(PAGES[$page])) throw new HttpFault('Trang không tồn tại.',404);
        if ($post && $op==='checks') {
            requireGrant($me,'checks');
            $report = runInternal($db);
            $_SESSION['report']=$report;
            recordEvent($db,$me,'checks',[],200);
            if ($api) sendJson(200,$report);
            go('?page=checks','Đã chạy kiểm thử và hoàn tác dữ liệu thử.');
        }
        if (!$post && in_array($page,['checks','export'],true)) {
            requireGrant($me,$page);
            $saved=__DIR__.'/docs/http-results.json';
            $report = ($_GET['source']??'')==='http' || !isset($_SESSION['report'])
                ? (is_file($saved) ? json_decode(file_get_contents($saved),true,512,JSON_THROW_ON_ERROR) : null)
                : $_SESSION['report'];
            if ($page==='export') {
                if (!$report) throw new HttpFault('Chưa có kết quả để xuất.',404);
                recordEvent($db,$me,'export',[],200);
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="kiem-chung-'.date('Ymd-His').'.csv"');
                writeReportCsv(fopen('php://output','wb'),$report);
                exit;
            }
            if ($api) sendJson(200,$report??[]);
        } else {
            if ($post && !in_array($op,['create','edit','assign','delete','resolve'],true)) {
                throw new HttpFault('Thao tác không hợp lệ.',400);
            }
            if (!$post) $op=match($page) {
                'home','tickets'=>'list','ticket'=>'view','audit'=>'audit',default=>'',
            };
            if ($op!=='') {
                $db->beginTransaction();
                [$status,$data] = dispatch($db,$me,$op,$post ? $_POST : $_GET);
                $db->commit();
                if ($api) sendJson($status,$data);
                if ($post && $op==='assign' && $me['role']==='admin' && isset($_POST['from_queue'])
                    && in_array($status,[200,409],true)) {
                    $archive = $_POST['from_queue']==='legacy' ? 1 : 0;
                    if ($status===409) {
                        $_SESSION['queue_error']=$data['error'];
                        go('?page=home&archive='.$archive);
                    }
                    go('?page=home&archive='.$archive,'Đã phân công phiếu '.refCode($data['id']).'.');
                }
                if ($status!==200) {
                    $recovery=$status===403 && $method!=='HEAD'
                        ? staleTicketPage($db,$me,$op,$post ? $_POST : $_GET) : null;
                    if (!$recovery) throw new HttpFault($data['error'],$status);
                    http_response_code(403);
                    [$page,$data,$blockedAction]=$recovery;
                } elseif ($post) {
                    $message=match($op) {
                        'create'=>'Đã gửi phản ánh sự cố.', 'edit'=>'Đã cập nhật phản ánh.', 'delete'=>'Đã xóa phiếu.',
                        'assign'=>$_POST['agent_id']==='0' ? 'Đã thu hồi phân công. Phiếu trở về trạng thái chờ tiếp nhận.' : 'Đã phân công xử lý.',
                        'resolve'=>'Đã gửi trả lời cho chủ phiếu.',
                    };
                    go($op==='delete'?'?page=tickets':'?page=ticket&id='.$data['id'],$message);
                } elseif ($op==='view' && $method==='HEAD') {
                    header('X-Ticket-State: '.ticketState($data['ticket']));
                    exit;
                } elseif ($op==='view' && $me['role']==='staff') {
                    // Remember only recently viewed IDs to distinguish a lost assignment from an unknown ticket.
                    $id=$data['ticket']['id'];
                    unset($_SESSION['staffViews'][$id]);
                    $_SESSION['staffViews'][$id]=true;
                    $_SESSION['staffViews']=array_slice($_SESSION['staffViews'],-32,null,true);
                } elseif ($me['role']==='admin' && in_array($op,['view','list'],true)) {
                    if ($page==='home') $error=$queueError;
                    $agents=$db->query("SELECT id,display_name FROM accounts WHERE role='staff' ORDER BY display_name")->fetchAll();
                }
            }
        }
    }
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    if ($e instanceof HttpFault) {
        $status=$e->getCode();
        $error=$e->getMessage();
        // Ticket operations are logged inside dispatch. Include denied admin-only routes too.
        if ($status===403 && $me && in_array($post?$op:$page,['checks','export'],true)) {
            try {
                recordEvent($db,$me,$post?$op:$page,[],403);
            } catch (Throwable $logError) {
                error_log('ANM15 audit: '.$logError->getMessage());
            }
        }
    } else {
        error_log('ANM15: '.$e->getMessage());
        $status=500;
        $error='Không thể thực hiện yêu cầu. Hãy kiểm tra MySQL và nhật ký PHP.';
    }
    if ($api) sendJson($status,['error'=>$error]);
    http_response_code($status);
    $page=($me || $status>=500) ? 'error' : 'login';
    $data=[];
}
require __DIR__.'/app/layout.php';
