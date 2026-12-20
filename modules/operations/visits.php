<?php
declare(strict_types=1);
require_once __DIR__.'/../../config/operations-functions.php';
require_once __DIR__.'/../../includes/operations-layout.php';
requirePermission('visits.view');
[$user,$practices,$practice]=opsContext();$pid=(int)$practice['id'];$error='';
$manage=hasPermission('visits.manage');$billing=hasPermission('visits.billing')&&hasPermission('charges.manage');
$states=['waiting','in_progress','ready_for_billing','charge_linked','cancelled'];
$status=is_string($_GET['status']??null)&&in_array($_GET['status'],$states,true)?$_GET['status']:'';
$focus=opsId($_GET['id']??0);$patientId=opsId($_GET['patient_id']??0);
if($_SERVER['REQUEST_METHOD']==='POST'){
    opsRequireCsrf();$focus=opsId($_POST['visit_id']??0);
    $error=opsTransaction(function()use($user,$practice,$focus){
        $action=opsText($_POST['action']??'',30);
        if($action==='attach'){
            requirePermission('visits.billing');requirePermission('charges.manage');
            opsVisit($user,$practice,$focus,true);opsAttachCharge($focus,opsId($_POST['charge_id']??0));
        }elseif($action==='release_void'){opsDetachVoid($user,$practice,$focus);}
        else{opsVisitAction($user,$practice,$focus,$action,$_POST);}
    });
    if(!$error)opsRedirect('visits.php',$pid,['id'=>$focus]);
}
if($focus){try{$record=opsVisit($user,$practice,$focus);$patientId=(int)$record['patient_id'];$status='';}catch(DomainException $e){http_response_code(404);exit('Encounter not found.');}}
if($patientId){try{opsPatient($user,$practice,$patientId,false);}catch(DomainException $e){http_response_code(404);exit('Patient not found.');}}
$rows=opsVisits($user,$practice,$status,$patientId);
if($focus)$rows=array_values(array_filter($rows,fn($r)=>(int)$r['id']===$focus));
$counts=opsQuery("SELECT status,COUNT(*) n FROM medx_visits WHERE organization_id=? AND practice_id=? GROUP BY status",opsParams($user,$practice))->fetchAll(PDO::FETCH_KEY_PAIR);
opsStart('Encounter Worklist','Track the visit, receive documentation and hand off to billing.','visits.php',$practice,$practices,$error);
?>
<div class="ops-stat-grid"><?php opsStat('Waiting',(int)($counts['waiting']??0));opsStat('In progress',(int)($counts['in_progress']??0));opsStat('Ready for billing',(int)($counts['ready_for_billing']??0),'Needs a charge',true);opsStat('Charge linked',(int)($counts['charge_linked']??0),'Not necessarily paid');?></div>
<div class="ops-panel">
<form class="ops-toolbar" method="get"><input type="hidden" name="practice_id" value="<?=$pid?>"><label>Encounter status<select name="status"><option value="">All statuses</option><?php foreach($states as $v):?><option value="<?=e($v)?>" <?=$status===$v?'selected':''?>><?=e(opsLabel($v))?></option><?php endforeach;?></select></label><button class="ops-btn secondary">Filter</button><a class="ops-btn secondary" href="<?=e(opsUrl('visits.php',$pid))?>">All encounters</a></form>
<?php if(!$rows):opsEmpty('No matching encounters','Check in an appointment to create an encounter.');else:?>
<div class="ops-worklist">
<?php foreach($rows as $v):$id=(int)$v['id'];?>
<article class="ops-workcard">
<div class="ops-workcard-head"><div>
<h3><?php if(hasPermission('patients.view')):?><a href="<?=e(isset($user['provider_account'])?BASE_URL.'modules/advanced/chart.php?practice_id='.$pid.'&patient_id='.(int)$v['patient_id']:BASE_URL.'modules/patients/view.php?id='.(int)$v['patient_id'])?>"><?=e($v['patient_name'])?></a><?php else:?><?=e($v['patient_name'])?><?php endif;?></h3>
<div class="ops-meta"><?=e($v['encounter_number'])?> · <?=e($v['patient_number'])?> · <?=e($v['service_date'])?> · <?=e($v['provider_name'])?></div>
<div class="ops-meta"><?=e(opsLabel($v['visit_type']))?></div></div>
<div class="ops-actions"><?php opsBadge($v['status']);?>
<?php if(hasPermission('clinical.view')): ?><a class="ops-btn small secondary" href="<?=BASE_URL?>modules/advanced/chart.php?practice_id=<?=$pid?>&amp;patient_id=<?=(int)$v['patient_id']?>&amp;visit_id=<?=$id?>">SOAP chart</a><?php endif; ?>
<?php if(hasPermission('intake.view')): ?><a class="ops-btn small secondary" href="<?=e(opsUrl('intake.php',$pid,['visit_id'=>$id]))?>">Patient intake</a><?php endif; ?></div></div>
<div class="ops-divider"></div>
<div class="ops-meta">Documentation: <?php opsBadge($v['documentation_status']);?> · Checked in <?=e(opsLocal($v,'checked_in_at'))?></div>
<?php if(hasPermission('insurance.manage') || hasPermission('eligibility.manage') || $billing):
$policy=opsQuery("SELECT i.id,py.payer_name,i.plan_name FROM patient_insurances i
    JOIN payers py ON py.id=i.payer_id AND py.organization_id=i.organization_id
    WHERE i.organization_id=? AND i.practice_id=? AND i.patient_id=? AND i.status='active'
    AND i.insurance_priority='primary' AND i.effective_date<=? AND (i.termination_date IS NULL OR i.termination_date>=?)
    ORDER BY i.id DESC LIMIT 1",
    [$user['organization_id'],$pid,$v['patient_id'],$v['service_date'],$v['service_date']])->fetch();
