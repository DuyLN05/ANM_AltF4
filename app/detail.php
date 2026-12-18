<?php
$t=$data['ticket'];
$id=$t['id'];
$state=ticketState($t);
$owner=$me['role']==='user' && $t['owner_id']===$me['id'];
$closedAssignment=$me['role']==='admin' && $state==='done';
$editable=showControl($me,'edit',$t);
$deletable=showControl($me,'delete',$t);
$draft=null;
if ($blockedAction==='edit') {
    try {
        $attempt=incidentInput($_POST);
        $draft=$attempt['location'];
        foreach (selectedGroups($attempt['tasks']) as $key=>$labels) {
            $draft.="\n".INCIDENT_GROUPS[$key]['name'].' · '.implode(', ',$labels);
        }
        if ($attempt['body']!=='') $draft.="\n\n".$attempt['body'];
    } catch (HttpFault) {
        // A malformed submission is not a recoverable draft.
    }
}
?>
<a class="link" href="?page=tickets<?=$t['tasks']===null?'&amp;archive=1':''?>"><?=icon('back',17)?> Danh sách phiếu</a>
<?php if (($owner && $state!=='new') || $closedAssignment): ?>
    <section class="ticket-access <?=$blockedAction?'blocked-write':''?>" <?=$blockedAction?'role="alert" data-return-to="?page=ticket&amp;id='.$id.'"':'role="status"'?>>
        <span class="access-icon"><?=icon('lock',22)?></span>
        <div class="access-text">
            <h2><?=match($blockedAction) {
                'edit'=>'Thay đổi chưa được lưu',
                'delete'=>'Không thể xóa phiếu',
                'revoke'=>'Không thể thu hồi phân công',
                'assign'=>'Không thể thay đổi phân công',
                default=>$state==='done'?'Phiếu đã được trả lời':'Phiếu đã được phân công',
            }?></h2>
            <p><?php if ($closedAssignment): ?>
                <strong><?=esc($t['agent'])?></strong> đã trả lời phiếu <?=refCode($id)?>. Bạn chỉ có thể thu hồi hoặc đổi người phụ trách trước khi nhân viên trả lời.
            <?php elseif ($state==='active'): ?>
                <strong><?=esc($t['agent'])?></strong> đang xử lý phiếu <?=refCode($id)?>. Bạn có thể theo dõi phản hồi tại đây, nhưng không thể sửa hoặc xóa phiếu.
            <?php else: ?>
                <strong><?=esc($t['agent'])?></strong> đã trả lời phiếu <?=refCode($id)?>. Bạn chỉ có thể xem lại nội dung và phản hồi bên dưới.
            <?php endif; ?></p>
        </div>
        <?php if ($closedAssignment): ?>
            <a class="btn access-action" href="#ticket-answer"><?=icon('done',17)?>Xem phản hồi</a>
        <?php elseif ($draft!==null): ?>
            <button type="button" class="btn access-action" data-open="draft"><?=icon('tickets',17)?>Xem bản nháp</button>
            <dialog id="draft" aria-labelledby="draft-title">
                <div class="row"><h2 id="draft-title">Nội dung chưa lưu</h2><button class="plain" data-close aria-label="Đóng"><?=icon('close')?></button></div>
                <p>Bản nháp chỉ có trên trang này. Hãy sao chép trước khi tải lại hoặc rời trang.</p>
                <textarea readonly rows="7" id="draft-text" aria-label="Phản ánh chưa lưu"><?=esc($draft)?></textarea>
                <div class="buttons end"><button class="btn" data-close>Đóng</button><button class="btn primary" data-copy-draft><?=icon('copy',17)?>Sao chép</button></div>
                <div class="copy-result" role="status"></div>
            </dialog>
        <?php endif; ?>
    </section>
