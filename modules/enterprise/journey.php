<?php
declare(strict_types=1);
require_once __DIR__.'/../../config/patient-account-functions.php';
require_once __DIR__.'/../../config/enterprise-functions.php';
$patient=paPatient(opsId($_GET['id']??0));
$id=(int)$patient['id'];
$items=entPatientQueues($patient,opsInstalled(),advInstalled());
$pageTitle='Patient Journey';require __DIR__.'/../../includes/header.php';
?>
<div class="ent-page">
  <section class="ent-intro ent-simple-intro">
    <div><a class="ent-inline-link" href="<?=e(entLink('modules/patients/view.php',['id'=>$id]))?>"><i data-lucide="arrow-left"></i> Patient account</a>
      <h1><?=e($patient['first_name'].' '.$patient['last_name'])?></h1><p class="ent-subtitle"><?=e($patient['patient_number'])?> · <?=e($patient['practice_name'])?> · <?=e(ucfirst($patient['status']))?></p>
      <p class="ent-subtitle">Care-to-billing overview · Read-only summary of existing records</p>
    </div>
  </section>
  <section class="ent-section"><div class="ent-section-head"><div><h2>Patient journey</h2><p>Open each permitted workspace to perform actions. Counts are record totals, not clinical or billing completion indicators.</p></div></div>
   <?php if(!$items):?><div class="ent-empty">No permitted patient journey workspaces are available.</div><?php else:?>
   <div class="ent-journey">
   <?php foreach($items as $item):?><a class="ent-journey-row" href="<?=e($item['url'])?>"><span class="ent-icon"><i data-lucide="<?=e($item['icon'])?>"></i></span><span class="ent-journey-text"><strong><?=e($item['title'])?></strong><small><?=e($item['hint'])?></small></span><b><?= $item['count']===null?'—':number_format($item['count']) ?></b><i data-lucide="chevron-right"></i></a><?php endforeach;?>
   </div><?php endif;?>
  </section>
</div>
<?php require __DIR__.'/../../includes/footer.php';?>
