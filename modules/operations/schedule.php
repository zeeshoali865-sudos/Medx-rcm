<?php
declare(strict_types=1);
require_once __DIR__.'/../../config/operations-functions.php';
require_once __DIR__.'/../../includes/operations-layout.php';
requirePermission('appointments.view');
[$user,$practices,$practice]=opsContext();$pid=(int)$practice['id'];$today=opsToday($practice);
$manage=hasPermission('appointments.manage');$error='';$edit=null;
try{$day=opsDate($_POST['day']??$_GET['day']??$today);}catch(DomainException $e){$day=$today;}
$patientId=opsId($_GET['patient_id']??0);
if($patientId) {try{opsPatient($user,$practice,$patientId,false);}catch(DomainException $e){http_response_code(404);exit('Patient not found.');}}
if($_SERVER['REQUEST_METHOD']==='POST'){
    requirePermission('appointments.manage');opsRequireCsrf();
    $error=opsTransaction(function()use($user,$practice,&$day){
        $action=opsText($_POST['action']??'',30);
        if($action==='save'){
            $id=opsSaveAppointment($user,$practice,$_POST);
            $day=opsAppointment($user,$practice,$id)['service_date'];
        }else{opsAppointmentAction($user,$practice,opsId($_POST['appointment_id']??0),$action);}
    });
    if(!$error)opsRedirect('schedule.php',$pid,['day'=>$day]);
}
$editId=opsId($_POST['appointment_id']??$_GET['edit']??0);
if($manage && $editId && (isset($_GET['edit'])||($_POST['action']??'')==='save')){
    try{$edit=opsAppointment($user,$practice,$editId);if(!in_array($edit['status'],['scheduled','confirmed'],true))$edit=null;}catch(DomainException $e){$error=$e->getMessage();}
}
$rows=opsAppointments($user,$practice,$day,$day,$patientId);
$counts=array_count_values(array_column($rows,'status'));
$patients=$manage?opsPatients($user,$practice):[];$providers=$manage?opsProviders($user,$practice):[];$facilities=$manage?opsFacilities($user,$practice,true):[];
$formStart=$edit?opsLocal($edit,'start_at','Y-m-d\TH:i'):$day.'T09:00';
if(!$edit && $day===$today){
    $next=(new DateTimeImmutable('now',opsTimezone($practice['timezone'])))->modify('+15 minutes');
    $formStart=$next->format('Y-m-d\TH:i');
}
$duration=$edit?(int)((strtotime($edit['end_at'])-strtotime($edit['start_at']))/60):30;
opsStart('Appointment Schedule','Book appointments, prevent conflicts and check patients in.','schedule.php',$practice,$practices,$error);
?>
<div class="ops-stat-grid"><?php opsStat('Appointments',count($rows),'Displayed for selected date',true); opsStat('Expected',(int)($counts['scheduled']??0)+(int)($counts['confirmed']??0));opsStat('Checked in',(int)($counts['checked_in']??0));opsStat('Completed',(int)($counts['completed']??0)); ?></div>
<section class="ops-panel">
    <form method="get" class="ops-toolbar">
        <input type="hidden" name="practice_id" value="<?= $pid ?>">
        <?php if($patientId): ?><input type="hidden" name="patient_id" value="<?= $patientId ?>"><?php endif; ?>
        <label>Appointment date<input type="date" name="day" value="<?=e($day)?>" required></label>
        <button class="ops-btn secondary">Go to date</button>
        <a class="ops-btn secondary" href="<?=e(opsUrl('schedule.php',$pid,['day'=>$today]))?>">Today</a>
        <?php if($manage): ?><a class="ops-btn" href="#booking"><i data-lucide="calendar-plus"></i> New appointment</a><?php endif;?>
    </form>
    <div class="ops-calendar" aria-label="Week around selected date">
        <?php $base=new DateTimeImmutable($day);for($i=-3;$i<=3;$i++):$d=$base->modify(($i>=0?'+':'').$i.' days');$ds=$d->format('Y-m-d');?>
        <a class="ops-day <?= $ds===$day?'selected':'' ?>" <?= $ds===$day?'aria-current="date"':'' ?> href="<?= e(opsUrl('schedule.php',$pid,['day'=>$ds]+($patientId?['patient_id'=>$patientId]:[]))) ?>"><?= e($d->format('D M')) ?><strong><?= e($d->format('d')) ?></strong></a>
        <?php endfor; ?>
    </div>
    <h2><?= e($base->format('l, F j')) ?> · <?=e($practice['timezone'])?></h2>
    <?php if($patientId):?><p>Showing selected patient only. <a class="ops-btn small secondary" href="<?=e(opsUrl('schedule.php',$pid,['day'=>$day]))?>">Show all patients</a></p><?php endif;?>
    <?php if(!$rows):opsEmpty('No appointments on this date','Choose another date or create a new booking.','calendar-days');else: ?>
    <div class="ops-table-scroll"><table class="ops-table">
        <thead><tr><th>Time</th><th>Patient</th><th>Provider / location</th><th>Visit type</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody><?php foreach($rows as $a):$id=(int)$a['id']; ?>
        <tr>
            <td><strong><?=e(opsLocal($a,'start_at','g:i A'))?></strong><small>to <?=e(opsLocal($a,'end_at','g:i A'))?></small></td>
            <td><strong><?php if(hasPermission('patients.view')): ?><a href="<?=BASE_URL?>modules/patients/view.php?id=<?=(int)$a['patient_id']?>"><?=e($a['patient_name'])?></a><?php else: ?><?=e($a['patient_name'])?><?php endif; ?></strong><small><?=e($a['patient_number'])?></small></td>
            <td><?=e($a['provider_name'])?><small><?=e($a['facility_name']??'Practice location')?></small></td>
            <td><?=e(opsLabel($a['visit_type']))?><small><?=e($a['appointment_number'])?></small></td>
            <td><?php opsBadge($a['status']); ?></td>
            <td><div class="ops-actions">
            <?php if($manage && in_array($a['status'],['scheduled','confirmed'],true)):?>
                <?php if($a['status']==='scheduled')opsActionForm($practice,'confirmed','appointment_id',$id,'Confirm');?>
                <?php if($a['service_date']===$today)opsActionForm($practice,'checked_in','appointment_id',$id,'Check in','');?>
                <a class="ops-btn small secondary" href="<?=e(opsUrl('schedule.php',$pid,['day'=>$day,'edit'=>$id]))?>#booking">Reschedule</a>
                <?php if($a['end_at']<=opsNow())opsActionForm($practice,'no_show','appointment_id',$id,'No-show');?>
                <?php opsActionForm($practice,'cancelled','appointment_id',$id,'Cancel','danger');?>
            <?php endif;?>
            <?php if($a['visit_id'] && hasPermission('visits.view')):?>
                <a class="ops-btn small secondary" href="<?=e(opsUrl('visits.php',$pid,['id'=>(int)$a['visit_id']]))?>">Encounter</a>
            <?php endif;?>
            </div></td>
        </tr>
        <?php endforeach;?></tbody>
    </table></div><?php endif;?>
