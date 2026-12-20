<?php
declare(strict_types=1);
require_once __DIR__.'/../../config/operations-functions.php';
require_once __DIR__.'/../../includes/operations-layout.php';
requirePermission('tasks.view');
[$user,$practices,$practice]=opsContext();$pid=(int)$practice['id'];$today=opsToday($practice);$error='';
$manage=hasPermission('tasks.manage');
if($_SERVER['REQUEST_METHOD']==='POST'){
    opsRequireCsrf();$error=opsTransaction(function()use($user,$practice){opsTaskAction($user,$practice,$_POST);});
    if(!$error)opsRedirect('tasks.php',$pid);
}
$filter=is_string($_GET['status']??null)&&in_array($_GET['status'],['open','in_progress','completed','cancelled'],true)?$_GET['status']:'';
$my= !$manage || ($_GET['mine']??'')==='1';
$args=opsParams($user,$practice);$scope='';
if($my){$scope.=' AND t.assigned_to=?';$args[]=$user['id'];}
if($filter){$scope.=' AND t.status=?';$args[]=$filter;}
$rows=opsQuery("SELECT t.*,u.full_name AS assignee,
CONCAT(p.first_name,' ',p.last_name) AS patient_name
FROM medx_tasks t LEFT JOIN users u ON u.id=t.assigned_to
LEFT JOIN patients p ON p.id=t.patient_id AND p.organization_id=t.organization_id AND p.practice_id=t.practice_id
WHERE t.organization_id=? AND t.practice_id=?".$scope."
ORDER BY FIELD(t.status,'open','in_progress','completed','cancelled'),t.due_date,FIELD(t.priority,'high','normal','low'),t.id DESC LIMIT 300",$args)->fetchAll();
$employees=$manage?opsEmployees($user,$practice):[];$patients=$manage?opsPatients($user,$practice):[];
$counts=array_count_values(array_column($rows,'status'));
opsStart('Practice Task Board','Assign and track administrative follow-ups across the care and billing teams.','tasks.php',$practice,$practices,$error);
?>
<div class="ops-stat-grid"><?php opsStat('Open',(int)($counts['open']??0));opsStat('In progress',(int)($counts['in_progress']??0));opsStat('Overdue',count(array_filter($rows,fn($t)=>$t['due_date']<$today&&in_array($t['status'],['open','in_progress'],true))),'Displayed open tasks',true);opsStat('Completed',(int)($counts['completed']??0));?></div>
<?php if($manage):?><section class="ops-panel"><details class="ops-disclosure" <?= $error?'open':''?>><summary><i data-lucide="plus"></i> Create new task</summary>
<form method="post"><?php opsFormToken($practice);?><input type="hidden" name="action" value="create">
<div class="ops-fields">
<label>Task title<input name="title" maxlength="150" required placeholder="Review insurance for upcoming appointment"></label>
<label>Category<select name="category"><?php foreach(['registration','eligibility','authorization','documentation','billing','other'] as $c):?><option value="<?=e($c)?>"><?=e(opsLabel($c))?></option><?php endforeach;?></select></label>
<label>Assign to<select name="assigned_to" required><option value="">Select staff member</option><?php foreach($employees as $u):?><option value="<?=(int)$u['id']?>"><?=e($u['full_name'])?></option><?php endforeach;?></select></label>
<label>Patient (optional)<select name="patient_id"><option value="">No patient</option><?php foreach($patients as $p):?><option value="<?=(int)$p['id']?>"><?=e($p['last_name'].', '.$p['first_name'].' · '.$p['patient_number'])?></option><?php endforeach;?></select></label>
<label>Due date<input type="date" name="due_date" required value="<?=e($today)?>"></label>
<label>Priority<select name="priority"><option value="normal">Normal</option><option value="high">High</option><option value="low">Low</option></select></label>
<label class="ops-wide">Instructions<textarea name="description" maxlength="1000" placeholder="Administrative follow-up details"></textarea></label>
</div><button class="ops-btn">Assign task</button></form></details></section><?php endif;?>
<section class="ops-panel"><h2><?= $my?'My tasks':'Practice tasks' ?></h2>
<form class="ops-toolbar" method="get"><input type="hidden" name="practice_id" value="<?=$pid?>">
<label>Status<select name="status"><option value="">All statuses</option><?php foreach(['open','in_progress','completed','cancelled'] as $s):?><option value="<?=e($s)?>" <?=$filter===$s?'selected':''?>><?=e(opsLabel($s))?></option><?php endforeach;?></select></label>
<?php if($manage):?><label>Assignment<select name="mine"><option value="0">Entire practice</option><option value="1" <?=$my?'selected':''?>>My tasks</option></select></label><?php endif;?><button class="ops-btn secondary">Filter</button></form>
<?php if(!$rows):opsEmpty('No tasks found','New assignments will appear here.','list-checks');else:?><div class="ops-worklist">
<?php foreach($rows as $t):$id=(int)$t['id'];$open=in_array($t['status'],['open','in_progress'],true);?><article class="ops-workcard"><div class="ops-workcard-head"><div><h3><?=e($t['title'])?></h3><div class="ops-meta"><?=e(opsLabel($t['category']))?> · <?=e($t['assignee']??'Unknown employee')?> · Due <?=e($t['due_date'])?><?=$open&&$t['due_date']<$today?' · Overdue':''?></div><?php if($t['patient_name']):?><div class="ops-meta">Patient: <?=e($t['patient_name'])?></div><?php endif;?></div><div><?php opsBadge($t['priority']);?> <?php opsBadge($t['status']);?></div></div>
<?php if($t['description']):?><p><?=nl2br(e($t['description']))?></p><?php endif;?>
<?php if($open):?><div class="ops-actions" style="margin-top:12px"><?php if($t['status']==='open')opsActionForm($practice,'in_progress','task_id',$id,'Start');opsActionForm($practice,'completed','task_id',$id,'Complete','');if($manage)opsActionForm($practice,'cancelled','task_id',$id,'Cancel','danger');?></div>
<?php if($manage):?><details class="ops-disclosure" style="margin-top:12px"><summary>Reassign</summary><form class="ops-toolbar" method="post"><?php opsFormToken($practice);?><input type="hidden" name="action" value="reassign"><input type="hidden" name="task_id" value="<?=$id?>"><label>Staff member<select name="assigned_to"><?php foreach($employees as $u):?><option value="<?=(int)$u['id']?>" <?=(int)$u['id']===(int)$t['assigned_to']?'selected':''?>><?=e($u['full_name'])?></option><?php endforeach;?></select></label><button class="ops-btn small secondary">Save assignee</button></form></details><?php endif;?>
<?php endif;?></article><?php endforeach;?></div><?php endif;?></section>
<?php opsEnd();?>
