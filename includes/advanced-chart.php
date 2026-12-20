<?php
$items=opsQuery("SELECT * FROM medx_chart_items WHERE organization_id=? AND practice_id=? AND patient_id=? ORDER BY item_type,id DESC LIMIT 200",$args)->fetchAll();
$notes=opsQuery("SELECT n.*,v.encounter_number,v.service_date FROM medx_chart_notes n JOIN medx_visits v ON v.id=n.visit_id AND v.organization_id=n.organization_id AND v.practice_id=n.practice_id AND v.patient_id=n.patient_id
WHERE n.organization_id=? AND n.practice_id=? AND n.patient_id=? ORDER BY v.service_date DESC,n.id DESC LIMIT 100",$args)->fetchAll();
$visitId=opsId($_POST['visit_id']??$_GET['visit_id']??0);
$selected=null;foreach($notes as $n)if((int)$n['visit_id']===$visitId){$selected=$n;break;}
if($visitId&&!isset($visits[$visitId])){
    // Permit read-only viewing of another encounter's note for an assigned patient, never editing.
    if(!isset($user['provider_account'])||!$selected)$visitId=0;
}
$editableEncounter=isset($visits[$visitId])&&(!isset($user['provider_account'])||!$selected||(int)$selected['author_id']===(int)$user['id']);
?>
<div class="adv-notice">Clinical documentation training workspace. No diagnostic or treatment recommendations are generated. Finalizing locks a note; legal electronic signatures and amendment workflows require further implementation.</div>
<div class="ops-two">
<section class="ops-panel"><h2>Problem &amp; allergy list</h2>
<?php if($canManage):advForm($practice,$patientId,'item_create');?><div class="ops-fields"><?php advSelect('item_type','Record type',['problem'=>'Reported problem','allergy'=>'Reported allergy']);advInput('item_name','Name / substance','text','',200,true);advTextArea('details','Source, reaction or context'); ?></div><?php advButton('Add chart item'); ?></form><div class="ops-divider"></div><?php endif;?>
<div class="ops-worklist"><?php foreach($items as $r):advCardStart($r['item_name'],$r['status'],opsLabel($r['item_type']));advDetail('Details',$r['details']);if($canManage&&$r['status']!=='entered_in_error'):advForm($practice,$patientId,'item_status',(int)$r['id']);?><div class="ops-toolbar"><?php advSelect('status','Change status',['active'=>'Active','inactive'=>'Inactive','entered_in_error'=>'Entered in error'],$r['status']);advButton('Update','secondary small');?></div></form><?php endif;?></article><?php endforeach;if(!$items)opsEmpty('No chart items','Record reported problems or allergies when documented.');?></div></section>
<section class="ops-panel"><h2>SOAP encounter notes</h2>
<form method="get" class="ops-toolbar"><input type="hidden" name="practice_id" value="<?=$pid?>"><input type="hidden" name="patient_id" value="<?=$patientId?>"><?php advSelect('visit_id','Encounter',$visits,$visitId);advButton('Open encounter','secondary');?></form>
<?php if($visitId&&$canManage&&$editableEncounter&&(!$selected||$selected['status']==='draft')):?>
<form method="post"><?php opsFormToken($practice);?><input type="hidden" name="patient_id" value="<?=$patientId?>"><input type="hidden" name="visit_id" value="<?=$visitId?>"><input type="hidden" name="expected_version" value="<?=(int)($selected['row_version']??0)?>">
<div class="ops-fields"><?php foreach(['subjective'=>'Subjective / reported history','objective'=>'Objective / observed findings','assessment'=>'Assessment (author entered)','plan'=>'Plan (author entered)'] as $key=>$label)advTextArea($key,$label,(string)($selected[$key]??''),8000);?></div>
<div class="ops-actions"><button class="ops-btn secondary" name="action" value="save_note">Save draft</button><button class="ops-btn" name="action" value="finalize_note">Finalize training note</button></div>
</form>
<?php elseif($visitId&&$selected):?><div class="ops-meta"><?php opsBadge($selected['status']);?> · <?=e($selected['encounter_number'])?></div><?php foreach(['subjective','objective','assessment','plan'] as $key)advDetail(opsLabel($key),$selected[$key]);?>
<?php elseif(!$visitId):?><p>Choose a checked-in encounter to open a SOAP note.</p><?php else:opsEmpty('No note recorded','Your role has view-only access.');endif;?>
<div class="ops-divider"></div><h2>Note history</h2>
<div class="ops-worklist"><?php foreach($notes as $n):advCardStart($n['encounter_number'],$n['status'],$n['service_date']);?><a class="ops-btn secondary small" href="<?=e(advUrl('chart',$pid,['patient_id'=>$patientId,'visit_id'=>(int)$n['visit_id']]))?>">Open note</a></article><?php endforeach;if(!$notes)opsEmpty('No SOAP notes','Encounter documentation will appear here.');?></div>
</section></div>
