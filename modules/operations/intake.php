<?php
declare(strict_types=1);
require_once __DIR__.'/../../config/operations-functions.php';
require_once __DIR__.'/../../includes/operations-layout.php';
requirePermission('intake.view');
[$user,$practices,$practice]=opsContext();$pid=(int)$practice['id'];$error='';
$manage=hasPermission('intake.manage');$visitId=opsId($_POST['visit_id']??$_GET['visit_id']??0);
$fields=[
    'systolic_mmhg'=>['Systolic BP (mmHg)',999,0],
    'diastolic_mmhg'=>['Diastolic BP (mmHg)',999,0],
    'pulse_bpm'=>['Pulse (bpm)',999,0],
    'respiratory_rate'=>['Respirations (per minute)',999,0],
    'temperature_c'=>['Temperature (°C)',999,2],
    'oxygen_saturation'=>['Oxygen saturation (%)',100,2],
    'weight_kg'=>['Weight (kg)',9999,2],
    'height_cm'=>['Height (cm)',9999,2]
];
$notes=['allergy_history'=>'Reported allergies / reactions','medication_history'=>'Reported current medications','intake_note'=>'Intake observations'];
$visit=null;$intake=null;
if($visitId){try{$visit=opsVisit($user,$practice,$visitId);}catch(DomainException $e){http_response_code(404);exit('Encounter not found.');}}
if($_SERVER['REQUEST_METHOD']==='POST'){
    requirePermission('intake.manage');opsRequireCsrf();
    if(!$visit){http_response_code(400);exit('Select an encounter.');}
    $error=opsTransaction(function()use($user,$practice,$visitId,$fields,$notes){
        $v=opsVisit($user,$practice,$visitId,true);
        if(!in_array($v['status'],['waiting','in_progress'],true))throw new DomainException('Intake can be recorded only during an active encounter.');
        $old=opsQuery("SELECT id,status FROM medx_visit_intake WHERE organization_id=? AND practice_id=? AND visit_id=? FOR UPDATE",[...opsParams($user,$practice),$visitId])->fetch();
        if($old && $old['status']==='finalized')throw new DomainException('Finalized intake is locked.');
        $action=opsText($_POST['action']??'',20);
        if(!in_array($action,['save','finalize'],true))throw new DomainException('Invalid action.');
        $values=[];
        foreach($fields as $key=>[$label,$max,$decimals]){
            $raw=opsText($_POST[$key]??'',25);
            if($raw===''){$values[$key]=null;continue;}
            $pattern=$decimals?'/^\d+(\.\d{1,2})?$/D':'/^\d+$/D';
            if(!preg_match($pattern,$raw)||(float)$raw<0||(float)$raw>$max)throw new DomainException('Check the entered quantity and units for '.$label.'.');
            $values[$key]=$raw;
        }
        if(($values['systolic_mmhg']===null)!==($values['diastolic_mmhg']===null))throw new DomainException('Enter both blood pressure values or leave both blank.');
        foreach($notes as $key=>$label)$values[$key]=opsText($_POST[$key]??'',2000)?:null;
        $status=$action==='finalize'?'finalized':'draft';
        if($status==='finalized' && !array_filter($values,fn($value)=>$value!==null))throw new DomainException('Enter at least one recorded observation before finalizing.');
        $columns=array_keys($values);$items=array_values($values);
        // Column names come from the fixed field list above, never from request keys.
        if($old){
            $set=implode(',',array_map(fn($col)=>$col.'=?',$columns));
            opsQuery("UPDATE medx_visit_intake SET ".$set.",status=?,updated_by=?,finalized_by=?,finalized_at=? WHERE id=? AND organization_id=? AND practice_id=?",
                [...$items,$status,$user['id'],$status==='finalized'?$user['id']:null,$status==='finalized'?opsNow():null,$old['id'],...opsParams($user,$practice)]);
            $id=(int)$old['id'];
        }else{
            $marks=implode(',',array_fill(0,count($items)+7,'?'));
            opsQuery("INSERT INTO medx_visit_intake(organization_id,practice_id,visit_id,".implode(',',$columns).",status,recorded_by,finalized_by,finalized_at) VALUES(".$marks.")",
                [...opsParams($user,$practice),$visitId,...$items,$status,$user['id'],$status==='finalized'?$user['id']:null,$status==='finalized'?opsNow():null]);
            global $pdo;$id=(int)$pdo->lastInsertId();
        }
        opsAudit($user,'intake_'.$status,'intake',$id,(int)$v['patient_id'],(int)$practice['id']);
    });
    if(!$error)opsRedirect('intake.php',$pid,['visit_id'=>$visitId]);
}
if($visitId)$intake=opsQuery("SELECT * FROM medx_visit_intake WHERE organization_id=? AND practice_id=? AND visit_id=?",[...opsParams($user,$practice),$visitId])->fetch()?:null;
$canEdit=$manage && $visit && in_array($visit['status'],['waiting','in_progress'],true) && (!$intake || $intake['status']!=='finalized');
opsStart('Patient Intake','Record measurements and reported history for checked-in encounters.','intake.php',$practice,$practices,$error);
?>
<?php if(!$visit): ?>
<section class="ops-panel"><h2>Select encounter</h2>
<?php $rows=opsVisits($user,$practice);if(!$rows):opsEmpty('No encounters available','Check in a patient from the appointment schedule.','heart-pulse');else:?>
<div class="ops-table-scroll"><table class="ops-table"><thead><tr><th>Patient</th><th>Encounter</th><th>Service date</th><th>Status</th><th>Action</th></tr></thead><tbody><?php foreach($rows as $row):?><tr><td><strong><?=e($row['patient_name'])?></strong><small><?=e($row['patient_number'])?></small></td><td><?=e($row['encounter_number'])?></td><td><?=e($row['service_date'])?></td><td><?php opsBadge($row['status']);?></td><td><a class="ops-btn small" href="<?=e(opsUrl('intake.php',$pid,['visit_id'=>(int)$row['id']]))?>">Open intake</a></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
<?php else:$patient=opsPatient($user,$practice,(int)$visit['patient_id'],false);?>
<section class="ops-panel"><div class="ops-workcard-head"><div><h2><?=e($patient['first_name'].' '.$patient['last_name'])?></h2><p><?=e($patient['patient_number'])?> · <?=e($visit['encounter_number'])?> · <?=e($visit['service_date'])?></p></div><?php opsBadge($intake['status']??'pending');?></div><a class="ops-btn secondary small" href="<?=e(opsUrl('intake.php',$pid))?>">Choose encounter</a></section>
<section class="ops-panel"><h2>Measurements and reported history</h2>
<p class="ops-subtle">Record observed values only. Blank means not recorded. This academic intake workspace does not interpret vitals, verify medication lists, prescribe or alert on clinical risk.</p>
<?php if(!$canEdit && !$intake):opsEmpty('No intake recorded','This account or encounter does not allow editing.');else:?>
<form method="post"><?php opsFormToken($practice);?><input type="hidden" name="visit_id" value="<?=$visitId?>">
<div class="ops-fields"><?php foreach($fields as $key=>[$label,$max,$decimals]):?><label><?=e($label)?><input type="number" min="0" max="<?=$max?>" step="<?=$decimals?'0.01':'1'?>" name="<?=e($key)?>" value="<?=e($_POST[$key]??$intake[$key]??'')?>" <?=$canEdit?'':'readonly'?>></label><?php endforeach;?>
<?php foreach($notes as $key=>$label):?><label class="ops-wide"><?=e($label)?><textarea name="<?=e($key)?>" maxlength="2000" <?=$canEdit?'':'readonly'?>><?=e($_POST[$key]??$intake[$key]??'')?></textarea></label><?php endforeach;?></div>
<?php if($canEdit):?><div class="ops-actions"><button class="ops-btn secondary" name="action" value="save">Save draft</button><button class="ops-btn" name="action" value="finalize">Finalize and lock</button></div><p class="ops-subtle">Finalizing locks this training record; it is not a legally validated clinical signature.</p><?php else:?><p class="ops-subtle"><?= $intake['status']==='finalized'?'Finalized intake is read-only.':'This encounter is read-only.' ?></p><?php endif;?></form><?php endif;?></section>
<?php endif;opsEnd();?>
