<?php
declare(strict_types=1);
require_once __DIR__.'/../../config/operations-functions.php';
require_once __DIR__.'/../../includes/operations-layout.php';
requirePermission('facilities.manage');
[$user,$practices,$practice]=opsContext();$pid=(int)$practice['id'];$error='';$edit=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
    opsRequireCsrf();
    $error=opsTransaction(function()use($user,$practice){
        $id=opsId($_POST['facility_id']??0);
        $name=opsText($_POST['facility_name']??'',150);$code=strtoupper(opsText($_POST['facility_code']??'',30));
        $address=opsText($_POST['address']??'',255);$phone=opsText($_POST['phone']??'',30);
        $status=opsText($_POST['status']??'',15);
        if(!$name||!preg_match('/^[A-Z0-9_-]{2,30}$/D',$code)||!in_array($status,['active','inactive'],true))throw new DomainException('Enter a location name, unique alphanumeric code and status.');
        if(!opsQuery("SELECT id FROM practices WHERE organization_id=? AND id=? AND status='active' FOR UPDATE",opsParams($user,$practice))->fetchColumn())throw new DomainException('Practice is inactive.');
        if(opsQuery("SELECT id FROM medx_facilities WHERE organization_id=? AND practice_id=? AND facility_code=? AND id<>?",[...opsParams($user,$practice),$code,$id])->fetchColumn())throw new DomainException('Location code already exists.');
        if($id){
            if(!opsQuery("SELECT id FROM medx_facilities WHERE organization_id=? AND practice_id=? AND id=? FOR UPDATE",[...opsParams($user,$practice),$id])->fetchColumn())throw new DomainException('Location not found.');
            if($status==='inactive' && opsQuery("SELECT id FROM medx_appointments WHERE organization_id=? AND practice_id=? AND facility_id=? AND status IN('scheduled','confirmed','checked_in') LIMIT 1",[...opsParams($user,$practice),$id])->fetchColumn())throw new DomainException('Reschedule or resolve open appointments before deactivating this location.');
            opsQuery("UPDATE medx_facilities SET facility_name=?,facility_code=?,address=?,phone=?,status=? WHERE organization_id=? AND practice_id=? AND id=?",[$name,$code,$address?:null,$phone?:null,$status,...opsParams($user,$practice),$id]);
        }else{
            opsQuery("INSERT INTO medx_facilities(organization_id,practice_id,facility_name,facility_code,address,phone,status,created_by) VALUES(?,?,?,?,?,?,?,?)",[...opsParams($user,$practice),$name,$code,$address?:null,$phone?:null,$status,$user['id']]);
            global $pdo;$id=(int)$pdo->lastInsertId();
        }
        opsAudit($user,'facility_saved','facilities',$id);
    });
    if(!$error)opsRedirect('facilities.php',$pid);
}
$rows=opsFacilities($user,$practice);
$editId=opsId($_POST['facility_id']??$_GET['edit']??0);
if($editId){foreach($rows as $row)if((int)$row['id']===$editId){$edit=$row;break;}if(!$edit){http_response_code(404);exit('Location not found.');}}
opsStart('Service Locations','Manage practice-specific clinics and service locations.','facilities.php',$practice,$practices,$error);
?>
<div class="ops-stat-grid"><?php opsStat('Locations',count($rows),'Selected practice',true);opsStat('Active locations',count(array_filter($rows,fn($f)=>$f['status']==='active')));?></div>
<div class="ops-two">
<section class="ops-panel"><h2>Location directory</h2>
<?php if(!$rows):opsEmpty('No locations yet','Create a location, or use the default practice location when booking.','map-pin');else:?>
<div class="ops-table-scroll"><table class="ops-table"><thead><tr><th>Location</th><th>Contact</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach($rows as $f):?><tr><td><strong><?=e($f['facility_name'])?></strong><small><?=e($f['facility_code'])?></small></td><td><?=e($f['phone']??'—')?><small><?=e($f['address']??'')?></small></td><td><?php opsBadge($f['status']);?></td><td><a class="ops-btn small secondary" href="<?=e(opsUrl('facilities.php',$pid,['edit'=>(int)$f['id']]))?>">Edit</a></td></tr><?php endforeach;?>
</tbody></table></div><?php endif;?></section>
<section class="ops-panel"><h2><?=$edit?'Edit location':'Add service location'?></h2>
<form method="post"><?php opsFormToken($practice);?><input type="hidden" name="facility_id" value="<?=(int)($edit['id']??0)?>">
<div class="ops-fields">
<label>Location name<input name="facility_name" maxlength="150" required value="<?=e($_POST['facility_name']??$edit['facility_name']??'')?>"></label>
<label>Location code<input name="facility_code" maxlength="30" required placeholder="CLINIC-01" value="<?=e($_POST['facility_code']??$edit['facility_code']??'')?>"></label>
<label class="ops-wide">Address<input name="address" maxlength="255" value="<?=e($_POST['address']??$edit['address']??'')?>"></label>
<label>Phone<input name="phone" maxlength="30" value="<?=e($_POST['phone']??$edit['phone']??'')?>"></label>
<label>Status<select name="status"><option value="active">Active</option><option value="inactive" <?=($_POST['status']??$edit['status']??'active')==='inactive'?'selected':''?>>Inactive</option></select></label>
</div><div class="ops-actions"><button class="ops-btn">Save location</button><?php if($edit):?><a class="ops-btn secondary" href="<?=e(opsUrl('facilities.php',$pid))?>">New location</a><?php endif;?></div></form>
<p class="ops-subtle">Scheduling locations do not automatically set claim place-of-service codes or billing addresses.</p></section></div>
<?php opsEnd();?>
