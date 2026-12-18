<?php
declare(strict_types=1);
const PAGES = [
    'home'=>'Tổng quan','tickets'=>'Phản ánh sự cố','ticket'=>'Chi tiết phiếu',
    'matrix'=>'Ma trận quyền','checks'=>'Kiểm thử phân quyền','audit'=>'Nhật ký truy cập','export'=>'Xuất minh chứng',
];

function esc(mixed $value): string
{
    return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}

function assetUrl(string $file): string
{
    return 'assets/'.$file.'?v='.hash_file('crc32b',__DIR__.'/../assets/'.$file);
}

function icon(string $name, int $size=20): string
{
    $path = [
        'arrow'=>'M4 12h16m-7-7 7 7-7 7',
        'back'=>'M20 12H4m7-7-7 7 7 7',
        'chevron'=>'m9 6 6 6-6 6',
        'help'=>'M22 12A10 10 0 1 1 2 12a10 10 0 1 1 20 0ZM9 9a3 3 0 0 1 6 0c0 2-3 2-3 4.5M12 17h.01',
        'mail'=>'M5 4h14q3 0 3 3v10q0 3-3 3H5q-3 0-3-3V7q0-3 3-3ZM3 6l9 7 9-7',
        'lock'=>'M6.5 10h11A2.5 2.5 0 0 1 20 12.5v7a2.5 2.5 0 0 1-2.5 2.5h-11A2.5 2.5 0 0 1 4 19.5v-7A2.5 2.5 0 0 1 6.5 10ZM7 10V7a5 5 0 0 1 10 0v3m-5 5v2',
        'eye'=>'M1.5 12Q12-4 22.5 12Q12 28 1.5 12ZM15 12a3 3 0 1 1-6 0 3 3 0 1 1 6 0Z',
        'eyeoff'=>'M3 3l18 18M9 5q8-2 13 7l-3 4M6 6q-3 2-4 6 6 10 15 6m-7-8a3 3 0 0 0 4 4',
        'admin'=>'m12 2 8.5 3.5V12q0 6-8.5 10-8.5-4-8.5-10V5.5ZM8.5 11.5l2.5 2.6L16 9',
        'staff'=>'M5 7h14q3 0 3 3v8q0 3-3 3H5q-3 0-3-3v-8q0-3 3-3ZM8 7V5q0-2 2-2h4q2 0 2 2v2M2 12q10 4 20 0m-10 1v3',
        'user'=>'M16 7a4 4 0 1 1-8 0 4 4 0 1 1 8 0ZM4.5 21a7.5 6.5 0 0 1 15 0',
        'users'=>'M14 7a4 4 0 1 1-8 0 4 4 0 1 1 8 0ZM2.5 21a7.5 6.5 0 0 1 15 0M17 4q5 3 0 7m1 4q4 1 4 6',
        'home'=>'M3 3h7v7H3zm11 0h7v7h-7zM3 14h7v7H3zm11 0h7v7h-7z',
        'refresh'=>'M20 10A8.5 8.5 0 0 0 5 6L3 9m0-6v6h6m-5 5a8.5 8.5 0 0 0 15 4l2-3m0 6v-6h-6',
        'archive'=>'M3 4h18v5H3zM5 9v11h14V9m-9 4h4',
        'assign'=>'M14 20v-2a5 5 0 0 0-5-5H7a5 5 0 0 0-5 5v2M12 7a4 4 0 1 1-8 0 4 4 0 1 1 8 0ZM19 8v6m-3-3h6',
        'calendar'=>'M5 5h14q2 0 2 2v12q0 2-2 2H5q-2 0-2-2V7q0-2 2-2ZM7 3v4m10-4v4M3 11h18',
        'tickets'=>'M5 2h10l5 5v15H5zM14 2v6h6M9 12h7m-7 4h5',
        'it'=>'M4 3h16q2 0 2 2v9q0 2-2 2H4q-2 0-2-2V5q0-2 2-2ZM12 16v5m-5 0h10',
        'equipment'=>'M3 4h18v12H3zM1 4h22M12 16v5m-4 0 4-5 4 5M10 8l4 2-4 2Z',
        'electricity'=>'m14 2-11 12h8l-1 8 11-13h-8z',
        'facilities'=>'M3 21h18M5 21V7l7-5 7 5v14M10 21v-6h4v6M9 10h.1M15 10h.1',
        'pin'=>'M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0ZM15 10a3 3 0 1 1-6 0 3 3 0 1 1 6 0Z',
        'matrix'=>'M3 4h18v16H3zM3 9h18m-18 5h18M9 9v11m6-11v11',
        'checks'=>'M9 3h6v4H9ZM8 5H5v17h14V5h-3M8 14l3 3 5-6',
        'audit'=>'M3 12a9 9 0 1 0 3-6L3 9m0-5v5h5m4-2v6l3 2',
        'logout'=>'M9 4H4v16h5m-1-8h13m-5-5 5 5-5 5',
        'plus'=>'M12 4v16M4 12h16','close'=>'M5 5l14 14m0-14L5 19',
        'search'=>'M18 10a8 8 0 1 1-16 0 8 8 0 1 1 16 0Zm-2 6 6 6',
        'new'=>'M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0ZM12 6v6l4 2',
        'active'=>'M2 13h5l3-9 4 16 3-7h5',
        'done'=>'M22 11v1a10 10 0 1 1-6-9m-8 8 4 4 10-11',
        'download'=>'M3 16v5h18v-5M12 3v12m-5-5 5 5 5-5',
        'play'=>'M6 3v18l15-9Z','menu'=>'M3 6h18M3 12h18M3 18h18',
        'edit'=>'M4 16 17 3l4 4L8 20l-5 1ZM14 6l4 4',
        'copy'=>'M10 8h9q2 0 2 2v9q0 2-2 2h-9q-2 0-2-2v-9q0-2 2-2ZM5 16H4q-2 0-2-2V5q0-2 2-2h9q2 0 2 2v1',
        'trash'=>'M3 6h18M9 6V3h6v3M6 6l1 15h10l1-15m-8 4v7m4-7v7',
        'check'=>'m5 12 5 5 10-11','minus'=>'M5 12h14',
        'key'=>'M15 14a6 6 0 1 0-5-5l-8 8v5h5v-3h3v-3l2-2zM17 7h.01',
    ][$name] ?? '';
    return '<svg aria-hidden="true" width="'.$size.'" height="'.$size.'" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewBox="0 0 24 24"><path d="'.$path.'"/></svg>';
}