<?php endif; ?>
<div class="detail-grid" <?php if (!$blockedAction && $state!=='done'): ?>data-watch-ticket="<?=$id?>" data-state-at-open="<?=$state?>"<?php endif; ?>>
    <section class="panel stack">
        <div class="row"><span class="code"><?=refCode($id)?></span><?=badge($state)?></div>
        <?php if ($t['tasks']===null): ?>
            <h2><?=esc($t['subject'])?></h2>
            <div class="body-text"><?=esc($t['body'])?></div>
        <?php else: ?>
            <h2 class="incident-place"><?=icon('pin',22)?><?=esc($t['location'])?></h2>
            <div class="incident-items">
                <?php foreach (selectedGroups($t['tasks']) as $key=>$labels): ?>
                <div class="task-group <?=$key?>">
                    <h3><?=icon($key,18)?> <?=esc(INCIDENT_GROUPS[$key]['name'])?></h3>
                    <ul><?php foreach ($labels as $label): ?><li><?=esc($label)?></li><?php endforeach; ?></ul>
                </div>
                <?php endforeach; ?>
            </div>
            <?php if ($t['body']!==''): ?>
                <div><strong>Ghi chú của người gửi</strong><div class="body-text"><?=esc($t['body'])?></div></div>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($t['answer']!==null): ?>
        <div class="response" id="ticket-answer" tabindex="-1">
            <strong><?=icon('done',18)?> Trả lời từ <?=esc($t['agent'])?></strong>
            <div class="body-text"><?=esc($t['answer'])?></div>
        </div>
        <?php endif; ?>
        <?php if ($editable || $deletable): ?>
        <div class="buttons">
        <?php if ($editable): ?><button class="btn" data-open="editor"><?=icon('edit',17)?>Chỉnh sửa</button><?php ticketEditor($t); endif; ?>
        <?php if ($deletable): ?>
            <button class="btn danger" data-open="remove"><?=icon('trash',17)?>Xóa phiếu</button>
            <dialog id="remove" aria-labelledby="remove-title">
                <h2 id="remove-title">Xóa phiếu <?=refCode($id)?>?</h2>
                <p>Bạn sẽ không thể khôi phục phiếu này.</p>
                <form action="./" method="post" class="buttons end">
                    <?=hiddenFields('delete',$id)?><button class="btn" type="button" data-close>Hủy</button><button class="btn danger">Xóa phiếu</button>
                </form>
            </dialog>
        <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php if (showControl($me,'resolve',$t)): ?>
            <form action="./" method="post" class="stack separator">
                <?=hiddenFields('resolve',$id)?>
                <label>Trả lời người gửi<textarea required rows="5" name="answer" maxlength="4000" placeholder="Nhập cách xử lý của bạn"></textarea></label>
                <p class="muted">Sau khi gửi, nội dung phiếu và câu trả lời sẽ được giữ nguyên.</p>
                <button class="btn primary">Gửi trả lời <?=icon('arrow',17)?></button>
            </form>
        <?php endif; ?>
    </section>
    <section class="panel stack">
        <h2>Thông tin xử lý</h2>
        <dl>
            <dt>Người gửi</dt><dd><?=esc($t['owner'])?></dd>
            <dt>Nhân viên phụ trách</dt><dd><?=esc($t['agent']??'Chưa phân công')?></dd>
            <dt>Thời gian gửi</dt><dd><?=date('d/m/Y · H:i',strtotime($t['created_at']))?></dd>
            <dt>Cập nhật gần nhất</dt><dd><?=date('d/m/Y · H:i',strtotime($t['updated_at']))?></dd>
        </dl>
        <?php if (showControl($me,'assign',$t)): ?>
            <form method="post" action="./" class="stack separator">
                <?=hiddenFields('assign',$id)?>
                <label>Phân công xử lý<select name="agent_id" required>
                    <option value="" selected disabled>Chọn thao tác</option>
                    <?php foreach($agents as $agent): if ($t['agent_id']===$agent['id']) continue; ?>
                        <option value="<?=$agent['id']?>"><?=esc($agent['display_name'])?></option>
                    <?php endforeach; ?>
                    <?php if ($t['agent_id']!==null): ?><option value="0">Thu hồi phân công</option><?php endif; ?>
                </select></label>
                <button class="btn primary">Xác nhận</button>
            </form>
        <?php else: ?>
            <a class="link" href="?page=matrix"><?=icon('matrix',17)?> Xem ma trận quyền</a>
        <?php endif; ?>
    </section>
</div>
