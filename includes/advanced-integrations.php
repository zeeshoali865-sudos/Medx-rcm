<?php
$claims=hasPermission('claims.view')?opsQuery("SELECT id,claim_number,service_date,status FROM claims WHERE organization_id=? AND practice_id=? AND patient_id=? AND status<>'void' ORDER BY id DESC LIMIT 150",$args)->fetchAll():[];
$policies=hasPermission('eligibility.manage')?opsQuery("SELECT i.id,p.payer_name,i.insurance_priority FROM patient_insurances i JOIN payers p ON p.id=i.payer_id AND p.organization_id=i.organization_id
WHERE i.organization_id=? AND i.practice_id=? AND i.patient_id=? AND i.status='active' ORDER BY i.id DESC",$args)->fetchAll():[];
$meds=hasPermission('medications.view')?opsQuery("SELECT id,medication_name FROM medx_medication_records WHERE organization_id=? AND practice_id=? AND patient_id=? AND record_type='prescription_draft' AND status='reviewed_draft' ORDER BY id DESC",$args)->fetchAll():[];
$rows=opsQuery("SELECT * FROM medx_integration_jobs WHERE organization_id=? AND practice_id=? AND patient_id=? ORDER BY id DESC LIMIT 150",$args)->fetchAll();
?>
<div class="adv-notice">Sandbox only. The following connectors are not configured: claims clearinghouse, payer eligibility, pharmacy eRx. A local test result does not mean a real claim, eligibility inquiry or prescription was transmitted or accepted, and does not change the original records.</div>
<div class="adv-workflow">
<?php foreach([['Clearinghouse','Claim transaction test','claim',$claims,'claim_number'],['Eligibility','Payer inquiry test','eligibility',$policies,'payer_name'],['Pharmacy','eRx draft test','pharmacy',$meds,'medication_name']] as [$title,$desc,$kind,$records,$label]):?>
<article><h3><?=e($title)?></h3><span class="ops-pill cancelled">Not connected</span><p><?=e($desc)?></p>
<?php if($canManage&&$records):$options=[];foreach($records as $r)$options[$r['id']]=$r[$label].($kind==='claim'?' · '.$r['service_date']:'');
advForm($practice,$patientId,'create');?><input type="hidden" name="job_type" value="<?=e($kind)?>"><div class="ops-fields"><?php advSelect('source_id','Source record',$options);if($kind==='eligibility')advInput('service_date','Service date','date',opsToday($practice),10,true);?></div><?php advButton('Queue local test','secondary');?></form><?php else:?><p>No eligible source records or no create permission.</p><?php endif;?>
</article><?php endforeach;?>
</div>
<section class="ops-panel" style="margin-top:18px"><h2>Local test queue</h2><div class="ops-worklist">
<?php foreach($rows as $r):$id=(int)$r['id'];advCardStart($r['job_number'],$r['status'],'LOCAL TEST · '.opsLabel($r['job_type']).' · Source #'.$r['source_id']);advDetail('Test note',$r['note']);if($canManage&&$r['status']==='queued_test'):?><form method="post"><?php opsFormToken($practice);?><input type="hidden" name="patient_id" value="<?=$patientId?>"><input type="hidden" name="record_id" value="<?=$id?>"><div class="ops-fields"><?php advTextArea('note','Local test observation (optional)');?></div><div class="ops-actions"><button class="ops-btn" name="action" value="test_pass">Mark local test pass</button><button class="ops-btn secondary" name="action" value="test_fail">Mark local test fail</button><button class="ops-btn danger" name="action" value="cancelled">Cancel test</button></div></form><?php endif;?></article><?php endforeach;if(!$rows)opsEmpty('No test jobs','Queue a source record using the local test connectors.','network');?></div></section>
