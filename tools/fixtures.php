<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__.'/../app/database.php';
require_once __DIR__.'/../app/tickets.php';

function installerConfig(): array
{
    return [
        'port' => (int)(getenv('ANM_PORT') ?: 3306),
        'user' => getenv('ANM_USER') ?: 'root',
        'password' => getenv('ANM_PASSWORD') !== false ? getenv('ANM_PASSWORD') : '',
    ];
}

function createSchema(PDO $db): void
{
    $db->exec(file_get_contents(__DIR__.'/../app/schema.sql'));
    // CREATE TABLE IF NOT EXISTS leaves earlier installations unchanged.
    $columns = $db->query('SHOW COLUMNS FROM tickets')->fetchAll(PDO::FETCH_COLUMN);
    $changes = [];
    if (!in_array('location',$columns,true)) $changes[] = 'ADD COLUMN location VARCHAR(120) NULL AFTER subject';
    if (!in_array('tasks',$columns,true)) $changes[] = 'ADD COLUMN tasks JSON NULL AFTER location';
    if ($changes) $db->exec('ALTER TABLE tickets '.implode(', ',$changes));
}

function seed(PDO $db): array
{
    $people = [
        'admin' => ['Lê Chí Toàn', 'admin'],
        'staff' => ['Lê Nhật Duy', 'staff'],
        'an' => ['Nguyễn Minh An', 'user'],
        'binh' => ['Phạm Gia Bình', 'user'],
    ];
    $db->beginTransaction();
    $ids = $accounts = [];
    foreach ($people as $code => [$name,$role]) {
        $email = $code.'@anm.test';
        $password = bin2hex(random_bytes(9));
        query($db, 'INSERT INTO accounts (email, display_name, role, password_hash) VALUES (?,?,?,?)',
            [$email, $name, $role, password_hash($password, PASSWORD_DEFAULT)]);
        $ids[$code] = (int)$db->lastInsertId();
        $accounts[$code] = compact('email','password');
    }

    $rows = [
        ['an',true,'Thư viện',['printer'],'Máy in báo lỗi khi in tài liệu ôn tập.','Đã cài lại trình điều khiển và in thử thành công.'],
        ['binh',true,'Phòng A203',['light'],'Hai đèn phía cuối lớp không sáng.','Đã thay hai bóng đèn.'],
        ['an',true,'Phòng Tin học 1',['network','software'],'Máy số 5 và 6 mất mạng, phần mềm học tập không mở được.',null],
        ['binh',true,'Phòng B102',['furniture','door'],'Cửa sổ cạnh bàn giáo viên bị kẹt, một ghế bị gãy chân.',null],
        ['binh',false,'Phòng A105',['fan'],'',null],
        ['an',false,'Phòng đa năng',['projector','audio'],'Máy chiếu và loa không hoạt động từ tiết đầu tiên.',null],
    ];
    foreach ($rows as $i => [$owner,$assigned,$location,$tasks,$body,$answer]) {
        $report = incidentInput(compact('location','tasks','body'));
        $time = date('Y-m-d H:i:s',time()-(6-$i)*3600);
        query($db, 'INSERT INTO tickets(owner_id,agent_id,subject,location,tasks,body,answer,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)',
            [$ids[$owner],$assigned ? $ids['staff'] : null,$report['subject'],$location,json_encode($tasks,JSON_THROW_ON_ERROR),$body,$answer,$time,$time]);
    }
    $db->commit();
    return $accounts;
}