$check=$policy?opsQuery("SELECT result,verification_mode,checked_at FROM eligibility_checks
    WHERE organization_id=? AND practice_id=? AND insurance_id=? AND service_date=? ORDER BY id DESC LIMIT 1",
    [$user['organization_id'],$pid,$policy['id'],$v['service_date']])->fetch():null;
?>
<div class="ops-meta">Recorded primary coverage:
    <?php if($policy): ?><?=e($policy['payer_name'])?><?= $policy['plan_name']?' · '.e($policy['plan_name']):'' ?><?php else: ?>No active primary policy recorded for date of service<?php endif; ?>
</div>
<div class="ops-meta">Eligibility record:
    <?= $check?e(opsLabel($check['result']).' · '.opsLabel($check['verification_mode'])):'No check recorded for service date' ?>
    · Verify with payer; local result is not a coverage guarantee.
</div>
<div class="ops-actions" style="margin-top:10px">
<?php if($policy && hasPermission('eligibility.manage')): ?><a class="ops-btn small secondary" href="<?=BASE_URL?>modules/eligibility/index.php?id=<?=(int)$policy['id']?>&amp;service_date=<?=e($v['service_date'])?>">Review eligibility</a><?php endif;?>
<?php if(hasPermission('insurance.manage')): ?><a class="ops-btn small secondary" href="<?=BASE_URL?>modules/insurance/index.php?search=<?=e(rawurlencode($v['patient_number']))?>">Manage insurance</a><?php endif;?>
<?php if(hasPermission('authorizations.view') && hasPermission('patients.view')): ?><a class="ops-btn small secondary" href="<?=BASE_URL?>modules/authorizations/index.php?patient_id=<?=(int)$v['patient_id']?>">Authorization</a><?php endif;?>
<?php if(hasPermission('referrals.view') && hasPermission('patients.view')): ?><a class="ops-btn small secondary" href="<?=BASE_URL?>modules/referrals/index.php?patient_id=<?=(int)$v['patient_id']?>">Referral</a><?php endif;?>
<?php if(hasPermission('medical_records.view') && hasPermission('patients.view')): ?><a class="ops-btn small secondary" href="<?=BASE_URL?>modules/patients/view.php?id=<?=(int)$v['patient_id']?>&amp;tab=medical-records">Medical records</a><?php endif;?>
</div>
<?php endif;?>

<?php if($v['billing_note'] && ($manage || $billing)):?><p><?=nl2br(e($v['billing_note']))?></p><?php endif;?>
<?php if($manage && in_array($v['status'],['waiting','in_progress'],true)):?>
<form method="post" style="margin-top:14px">
<?php opsFormToken($practice);?><input type="hidden" name="visit_id" value="<?=$id?>">
<div class="ops-fields">
<label>Documentation status<select name="documentation_status"><option value="pending">Pending receipt</option><option value="received" <?=$v['documentation_status']==='received'?'selected':''?>>Documentation received</option></select></label>
<label>Billing coordination note<textarea maxlength="1000" name="billing_note" placeholder="Administrative notes only"><?=e($v['billing_note']??'')?></textarea></label>
</div><div class="ops-actions"><button name="action" value="save" class="ops-btn secondary">Save notes</button>
<?php if($v['status']==='waiting'):?><button name="action" value="start" class="ops-btn">Start encounter</button><button name="action" value="cancel" class="ops-btn danger">Cancel check-in</button><?php else:?><button name="action" value="checkout" class="ops-btn">Checkout &amp; send to billing</button><?php endif;?></div>
</form>
<?php endif;?>
<?php if($billing && $v['status']==='ready_for_billing'):
$charges=opsQuery("SELECT c.id,c.charge_number,c.status FROM charges c WHERE c.organization_id=? AND c.practice_id=? AND c.patient_id=? AND c.provider_id=? AND c.service_date=? AND c.status<>'void'
AND NOT EXISTS(SELECT 1 FROM medx_visits x WHERE x.charge_id=c.id)
ORDER BY c.id DESC",[$user['organization_id'],$pid,$v['patient_id'],$v['provider_id'],$v['service_date']])->fetchAll();
?>
<div class="ops-divider"></div><div class="ops-actions"><a class="ops-btn" href="<?=BASE_URL?>modules/charges/create.php?visit_id=<?=$id?>"><i data-lucide="plus"></i>Create linked charge</a></div>
<?php if($charges):?><form method="post" class="ops-toolbar" style="margin-top:12px"><?php opsFormToken($practice);?><input type="hidden" name="visit_id" value="<?=$id?>"><input type="hidden" name="action" value="attach"><label>Or link matching existing charge<select name="charge_id" required><option value="">Select charge</option><?php foreach($charges as $c):?><option value="<?=(int)$c['id']?>"><?=e($c['charge_number'].' · '.opsLabel($c['status']))?></option><?php endforeach;?></select></label><button class="ops-btn secondary">Link charge</button></form><?php endif;?>
<?php elseif($billing && $v['status']==='charge_linked'):?>
<div class="ops-divider"></div>
<?php if($v['charge_number']):?><div class="ops-actions"><a class="ops-btn secondary" href="<?=BASE_URL?>modules/charges/view.php?id=<?=(int)$v['charge_id']?>"><?=e($v['charge_number'])?></a><?php opsBadge($v['charge_status']);if($v['charge_status']==='void')opsActionForm($practice,'release_void','visit_id',$id,'Release voided charge','danger');?></div><?php else:?><p class="ops-subtle">Linked charge cannot be matched. Ask an administrator to review the recorded linkage.</p><?php endif;?>
<?php endif;?>
</article>
<?php endforeach;?>
</div><?php endif;?></div>
<?php opsEnd();?>