</section>
<?php if($manage):?>
<section id="booking" class="ops-panel">
    <h2><?= $edit?'Reschedule appointment':'Create appointment' ?></h2>
    <?php if(!$patients || !$providers): opsEmpty('Patient and provider required','Register an active patient and provider in this practice first.');else:?>
    <?php if($edit):?><p><?=e($edit['appointment_number'])?> · Rescheduling resets confirmation.</p><?php endif;?>
    <form method="post">
        <?php opsFormToken($practice); ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="day" value="<?=e($day)?>">
        <input type="hidden" name="appointment_id" value="<?= (int)($edit['id']??0) ?>">
        <div class="ops-fields">
            <label>Patient<select name="patient_id" required <?= $edit?'disabled':''?>><option value="">Select patient</option><?php foreach($patients as $p): ?><option value="<?=(int)$p['id']?>" <?= (int)($edit['patient_id']??$_POST['patient_id']??$patientId)===(int)$p['id']?'selected':'' ?>><?=e($p['last_name'].', '.$p['first_name'].' · '.$p['patient_number'])?></option><?php endforeach;?></select></label>
            <label>Provider<select name="provider_id" required><option value="">Select provider</option><?php foreach($providers as $p):?><option value="<?=(int)$p['id']?>" <?= (int)($_POST['provider_id']??$edit['provider_id']??0)===(int)$p['id']?'selected':''?>><?=e($p['first_name'].' '.$p['last_name'])?></option><?php endforeach;?></select></label>
            <label>Location<select name="facility_id"><option value="">Practice default location</option><?php foreach($facilities as $f):?><option value="<?=(int)$f['id']?>" <?= (int)($_POST['facility_id']??$edit['facility_id']??0)===(int)$f['id']?'selected':''?>><?=e($f['facility_name'])?></option><?php endforeach;?></select></label>
            <label>Visit type<select name="visit_type"><?php foreach(opsVisitTypes() as $k=>$v):?><option value="<?=e($k)?>" <?= ($_POST['visit_type']??$edit['visit_type']??'new_patient')===$k?'selected':''?>><?=e($v)?></option><?php endforeach;?></select></label>
            <label>Start time (practice local)<input type="datetime-local" name="start_local" required value="<?=e($_POST['start_local']??$formStart)?>"></label>
            <label>Duration (minutes)<input type="number" name="duration_minutes" min="10" max="240" step="5" value="<?=e($_POST['duration_minutes']??$duration)?>" required></label>
            <label class="ops-wide">Reason / scheduling note<input name="visit_reason" maxlength="255" value="<?=e($_POST['visit_reason']??$edit['visit_reason']??'')?>" placeholder="Optional visit reason"></label>
        </div><div class="ops-actions"><button class="ops-btn"><?= $edit?'Save reschedule':'Book appointment' ?></button><?php if($edit):?><a class="ops-btn secondary" href="<?=e(opsUrl('schedule.php',$pid,['day'=>$day]))?>">Back to new booking</a><?php endif;?></div>
    </form><?php endif;?>
</section><?php endif;opsEnd();?>
