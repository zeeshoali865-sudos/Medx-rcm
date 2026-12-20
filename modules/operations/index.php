<?php
declare(strict_types=1);
require_once __DIR__.'/../../config/operations-functions.php';
require_once __DIR__.'/../../includes/operations-layout.php';
opsRequireAny(['appointments.view','visits.view','tasks.view','facilities.manage']);
[$user,$practices,$practice]=opsContext();
$pid=(int)$practice['id'];$today=opsToday($practice);
$args=opsParams($user,$practice);
$appts=[];$visitCounts=[];$tasks=0;
if(hasPermission('appointments.view')) {
    $appts=opsQuery("SELECT status,COUNT(*) n FROM medx_appointments WHERE organization_id=? AND practice_id=? AND service_date=? GROUP BY status",[...$args,$today])->fetchAll(PDO::FETCH_KEY_PAIR);
}
if(hasPermission('visits.view')) {
    $visitCounts=opsQuery("SELECT status,COUNT(*) n FROM medx_visits WHERE organization_id=? AND practice_id=? GROUP BY status",$args)->fetchAll(PDO::FETCH_KEY_PAIR);
}
if(hasPermission('tasks.view')) {
    $scope=hasPermission('tasks.manage')?'':' AND assigned_to=?';
    $params=[...$args,$today];if($scope)$params[]=$user['id'];
    $tasks=(int)opsQuery("SELECT COUNT(*) FROM medx_tasks WHERE organization_id=? AND practice_id=? AND due_date<=? AND status IN('open','in_progress')".$scope,$params)->fetchColumn();
}
opsStart('Practice Operations','Coordinate the day from appointment booking to charge entry.','index.php',$practice,$practices);
?>
<p class="ops-subtle"><?= e((new DateTimeImmutable($today))->format('l, F j, Y')) ?> · <?= e($practice['timezone']) ?></p>
<div class="ops-stat-grid">
<?php if(hasPermission('appointments.view')){opsStat("Today's appointments",array_sum($appts),'All appointment statuses',true);opsStat('Expected arrivals',(int)($appts['scheduled']??0)+(int)($appts['confirmed']??0),'Scheduled or confirmed');} ?>
<?php if(hasPermission('visits.view')){opsStat('Waiting / in progress',(int)($visitCounts['waiting']??0)+(int)($visitCounts['in_progress']??0),'Open encounters');opsStat('Ready for billing',(int)($visitCounts['ready_for_billing']??0),'Awaiting linked charge',true);} ?>
<?php if(hasPermission('tasks.view')) opsStat('Due or overdue tasks',$tasks,'Open tasks within your access'); ?>
</div>
<div class="ops-panel">
<h2>Patient visit workflow</h2>
<div class="ops-steps"><span>Book / confirm</span> → <span>Check in</span> → <span>Encounter</span> → <span>Documentation received</span> → <span>Billing handoff</span></div>
<p>Booking and visit status live here. Existing charge validation, claim generation, payments, denials and AR remain in their dedicated modules.</p>
<div class="ops-actions">
<?php if(hasPermission('appointments.view')): ?><a class="ops-btn" href="<?= e(opsUrl('schedule.php',$pid)) ?>">Open schedule</a><?php endif; ?>
<?php if(hasPermission('visits.view')): ?><a class="ops-btn secondary" href="<?= e(opsUrl('visits.php',$pid,['status'=>'ready_for_billing'])) ?>">Billing handoff</a><?php endif; ?>
<?php if(hasPermission('tasks.view')): ?><a class="ops-btn secondary" href="<?= e(opsUrl('tasks.php',$pid)) ?>">Task board</a><?php endif; ?>
</div></div>
<?php if(hasPermission('appointments.view')):
$rows=opsAppointments($user,$practice,$today,$today); ?>
<div class="ops-panel"><h2>Today's schedule</h2>
<?php if(!$rows): opsEmpty('No appointments today','Book a visit in the schedule.','calendar-days');else: ?>
<div class="ops-table-scroll"><table class="ops-table"><thead><tr><th>Time</th><th>Patient</th><th>Provider</th><th>Status</th></tr></thead><tbody>
<?php foreach(array_slice($rows,0,12) as $a): ?><tr><td><?=e(opsLocal($a,'start_at','g:i A'))?></td><td><strong><?=e($a['patient_name'])?></strong><small><?=e($a['patient_number'])?></small></td><td><?=e($a['provider_name'])?></td><td><?php opsBadge($a['status']); ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></div>
<?php endif; opsEnd(); ?>
