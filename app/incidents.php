<?php
declare(strict_types=1);

// Codes are stored on the ticket. Keep them stable when updating the labels.
const INCIDENT_GROUPS = [
    'it' => ['name'=>'Tin học', 'tasks'=>[
        'computer'=>'Máy tính không khởi động',
        'network'=>'Mất kết nối mạng hoặc Wi-Fi',
        'software'=>'Phần mềm học tập bị lỗi',
        'printer'=>'Máy in không hoạt động',
    ]],
    'equipment' => ['name'=>'Thiết bị dạy học', 'tasks'=>[
        'projector'=>'Máy chiếu không lên hình',
        'display'=>'Màn hình hoặc tivi bị lỗi',
        'audio'=>'Loa hoặc micro mất tiếng',
        'board'=>'Bảng tương tác không nhận bút',
    ]],
    'electricity' => ['name'=>'Điện', 'tasks'=>[
        'power'=>'Phòng bị mất điện',
        'light'=>'Đèn hỏng hoặc nhấp nháy',
        'socket'=>'Ổ cắm hoặc công tắc bị hỏng',
        'fan'=>'Quạt không hoạt động',
    ]],
    'facilities' => ['name'=>'Cơ sở vật chất', 'tasks'=>[
        'furniture'=>'Bàn ghế bị hỏng',
        'door'=>'Cửa hoặc khóa bị kẹt',
        'water'=>'Rò rỉ nước hoặc tắc đường ống',
        'ac'=>'Điều hòa không làm mát',
    ]],
];

function selectedGroups(array $tasks): array
{
    $groups = [];
    $codes = array_flip($tasks);
    foreach (INCIDENT_GROUPS as $key=>$group) {
        $selected = array_intersect_key($group['tasks'],$codes);
        if ($selected) $groups[$key] = $selected;
    }
    return $groups;
}

function incidentInput(array $input): array
{
    $location = is_string($input['location']??null) ? trim($input['location']) : '';
    if (!preg_match('/\S/u',$location) || mb_strlen($location)>120) {
        throw new HttpFault('Hãy nhập phòng hoặc khu vực xảy ra sự cố, tối đa 120 ký tự.',422);
    }
    $tasks = $input['tasks']??null;
    $catalog = array_merge(...array_column(INCIDENT_GROUPS,'tasks'));
    if (!is_array($tasks) || !array_is_list($tasks) || !$tasks || count($tasks)>count($catalog)) {
        throw new HttpFault('Hãy chọn ít nhất một sự cố trong danh sách.',422);
    }
    $selected = [];
    foreach ($tasks as $code) {
        if (!is_string($code) || !isset($catalog[$code]) || isset($selected[$code])) {
            throw new HttpFault('Danh sách sự cố có mục không hợp lệ hoặc bị lặp.',422);
        }
        $selected[$code] = true;
    }
    $body = $input['body']??'';
    // Browsers encode each textarea newline as CRLF when posting a form.
    if (is_string($body)) $body = str_replace(["\r\n","\r"],"\n",$body);
    if (!is_string($body) || !mb_check_encoding($body,'UTF-8') || mb_strlen($body)>4000) {
        throw new HttpFault('Ghi chú chỉ được chứa tối đa 4.000 ký tự.',422);
    }
    $subject = $catalog[$tasks[0]];
    if (count($tasks)>1) $subject .= ' và '.(count($tasks)-1).' sự cố khác';
    return ['location'=>$location,'tasks'=>$tasks,'subject'=>$subject,'body'=>trim($body)];
}
