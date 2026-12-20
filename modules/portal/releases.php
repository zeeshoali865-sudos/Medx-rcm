<?php
declare(strict_types=1);
require_once __DIR__.'/../../config/operations-functions.php';
require_once __DIR__.'/../../config/patient-account-functions.php';
require_once __DIR__.'/../../config/portal2-shared.php';
require_once __DIR__.'/../../includes/operations-layout.php';
requirePermission('portal.records');requirePermission('patients.view');
if(!p2Installed()){http_response_code(503);exit('Import upgrade-portal-v2.sql first.');}
[$user,$practices,$practice]=opsContext();$pid=(int)$practice['id'];$patients=opsPatients($user,$practice);
$patientId=opsId($_POST['patient_id']??$_GET['patient_id']??0);$patient=null;$error='';if($patientId){try{$patient=opsPatient($user,$practice,$patientId,false);}catch(DomainException $e){http_response_code(404);exit('Patient not found.');}}
$kind=is_string($_POST['kind']??$_GET['kind']??null)?($_POST['kind']??$_GET['kind']):'soap';
$kinds=array_filter(p2Kinds(),fn($v)=>hasPermission($v[1])||($v[1]==='documents.view'&&hasPermission('medical_records.view')));
if(!isset($kinds[$kind]))$kind=array_key_first($kinds)??'';
$scope=[...opsParams($user,$practice),$patientId];
$allowed=static function(string $kind,array $row):bool{return $kind!=='document'||paCanViewDocument($row['category_slug']);};
if($_SERVER['REQUEST_METHOD']==='POST'){
    opsRequireCsrf();$error=opsTransaction(function()use($user,$practice,$patientId,$patient,$scope,$kind,$kinds,$allowed){
        if(!$patient||!isset($kinds[$kind]))throw new DomainException('Choose a patient and authorized record type.');
        if(isset($user['provider_account'])){
            if(!opsQuery("SELECT id FROM practices WHERE organization_id=? AND id=? AND status='active' FOR UPDATE",opsParams($user,$practice))->fetchColumn())throw new DomainException('Practice unavailable.');
            opsPatient($user,$practice,$patientId,false);
        }
        $id=opsId($_POST['source_id']??0);$action=$_POST['action']??'';
        $existing=opsQuery("SELECT * FROM medx_portal_record_releases WHERE organization_id=? AND practice_id=? AND patient_id=? AND record_type=? AND source_id=? FOR UPDATE",[...$scope,$kind,$id])->fetch();
        if($action==='revoke'){
            if(!$existing||$existing['status']!=='released')throw new DomainException('Release not found.');
            // A release may be revoked even when the source was later removed or invalidated.
            opsQuery("UPDATE medx_portal_record_releases SET status='revoked',revoked_by=?,revoked_at=UTC_TIMESTAMP() WHERE organization_id=? AND practice_id=? AND patient_id=? AND id=?",[$user['id'],...$scope,$existing['id']]);
            opsAudit($user,'portal_release_revoked','patient_portal',(int)$existing['id'],$patientId,(int)$practice['id']);return;
        }
        if($action!=='release'||($_POST['approve']??'')!=='yes'||$patient['status']!=='active')throw new DomainException('Confirm review and choose an active patient.');
        $rows=p2SourceRows($scope,$kind,$id);if(!$rows||!$allowed($kind,$rows[0]))throw new DomainException('Record not available for release.');
        $snapshot=p2Snapshot($kind,$rows[0]);if(!hash_equals($snapshot['hash'],(string)($_POST['source_hash']??'')))throw new DomainException('Record changed. Review it again before releasing.');
        opsQuery("INSERT INTO medx_portal_record_releases(organization_id,practice_id,patient_id,record_type,source_id,source_hash,released_by,released_at) VALUES(?,?,?,?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE source_hash=VALUES(source_hash),status='released',released_by=VALUES(released_by),released_at=UTC_TIMESTAMP(),revoked_by=NULL,revoked_at=NULL",
            [...$scope,$kind,$id,$snapshot['hash'],$user['id']]);
        $rid=(int)opsQuery("SELECT id FROM medx_portal_record_releases WHERE organization_id=? AND practice_id=? AND patient_id=? AND record_type=? AND source_id=?",[...$scope,$kind,$id])->fetchColumn();
        opsAudit($user,'portal_record_released','patient_portal',$rid,$patientId,(int)$practice['id']);
    });
    if(!$error){$_SESSION['ops_success']='Release updated.';header('Location: '.BASE_URL.'modules/portal/releases.php?'.http_build_query(['practice_id'=>$pid,'patient_id'=>$patientId,'kind'=>$kind]));exit;}
}
$recordPage=min(10000,max(1,opsId($_GET['page']??1)));$rows=$patient&&$kind?p2SourceRows($scope,$kind,null,$recordPage):[];$more=count($rows)>50;if($more)array_pop($rows);opsStart('Patient record release','Review finalized records and explicitly release them to the selected patient. Draft clinical notes and unreviewed orders never appear.','releases.php',$practice,$practices,$error);
?>
<section class="ops-panel"><form method="get" class="ops-toolbar"><input type="hidden" name="practice_id" value="<?=$pid?>"><label>Patient<select name="patient_id" required><option value="">Select patient</option><?php foreach($patients as $p):?><option value="<?=(int)$p['id']?>" <?=(int)$p['id']===$patientId?'selected':''?>><?=e($p['last_name'].', '.$p['first_name'].' · '.$p['patient_number'])?></option><?php endforeach;?></select></label><label>Record type<select name="kind"><?php foreach($kinds as $key=>$v):?><option value="<?=e($key)?>" <?=$key===$kind?'selected':''?>><?=e($v[0])?></option><?php endforeach;?></select></label><button class="ops-btn">Review records</button></form></section>
<?php if($patient):?><section class="ops-panel"><h2><?=e($patient['first_name'].' '.$patient['last_name'])?> · <?=e($kinds[$kind][0]??'No accessible records')?></h2><p>Check each record for disclosure. Changes to the underlying record automatically hide an old release until re-approved.</p><div class="ops-worklist">
<?php foreach($rows as $r):if(!$allowed($kind,$r))continue;$sid=(int)$r['id'];$snapshot=p2Snapshot($kind,$r);$rel=opsQuery("SELECT * FROM medx_portal_record_releases WHERE organization_id=? AND practice_id=? AND patient_id=? AND record_type=? AND source_id=?",[...$scope,$kind,$sid])->fetch()?:null;$current=$rel&&$rel['status']==='released'&&hash_equals($rel['source_hash'],$snapshot['hash']);?><article class="ops-workcard"><h3><?=e($snapshot['title'])?></h3><p><?=e($snapshot['date']??'Undated')?> · <?=e($current?'Released':($rel&&$rel['status']==='released'?'Source changed — hidden':'Not released'))?></p>
<details><summary>Review patient-facing content</summary><?php foreach($snapshot['fields'] as $label=>$value):?><p><strong><?=e($label)?></strong><br><?=nl2br(e((string)($value??'—')))?></p><?php endforeach;if($kind==='document'):?><p>Review actual document in patient Documents before approving. The approved file version alone is shared.</p><?php endif;?></details>
<?php if(!$current):?><form method="post"><?php opsFormToken($practice);?><input type="hidden" name="patient_id" value="<?=$patientId?>"><input type="hidden" name="kind" value="<?=e($kind)?>"><input type="hidden" name="source_id" value="<?=$sid?>"><input type="hidden" name="source_hash" value="<?=e($snapshot['hash'])?>"><input type="hidden" name="action" value="release"><label><input type="checkbox" name="approve" value="yes" required> I reviewed this specific version and approve patient access.</label> <button class="ops-btn small">Release record</button></form><?php endif;?>
<?php if($rel&&$rel['status']==='released'):?><form method="post"><?php opsFormToken($practice);?><input type="hidden" name="patient_id" value="<?=$patientId?>"><input type="hidden" name="kind" value="<?=e($kind)?>"><input type="hidden" name="source_id" value="<?=$sid?>"><button name="action" value="revoke" class="ops-btn small danger">Revoke release</button></form><?php endif;?></article><?php endforeach;if(!$rows):?><p>No eligible finalized records found in this category.</p><?php endif;?></div></section><?php endif;?>
<?php if($patient):?><nav class="ops-actions" aria-label="Release record pages"><?php if($recordPage>1):?><a class="ops-btn secondary" href="<?=e(BASE_URL.'modules/portal/releases.php?'.http_build_query(['practice_id'=>$pid,'patient_id'=>$patientId,'kind'=>$kind,'page'=>$recordPage-1]))?>">Previous page</a><?php endif;if($more&&$recordPage<10000):?><a class="ops-btn secondary" href="<?=e(BASE_URL.'modules/portal/releases.php?'.http_build_query(['practice_id'=>$pid,'patient_id'=>$patientId,'kind'=>$kind,'page'=>$recordPage+1]))?>">Next page</a><?php endif;?></nav><?php endif;?>
<?php opsEnd();?>
