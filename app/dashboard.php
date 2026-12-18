<?php
// This view is selected only for the administrator's home page.
$legacyCount=count(array_filter($data['tickets'],fn($t)=>$t['tasks']===null));
$schoolCount=count($data['tickets'])-$legacyCount;
$archive=match ($_GET['archive']??null) {
    '1'=>true, '0'=>false, default=>!$schoolCount && $legacyCount>0,
};
$listUrl='?page=tickets'.($archive?'&amp;archive=1':'');
$states=['new'=>[], 'active'=>[], 'done'=>[]];
$groups=array_fill_keys(array_keys(INCIDENT_GROUPS),0);
$staff=[];
foreach ($agents as $agent) {
    $staff[$agent['id']]=$agent+['active'=>0,'done'=>0];
}
$daily=[];
$today=new DateTimeImmutable('today');
for ($i=13;$i>=0;$i--) {
    $day=$today->modify("-$i days")->format('Y-m-d');
    $daily[$day]=['in'=>0,'out'=>0];
}
$recent=[];
foreach ($data['tickets'] as $ticket) {
    if (($ticket['tasks']===null)!==$archive) continue;
    $recent[]=$ticket;
    $state=$ticket['state'];
    $states[$state][]=$ticket;
    foreach (selectedGroups($ticket['tasks']??[]) as $key=>$labels) $groups[$key]++;
    if (isset($staff[$ticket['agent_id']])) $staff[$ticket['agent_id']][$state]++;
    $submitted=substr($ticket['created_at'],0,10);
    if (isset($daily[$submitted])) $daily[$submitted]['in']++;
    // Answering locks the ticket, so updated_at is the time of the final reply.
    $answered=substr($ticket['updated_at'],0,10);
    if ($state==='done' && isset($daily[$answered])) $daily[$answered]['out']++;
}
usort($states['new'],fn($a,$b)=>[$a['created_at'],$a['id']]<=>[$b['created_at'],$b['id']]);
$total=count($recent);
$counts=array_map('count',$states);
$queues=['new'=>'Chờ phân công','active'=>'Đang xử lý','recent'=>'Gần đây'];
$defaultQueue=$counts['new']?'new':($counts['active']?'active':'recent');
$labels=['tickets'=>'Tổng số phiếu','new'=>'Chờ phân công']+STATES;
?>
<div class="dashboard-head">
    <div class="source-tabs" aria-label="Nguồn phiếu">
        <a href="?page=home&amp;archive=0" <?=!$archive?'aria-current="page"':''?>><?=icon('facilities',17)?>Sự cố trường học <b><?=$schoolCount?></b></a>
        <a href="?page=home&amp;archive=1" <?=$archive?'aria-current="page"':''?>><?=icon('archive',17)?>Phiếu cũ <b><?=$legacyCount?></b></a>
    </div>
    <a class="btn primary" href="<?=$listUrl?>"><?=icon('tickets',17)?>Danh sách phiếu <?=icon('arrow',16)?></a>
</div>
<div class="stats overview-metrics">
    <?php foreach ($labels as $key=>$label): ?>
        <a class="panel overview-metric <?=$key?>" href="<?=$listUrl?><?=$key==='tickets'?'':'&amp;state='.$key?>">
            <span class="tile"><?=icon($key,22)?></span>
            <span><?=$label?><strong><?=$key==='tickets'?$total:$counts[$key]?></strong></span>
            <?=icon('chevron',16)?>
        </a>
    <?php endforeach; ?>
