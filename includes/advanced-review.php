<?php
$today=opsToday($practice);
$active=(int)opsQuery("SELECT COUNT(*) FROM patients WHERE organization_id=? AND practice_id=? AND status='active'",$scope)->fetchColumn();
$missingCoverage=opsQuery("SELECT p.id,p.patient_number,CONCAT(p.first_name,' ',p.last_name) AS name
 FROM patients p WHERE p.organization_id=? AND p.practice_id=? AND p.status='active'
 AND NOT EXISTS(SELECT 1 FROM patient_insurances i WHERE i.organization_id=p.organization_id AND i.practice_id=p.practice_id
 AND i.patient_id=p.id AND i.status='active' AND i.insurance_priority='primary' AND i.effective_date<=? AND(i.termination_date IS NULL OR i.termination_date>=?))
 ORDER BY p.last_name LIMIT 200",[...$scope,$today,$today])->fetchAll();
$noShows=opsQuery("SELECT p.id,p.patient_number,CONCAT(p.first_name,' ',p.last_name) AS name,COUNT(*) AS n
 FROM medx_appointments a JOIN patients p ON p.id=a.patient_id AND p.organization_id=a.organization_id AND p.practice_id=a.practice_id
 WHERE a.organization_id=? AND a.practice_id=? AND a.status='no_show' AND a.service_date>=DATE_SUB(?,INTERVAL 90 DAY) AND a.service_date<=?
 GROUP BY p.id,p.patient_number,p.first_name,p.last_name ORDER BY n DESC LIMIT 200",[...$scope,$today,$today])->fetchAll();
$openVisits=opsQuery("SELECT v.id AS visit_id,p.id,p.patient_number,CONCAT(p.first_name,' ',p.last_name) AS name,v.service_date,v.status
 FROM medx_visits v JOIN patients p ON p.id=v.patient_id AND p.organization_id=v.organization_id AND p.practice_id=v.practice_id
 WHERE v.organization_id=? AND v.practice_id=? AND v.status IN ('waiting','in_progress') AND v.documentation_status='pending'
 ORDER BY v.service_date LIMIT 200",$scope)->fetchAll();
$notes=[];$orders=[];$intake=[];$medDrafts=[];$canChart=hasPermission('clinical.view');
if($canChart)$notes=opsQuery("SELECT n.id AS note_id,n.visit_id,p.id,p.patient_number,CONCAT(p.first_name,' ',p.last_name) AS name,n.created_at
 FROM medx_chart_notes n JOIN patients p ON p.id=n.patient_id AND p.organization_id=n.organization_id AND p.practice_id=n.practice_id
 WHERE n.organization_id=? AND n.practice_id=? AND n.status='draft' ORDER BY n.created_at LIMIT 200",$scope)->fetchAll();
if(hasPermission('orders.view'))$orders=opsQuery("SELECT o.id AS order_id,p.id,p.patient_number,CONCAT(p.first_name,' ',p.last_name) AS name,o.status,o.order_number
 FROM medx_clinical_orders o JOIN patients p ON p.id=o.patient_id AND p.organization_id=o.organization_id AND p.practice_id=o.practice_id
 WHERE o.organization_id=? AND o.practice_id=? AND o.status IN('draft','local_requested','result_recorded') ORDER BY o.created_at LIMIT 200",$scope)->fetchAll();
if(hasPermission('intake.view'))$intake=opsQuery("SELECT v.id AS visit_id,p.id,p.patient_number,CONCAT(p.first_name,' ',p.last_name) AS name,v.service_date
 FROM medx_visits v JOIN patients p ON p.id=v.patient_id AND p.organization_id=v.organization_id AND p.practice_id=v.practice_id
 JOIN medx_visit_intake i ON i.visit_id=v.id AND i.organization_id=v.organization_id AND i.practice_id=v.practice_id
 WHERE v.organization_id=? AND v.practice_id=? AND i.status='draft' AND v.status<>'cancelled' ORDER BY v.service_date LIMIT 200",$scope)->fetchAll();
if(hasPermission('medications.view'))$medDrafts=opsQuery("SELECT m.id AS medication_id,p.id,p.patient_number,CONCAT(p.first_name,' ',p.last_name) AS name,m.medication_name
 FROM medx_medication_records m JOIN patients p ON p.id=m.patient_id AND p.organization_id=m.organization_id AND p.practice_id=m.practice_id
 WHERE m.organization_id=? AND m.practice_id=? AND m.record_type='prescription_draft' AND m.status='draft' ORDER BY m.created_at LIMIT 200",$scope)->fetchAll();
?>
<div class="adv-notice">Administrative documentation and outreach review only. These worklists do not diagnose disease, interpret vitals, rank clinical risk, infer due immunizations or recommend treatment. Absence of a record is not proof that care was missed.</div>
<div class="ops-stat-grid"><?php opsStat('Active patients',$active,'Selected practice',true);opsStat('No valid primary policy recorded',count($missingCoverage),'Up to 200 displayed');opsStat('No-show patients',count($noShows),'Last 90 days · up to 200');opsStat('Pending visit documentation',count($openVisits),'Up to 200');if($canChart)opsStat('Draft SOAP notes',count($notes),'Up to 200');if(hasPermission('orders.view'))opsStat('Open diagnostic workflow',count($orders),'Up to 200');?></div>
<?php
$lists=[
 ['Coverage record review',$missingCoverage,'No active primary policy for today','patients',fn($r)=>''],
 ['Appointment outreach',$noShows,'Recorded no-shows in the last 90 days','schedule',fn($r)=>$r['n'].' no-show(s)'],
 ['Open encounter documentation',$openVisits,'Documentation receipt pending','visits',fn($r)=>$r['service_date'].' · '.opsLabel($r['status'])]
];
if($canChart)$lists[]=['Draft SOAP notes',$notes,'Author documentation not finalized','chart',fn($r)=>$r['created_at']];
if(hasPermission('orders.view'))$lists[]=['Diagnostic order review',$orders,'Local draft/request/result workflow remains open','orders',fn($r)=>$r['order_number'].' · '.opsLabel($r['status'])];
if(hasPermission('intake.view'))$lists[]=['Draft intake records',$intake,'Intake not finalized','intake',fn($r)=>$r['service_date']];
if(hasPermission('medications.view'))$lists[]=['Medication draft review',$medDrafts,'Unreviewed local prescription preparation records','medications',fn($r)=>$r['medication_name']];
if($tab==='population')$lists=array_values(array_filter($lists,fn($x)=>in_array($x[3],['patients','schedule','visits'],true)));
else $lists=array_values(array_filter($lists,fn($x)=>!in_array($x[3],['patients','schedule'],true)));
foreach($lists as [$heading,$rows,$description,$route,$detail]):?>
<section class="ops-panel"><h2><?=e($heading)?></h2><p><?=e($description)?></p><?php if(!$rows){opsEmpty('No matching records','The current practice has no matching records in this worklist.');}else:?>
<div class="ops-table-scroll"><table class="ops-table"><thead><tr><th>Patient</th><th>Details</th><th>Action</th></tr></thead><tbody><?php foreach($rows as $r):$id=(int)$r['id'];$url=null;
if($route==='patients'&&hasPermission('patients.view'))$url=BASE_URL.'modules/patients/view.php?id='.$id;
elseif($route==='schedule'&&hasPermission('appointments.view'))$url=opsUrl('schedule.php',$pid,['patient_id'=>$id]);
elseif($route==='visits'&&hasPermission('visits.view'))$url=opsUrl('visits.php',$pid,['id'=>(int)$r['visit_id']]);
elseif($route==='intake'&&hasPermission('intake.view'))$url=opsUrl('intake.php',$pid,['visit_id'=>(int)$r['visit_id']]);
elseif($route==='chart'&&$canChart)$url=advUrl('chart',$pid,['patient_id'=>$id,'visit_id'=>(int)$r['visit_id']]);
elseif($route==='orders'&&hasPermission('orders.view'))$url=advUrl('orders',$pid,['patient_id'=>$id]);
elseif($route==='medications'&&hasPermission('medications.view'))$url=advUrl('medications',$pid,['patient_id'=>$id]);
?><tr><td><strong><?=e($r['name'])?></strong><small><?=e($r['patient_number'])?></small></td><td><?=e($detail($r))?></td><td><?php if($url):?><a class="ops-btn secondary small" href="<?=e($url)?>">Open record</a><?php else:?>Read-only worklist<?php endif;?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section><?php endforeach;?>
