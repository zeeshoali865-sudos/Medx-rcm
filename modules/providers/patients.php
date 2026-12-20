<?php
declare(strict_types=1);
require_once __DIR__.'/../../config/operations-functions.php';
requirePermission('patients.view');$user=requireLogin();
if(!isset($user['provider_account'])){http_response_code(403);exit('Linked provider account required.');}
[$user,$practices,$practice]=opsContext();
$patients=opsPatients($user,$practice);
$search=is_string($_GET['search']??null)?mb_substr(trim($_GET['search']),0,100):'';
if($search!=='')$patients=array_values(array_filter($patients,static fn($p)=>mb_stripos($p['first_name'].' '.$p['last_name'].' '.$p['patient_number'],$search)!==false));
$total=count($patients);$page=min(1000,max(1,opsId($_GET['page']??1)));$size=50;$patients=array_slice($patients,($page-1)*$size,$size);
$pageTitle='My Patients';require __DIR__.'/../../includes/header.php';
?>
<link rel="stylesheet" href="<?=BASE_URL?>assets/css/operations.css">
<div class="medx-ops">
<div class="ops-head"><div><h1>My Patients</h1><p>Active patients with an assigned appointment or encounter in your practice.</p></div><a class="ops-btn secondary" href="<?=BASE_URL?>dashboards/provider.php">My dashboard</a></div>
<section class="ops-panel"><div class="ops-toolbar"><form method="get" class="ops-toolbar"><label>Find a patient<input type="search" maxlength="100" name="search" value="<?=e($search)?>" placeholder="Name or patient number"></label><button class="ops-btn">Search</button></form><strong><?=$total?> matching patients</strong></div>
<div class="ops-worklist"><?php foreach($patients as $patient):?><article class="ops-workcard"><div class="ops-workcard-head"><div><h3><?=e($patient['first_name'].' '.$patient['last_name'])?></h3><p><?=e($patient['patient_number'])?></p></div><?php if(hasPermission('clinical.view')):?><a class="ops-btn secondary small" href="<?=BASE_URL?>modules/advanced/chart.php?practice_id=<?=(int)$practice['id']?>&amp;patient_id=<?=(int)$patient['id']?>">Open clinical chart</a><?php endif;?></div></article><?php endforeach;if(!$patients)opsEmpty('No assigned patients','Patients appear after a visit or non-cancelled appointment is assigned to you.');?></div>
<div class="ops-actions"><?php if($page>1):?><a class="ops-btn secondary" href="?<?=e(http_build_query(['page'=>$page-1,'search'=>$search]))?>">Previous</a><?php endif;if($total>$page*$size):?><a class="ops-btn secondary" href="?<?=e(http_build_query(['page'=>$page+1,'search'=>$search]))?>">Next</a><?php endif;?></div>
</section></div>
<?php require __DIR__.'/../../includes/footer.php';?>
