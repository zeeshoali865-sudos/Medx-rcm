<?php
declare(strict_types=1);
require_once __DIR__.'/../../config/operations-functions.php';
require_once __DIR__.'/../../config/portal2-shared.php';
require_once __DIR__.'/../../includes/operations-layout.php';
requirePermission('portal.slots');requirePermission('appointments.manage');
if(!p2Installed()){http_response_code(503);exit('Import upgrade-portal-v2.sql first.');}
[$user,$practices,$practice]=opsContext();$pid=(int)$practice['id'];$scope=opsParams($user,$practice);$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    opsRequireCsrf();$error=opsTransaction(function()use($user,$practice,$scope){
        if(!opsQuery("SELECT id FROM practices WHERE organization_id=? AND id=? AND status='active' FOR UPDATE",$scope)->fetchColumn())throw new DomainException('Practice unavailable.');
        $action=$_POST['action']??'';
        if($action==='close'){
            $id=opsId($_POST['slot_id']??0);
            if(opsQuery("UPDATE medx_portal_slots SET status='closed',updated_by=? WHERE organization_id=? AND practice_id=? AND id=? AND status='published'",[$user['id'],...$scope,$id])->rowCount()!==1)throw new DomainException('Slot not available.');
            opsAudit($user,'portal_slot_closed','appointments',$id);return;
        }
        if($action!=='publish')throw new DomainException('Invalid action.');
        $provider=opsId($_POST['provider_id']??0);$facility=opsId($_POST['facility_id']??0);opsProvider($user,$practice,$provider);
        if($facility&&!opsQuery("SELECT id FROM medx_facilities WHERE organization_id=? AND practice_id=? AND id=? AND status='active'",[...$scope,$facility])->fetchColumn())throw new DomainException('Select an active location.');
        $type=opsText($_POST['visit_type']??'',30);if(!in_array($type,['new_patient','follow_up','consultation','telehealth'],true))throw new DomainException('Choose a supported appointment type.');
        $raw=opsText($_POST['start_local']??'',30);$zone=opsTimezone($practice['timezone']);
        $start=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$raw,$zone);
        $duration=opsId($_POST['duration_minutes']??0);
        if(!$start||$start->format('Y-m-d\TH:i')!==$raw||$start->getTimestamp()<=time()||$start->getTimestamp()>time()+90*86400||$duration<10||$duration>240||$duration%5!==0)throw new DomainException('Choose a valid slot within the next 90 days and duration of 10–240 minutes in 5-minute steps.');
        $end=$start->setTimestamp($start->getTimestamp()+$duration*60);
        if($end->format('Y-m-d')!==$start->format('Y-m-d'))throw new DomainException('Slot must finish on its starting date.');
        $utc=new DateTimeZone('UTC');$s=$start->setTimezone($utc)->format('Y-m-d H:i:s');$e=$end->setTimezone($utc)->format('Y-m-d H:i:s');
        if(opsQuery("SELECT id FROM medx_portal_slots WHERE organization_id=? AND practice_id=? AND provider_id=? AND status='published' AND start_at<? AND end_at>? LIMIT 1 FOR UPDATE",[...$scope,$provider,$e,$s])->fetchColumn()||
            opsQuery("SELECT id FROM medx_appointments WHERE organization_id=? AND practice_id=? AND provider_id=? AND status NOT IN ('cancelled','no_show') AND start_at<? AND end_at>? LIMIT 1 FOR UPDATE",[...$scope,$provider,$e,$s])->fetchColumn())throw new DomainException('Overlaps an existing published slot or appointment.');
        opsQuery("INSERT INTO medx_portal_slots(organization_id,practice_id,provider_id,facility_id,visit_type,start_at,end_at,service_date,practice_timezone,published_by) VALUES(?,?,?,?,?,?,?,?,?,?)",
          [...$scope,$provider,$facility?:null,$type,$s,$e,$start->format('Y-m-d'),$zone->getName(),$user['id']]);
        global $pdo;opsAudit($user,'portal_slot_published','appointments',(int)$pdo->lastInsertId());
    });
    if(!$error){$_SESSION['ops_success']='Slot updated.';header('Location: '.BASE_URL.'modules/portal/slots.php?practice_id='.$pid);exit;}
}
$providers=opsProviders($user,$practice);$locations=opsFacilities($user,$practice,true);
$rows=opsQuery("SELECT s.*,CONCAT(p.first_name,' ',p.last_name) AS provider_name, EXISTS(SELECT 1 FROM medx_appointments a WHERE a.organization_id=s.organization_id AND a.practice_id=s.practice_id AND a.provider_id=s.provider_id AND a.start_at<s.end_at AND a.end_at>s.start_at AND a.status NOT IN ('cancelled','no_show')) AS occupied FROM medx_portal_slots s JOIN providers p ON p.id=s.provider_id AND p.organization_id=s.organization_id AND p.practice_id=s.practice_id WHERE s.organization_id=? AND s.practice_id=? AND s.end_at>UTC_TIMESTAMP() ORDER BY s.start_at LIMIT 200",$scope)->fetchAll();
$events=opsQuery("SELECT e.event_type,e.created_at,a.appointment_number,CONCAT(p.first_name,' ',p.last_name) AS patient_name,e.reason FROM medx_portal_booking_events e JOIN medx_appointments a ON a.id=e.appointment_id AND a.organization_id=e.organization_id AND a.practice_id=e.practice_id AND a.patient_id=e.patient_id JOIN patients p ON p.id=e.patient_id AND p.organization_id=e.organization_id AND p.practice_id=e.practice_id WHERE e.organization_id=? AND e.practice_id=? ORDER BY e.id DESC LIMIT 50",$scope)->fetchAll();
opsStart('Special booking slots','Publish one-time appointment times. Automatic weekly availability is managed separately. Closing a slot does not cancel existing appointments.','slots.php',$practice,$practices,$error);
?>
<section class="ops-panel"><div class="ops-actions"><a class="ops-btn secondary" href="<?=BASE_URL?>modules/portal/availability.php?practice_id=<?=$pid?>">Configure recurring provider hours</a></div><h2>Publish a special time</h2><form method="post"><?php opsFormToken($practice);?><input type="hidden" name="action" value="publish"><div class="ops-fields">
<label>Provider<select name="provider_id" required><option value="">Select provider</option><?php foreach($providers as $p):?><option value="<?=(int)$p['id']?>"><?=e($p['first_name'].' '.$p['last_name'])?></option><?php endforeach;?></select></label>
<label>Location<select name="facility_id"><option value="0">Practice default / virtual</option><?php foreach($locations as $loc):?><option value="<?=(int)$loc['id']?>"><?=e($loc['facility_name'])?></option><?php endforeach;?></select></label>
<label>Visit type<select name="visit_type"><?php foreach(['new_patient','follow_up','consultation','telehealth'] as $type):?><option value="<?=e($type)?>"><?=e(p2Label($type))?></option><?php endforeach;?></select></label>
<label>Start (<?=e($practice['timezone'])?>)<input type="datetime-local" name="start_local" required></label><label>Minutes<input type="number" name="duration_minutes" min="10" max="240" step="5" value="30" required></label></div><button class="ops-btn">Publish slot</button></form></section>
<section class="ops-panel"><h2>Published slots</h2><div class="ops-worklist">
<?php foreach($rows as $r):?><article class="ops-workcard"><h3><?=e($r['provider_name'])?> · <?=e(p2DateTime($r['start_at'],$r['practice_timezone']))?></h3><p><?=e(p2Label($r['visit_type']))?> · <?=e($r['status']==='closed'?'Closed':($r['occupied']?'Occupied':'Available'))?></p><?php if($r['status']==='published'):?><?php opsActionForm($practice,'close','slot_id',(int)$r['id'],'Close slot','danger');?><?php endif;?></article><?php endforeach;if(!$rows):?><p>No future slots published.</p><?php endif;?></div></section>
<section class="ops-panel"><h2>Recent patient booking activity</h2><div class="ops-worklist"><?php foreach($events as $ev):?><article class="ops-workcard"><h3><?=e($ev['patient_name'])?> · <?=e(p2Label($ev['event_type']))?></h3><p><?=e($ev['appointment_number'])?> · <?=e($ev['created_at'])?> UTC</p><?php if($ev['reason']):?><p><?=e($ev['reason'])?></p><?php endif;?></article><?php endforeach;if(!$events):?><p>No portal booking activity.</p><?php endif;?></div></section>
<?php opsEnd();?>