</div>
<div class="dashboard-grid">
    <section class="panel queue" data-switcher aria-label="Theo dõi phiếu">
        <div class="queue-tabs">
            <?php foreach ($queues as $key=>$label): ?>
                <button type="button" aria-controls="queue-<?=$key?>" aria-pressed="<?=$key===$defaultQueue?'true':'false'?>">
                    <?=$label?><?php if (isset($counts[$key])): ?><b class="<?=$key?>"><?=$counts[$key]?></b><?php endif; ?>
                </button>
            <?php endforeach; ?>
        </div>
        <?php foreach ($queues as $key=>$label):
            $tickets=$key==='recent'?$recent:$states[$key]; ?>
        <div id="queue-<?=$key?>" <?=$key!==$defaultQueue?'hidden':''?>>
            <div class="queue-body">
            <?php foreach (array_slice($tickets,0,5) as $t):
                $id=$t['id'];
                $when=$key==='new'?$t['created_at']:$t['updated_at'];
                $url='?page=ticket&amp;id='.$id;
            ?>
                <div class="queue-line">
                    <a href="<?=$url?>" class="queue-main">
                        <span class="queue-info">
                            <span class="code"><?=refCode($id)?></span>
                            <time datetime="<?=date(DATE_ATOM,strtotime($when))?>"><?=date('d/m · H:i',strtotime($when))?></time>
                        </span>
                        <strong><?=esc($t['subject'])?></strong>
                        <small><?php if ($t['location']): ?><?=icon('pin',14)?> <?=esc($t['location'])?> · <?php endif; ?><?=esc($key==='active'?$t['agent']:$t['owner'])?></small>
                    </a>
                    <?php if ($key==='new' && $agents): ?>
                        <button type="button" class="btn quick-assign" data-open="assign-<?=$id?>" aria-label="Phân công <?=refCode($id)?>"><?=icon('assign',16)?>Phân công</button>
                        <dialog id="assign-<?=$id?>" aria-labelledby="assign-title-<?=$id?>">
                            <div class="row">
                                <h2 id="assign-title-<?=$id?>">Phân công <?=refCode($id)?></h2>
                                <button type="button" class="plain" aria-label="Đóng" data-close><?=icon('close')?></button>
                            </div>
                            <p><strong><?=esc($t['location']??$t['subject'])?></strong> · <?=esc($t['owner'])?></p>
                            <?php if ($t['tasks']): ?>
                            <div class="assign-items">
                                <?php foreach (selectedGroups($t['tasks']) as $group=>$items): ?>
                                    <div class="<?=esc($group)?>"><?=icon($group,17)?><?=esc(implode(' · ',$items))?></div>
                                <?php endforeach; ?>
                            </div>
                            <?php endif; ?>
                            <form class="stack" method="post" action="./">
                                <?=hiddenFields('assign',$id)?>
                                <input type="hidden" name="from_queue" value="<?=$archive?'legacy':'school'?>">
                                <label>Nhân viên phụ trách
                                    <select name="agent_id" required>
                                        <option value="" selected disabled>Chọn nhân viên</option>
                                        <?php foreach ($staff as $person): ?>
                                            <option value="<?=$person['id']?>"><?=esc($person['display_name'])?> · <?=$person['active']?> phiếu đang xử lý</option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <div class="row">
                                    <a class="link" href="<?=$url?>">Xem chi tiết <?=icon('arrow',15)?></a>
                                    <button class="btn primary">Xác nhận phân công</button>
                                </div>
                            </form>
                        </dialog>
                    <?php elseif ($key==='recent'): ?>
                        <a href="<?=$url?>"><?=badge($t['state'])?></a>
                    <?php else: ?>
                        <a class="link" href="<?=$url?>">Chi tiết <?=icon('chevron',16)?></a>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <?php if (!$tickets): ?>
                <div class="empty"><?=icon('tickets',26)?><?=match($key) {
                    'new'=>'Không còn phiếu chờ phân công.', 'active'=>'Không có phiếu đang xử lý.',
                    default=>$archive?'Không có phiếu cũ.':'Chưa có phản ánh sự cố trong trường.',
                }?></div>
            <?php endif; ?>
            </div>
            <div class="queue-foot">
                <span><?=$key==='new'?'Phiếu gửi trước xếp trước':'Cập nhật mới nhất'?></span>
                <a class="link" href="<?=$listUrl?><?=$key==='recent'?'':'&amp;state='.$key?>">Xem tất cả <?=icon('arrow',15)?></a>
            </div>
        </div>
        <?php endforeach; ?>
    </section>
    <section class="panel progress-panel">
        <h2>Tiến độ xử lý</h2>
        <div class="progress-body">
            <div class="donut">
                <svg viewBox="0 0 120 120" aria-hidden="true" fill="none" stroke-width="12">
                    <circle cx="60" cy="60" r="51" stroke="#243752"/>
                    <?php $offset=0; foreach ($counts as $key=>$count):
                        if (!$count) continue;
                        $length=100*$count/$total; ?>
                        <circle class="<?=$key?>" cx="60" cy="60" r="51" pathLength="100"
                            stroke-dasharray="<?=$length?> 100" stroke-dashoffset="<?=-$offset?>"/>
                    <?php $offset+=$length; endforeach; ?>
                </svg>
                <div><strong><?=$total?round(100*$counts['done']/$total).'%':'—'?></strong><small>Đã trả lời</small></div>
            </div>
            <div class="progress-legend">
                <?php foreach ($counts as $key=>$count): ?>
                    <a class="<?=$key?>" href="<?=$listUrl?>&amp;state=<?=$key?>"><i></i><?=$labels[$key]?><strong><?=$count?></strong></a>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <section class="panel trend" data-switcher>
        <div class="row">
            <h2>Phiếu theo ngày</h2>
            <div class="period">
                <button type="button" aria-controls="days-7" aria-pressed="true">7 ngày</button>
                <button type="button" aria-controls="days-14" aria-pressed="false">14 ngày</button>
            </div>
        </div>
        <div class="chart-legend"><span class="incoming"><i></i>Phiếu mới</span><span class="done"><i></i>Đã trả lời</span></div>
        <?php foreach ([7,14] as $days):
            $series=array_slice($daily,-$days,null,true);
            $step=max(1,(int)ceil(max(max(array_column($series,'in')),max(array_column($series,'out')))/4));
            $unit=100/($step*4); ?>
            <div class="day-chart" id="days-<?=$days?>" <?=$days===14?'hidden':''?>>
                <div class="axis"><?php for ($i=4;$i>=0;$i--): ?><span><?=$step*$i?></span><?php endfor; ?></div>
                <div class="plot">
                <?php foreach ($series as $date=>$point):
                    $stamp=date('d/m',strtotime($date));
                    $hint=$stamp.' · '.$point['in'].' phiếu mới · '.$point['out'].' trả lời'; ?>
                    <div class="day" tabindex="0" aria-label="<?=esc($hint)?>" role="img">
                        <svg viewBox="0 0 40 100" preserveAspectRatio="none" aria-hidden="true">
                            <rect x="4" y="<?=100-$unit*$point['in']?>" width="14" height="<?=$unit*$point['in']?>" rx="2" class="incoming"/>
                            <rect x="22" y="<?=100-$unit*$point['out']?>" width="14" height="<?=$unit*$point['out']?>" rx="2" class="done"/>
                        </svg>
                        <span><?=$stamp?></span><b><?=esc($hint)?></b>
                    </div>
                <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </section>
    <section class="panel workload">
        <h2>Phân công theo nhân viên</h2>
        <div class="staff-row column-titles"><span>Nhân viên</span><span>Đang xử lý</span><span>Đã trả lời</span></div>
        <?php foreach ($staff as $person):
            $staffUrl=$listUrl.'&amp;agent='.$person['id'];
            $name=esc($person['display_name']); ?>
            <div class="staff-row">
                <a href="<?=$staffUrl?>"><?=icon('user',17)?><?=$name?></a>
                <?php foreach (['active','done'] as $state): ?>
                    <a class="<?=$state?>" aria-label="<?=$name?> · <?=STATES[$state]?> · <?=$person[$state]?>" href="<?=$staffUrl?>&amp;state=<?=$state?>"><?=$person[$state]?></a>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
        <?php if (!$staff): ?><p class="muted">Chưa có tài khoản nhân viên để phân công.</p><?php endif; ?>
    </section>
</div>
<?php if (!$archive): ?>
<section class="panel categories">
    <h2>Phản ánh theo nhóm sự cố</h2>
    <p class="muted">Mỗi phiếu được tính một lần trong từng nhóm liên quan.</p>
    <div class="stats">
        <?php foreach (INCIDENT_GROUPS as $key=>$group): ?>
        <a href="?page=tickets&amp;group=<?=$key?>" class="<?=$key?>">
            <?=icon($key,20)?><?=esc($group['name'])?><strong><?=$groups[$key]?></strong>
            <progress max="<?=max(1,$total)?>" value="<?=$groups[$key]?>" aria-label="<?=esc($group['name'])?>"></progress>
        </a>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
