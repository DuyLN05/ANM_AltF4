<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__.'/../app/database.php';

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
        ['an',true,'Cài đặt máy in tầng 3','Máy tính của tôi chưa kết nối được với máy in ở phòng họp.','Đã cài trình điều khiển và xác nhận bản in thử thành công.'],
        ['binh',true,'Cập nhật thông tin liên hệ','Tôi muốn cập nhật số điện thoại trong danh bạ nội bộ.','Đã gửi biểu mẫu cập nhật qua hộp thư nội bộ.'],
        ['an',true,'Hỗ trợ kết nối Wi-Fi','Laptop không tự kết nối lại Wi-Fi khi chuyển phòng họp.',null],
        ['binh',true,'Đồng bộ lịch làm việc','Các cuộc họp tuần này chưa hiển thị trên điện thoại của tôi.',null],
        ['binh',false,'Cấp lại thẻ thư viện','Thẻ của tôi bị mờ mã vạch. Tôi cần mang giấy tờ gì để đổi thẻ?',null],
        ['an',false,'Đăng ký phòng họp trực tuyến','Tôi cần sử dụng phòng họp trực tuyến cho buổi thảo luận nhóm vào thứ sáu.',null],
    ];
    foreach ($rows as $i => [$owner,$assigned,$subject,$body,$answer]) {
        $time = date('Y-m-d H:i:s',time()-(6-$i)*3600);
        query($db, 'INSERT INTO tickets(owner_id,agent_id,subject,body,answer,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',
            [$ids[$owner],$assigned ? $ids['staff'] : null,$subject,$body,$answer,$time,$time]);
    }
    $db->commit();
    return $accounts;
}