function brand(): string
{
    return '<a href="./" class="brand"><img src="assets/mark.svg" alt="" width="39" height="43"><span>Secure<b>Access</b></span></a>';
}

function hiddenFields(string $op, int $id=0): string
{
    return '<input type="hidden" name="csrf" value="'.esc($_SESSION['csrf']).'"><input type="hidden" name="op" value="'.esc($op).'">'.
        ($id ? '<input type="hidden" name="id" value="'.$id.'">' : '');
}

function refCode(int $id): string
{
    return 'PH-'.str_pad((string)$id,4,'0',STR_PAD_LEFT);
}

function badge(string $state): string
{
    return '<span class="badge '.$state.'">'.STATES[$state].'</span>';
}

function ticketEditor(?array $ticket=null): void
{
    $editing = $ticket!==null;
    $title = $editing ? 'Chỉnh sửa phản ánh' : 'Báo sự cố trong trường';
    $selected = $ticket['tasks']??[];
    $initialGroup = array_key_first(selectedGroups($selected)) ?? array_key_first(INCIDENT_GROUPS);
    ?>
    <dialog id="editor" aria-labelledby="editor-title">
        <form action="./" method="post" class="incident-form">
            <?=hiddenFields($editing?'edit':'create',$ticket['id']??0)?>
            <div class="editor-top">
                <span class="tile"><?=icon($editing?'edit':'checks',21)?></span>
                <h2 id="editor-title"><?=$title?></h2>
                <button type="button" class="plain" data-close aria-label="Đóng" title="Đóng và giữ nội dung trên trang này"><?=icon('close')?></button>
            </div>
            <div class="editor-fields stack">
                <?php if ($editing && !$selected): ?>
                    <p class="note">Khi lưu, phiếu cũ sẽ chuyển thành phản ánh sự cố với tiêu đề tự động theo các mục bạn chọn.</p>
                <?php endif; ?>
                <div>
                    <label for="incident-location">Phòng hoặc khu vực <span class="required-mark" aria-hidden="true">*</span></label>
                    <div class="input-wrap">
                        <?=icon('pin',18)?>
                        <input id="incident-location" name="location" required maxlength="120" pattern=".*\S.*" autofocus
                            aria-describedby="location-error" placeholder="Phòng Tin học 2, tầng 3, dãy A" value="<?=esc($ticket['location']??'')?>">
                    </div>
                    <p id="location-error" class="field-error" role="alert" hidden>Nhập phòng hoặc khu vực xảy ra sự cố.</p>
                </div>
                <fieldset aria-describedby="tasks-hint tasks-error">
                    <legend>Sự cố cần xử lý <span class="required-mark" aria-hidden="true">*</span></legend>
                    <div class="task-tabs" role="tablist" aria-label="Nhóm sự cố">
                        <?php foreach (INCIDENT_GROUPS as $key=>$group): ?>
                        <button type="button" id="tab-<?=$key?>" role="tab" class="<?=$key?>"
                            aria-controls="tasks-<?=$key?>" aria-selected="<?=$key===$initialGroup?'true':'false'?>" tabindex="<?=$key===$initialGroup?'0':'-1'?>">
                            <?=icon($key,21)?><span><?=esc($group['name'])?></span><span class="tab-count" hidden></span>
                        </button>
                        <?php endforeach; ?>
                    </div>
                    <?php foreach (INCIDENT_GROUPS as $key=>$group): ?>
                    <div class="task-options <?=$key?>" id="tasks-<?=$key?>" role="tabpanel" aria-labelledby="tab-<?=$key?>" <?=$key!==$initialGroup?'hidden':''?>>
                        <?php foreach ($group['tasks'] as $code=>$label): ?>
                        <label class="task-option">
                            <input type="checkbox" name="tasks[]" value="<?=$code?>" <?=in_array($code,$selected,true)?'checked':''?>>
                            <span><?=esc($label)?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <?php endforeach; ?>
                    <p id="tasks-hint" class="muted">Có thể chọn nhiều sự cố từ các nhóm khác nhau.</p>
                    <p id="tasks-error" class="field-error" role="alert" hidden>Chọn ít nhất một sự cố cần xử lý.</p>
                    <div class="selection-review" hidden>
                        <details>
                            <summary><?=icon('chevron',15)?><span data-task-count aria-live="polite"></span></summary>
                            <div class="selection-items"></div>
                        </details>
                        <button type="button" class="plain" data-clear-tasks>Bỏ chọn tất cả</button>
                    </div>
                </fieldset>
                <div>
                    <div class="note-label">
                        <label for="incident-note">Ghi chú thêm <span class="muted">(không bắt buộc)</span></label>
                        <span class="muted" data-note-count></span>
                    </div>
                    <textarea id="incident-note" name="body" rows="2" maxlength="4000" placeholder="Mô tả thêm thời điểm, số máy hoặc dấu hiệu của sự cố…"><?=esc($ticket['body']??'')?></textarea>
                </div>
            </div>
            <div class="editor-bottom">
                <span class="muted"><span class="required-mark">*</span> Bắt buộc</span>
                <div class="buttons">
                    <button type="button" class="btn" data-discard>Hủy</button>
                    <button type="submit" class="btn primary"><?=$editing?'Lưu thay đổi':'Gửi phản ánh'?> <?=icon('arrow',17)?></button>
                </div>
            </div>
        </form>
    </dialog>
    <?php
}
