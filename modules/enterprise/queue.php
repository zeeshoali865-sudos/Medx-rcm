<?php
declare(strict_types=1);
require_once __DIR__.'/../../config/enterprise-functions.php';
requirePermission('dashboard.view');
$actor=requireLogin();$practices=opsPracticeList();$practice=entPractice($practices);
if(!$practice){http_response_code(403);exit('No active practice is assigned.');}
$pid=(int)$practice['id'];$v2=opsInstalled();$v3=advInstalled();
$key=is_string($_GET['queue']??null)?$_GET['queue']:'';
$available=entQueues($actor,$practice,$v2,$v3,false);$selected=null;
foreach($available as $item)if($item['key']===$key)$selected=$item;
if(!$selected){http_response_code(403);exit('Queue not available.');}
$result=entQueueRecords($key,$actor,$practice,$v2,$v3);
$pageTitle=$selected['title'];require __DIR__.'/../../includes/header.php';
?>
<div class="ent-page">
 <section class="ent-intro ent-simple-intro"><div>
   <a class="ent-inline-link" href="<?=e(entLink('dashboards/index.php',['practice_id'=>$pid]))?>"><i data-lucide="arrow-left"></i> Enterprise Workspace</a>
   <h1><?=e($selected['title'])?></h1><p class="ent-subtitle"><?=e($practice['practice_name'])?> · <?=e($selected['hint'])?></p>
   <div class="ent-intro-links"><a class="ent-primary" href="<?=e($selected['url'])?>">Open module <i data-lucide="arrow-right"></i></a></div>
 </div></section>
 <section class="ent-section">
  <div class="ent-section-head"><div><h2>Queue records</h2><p><?= $result['total']===null?'Record count unavailable':number_format($result['total']).' matching records' ?> · Page <?=$result['page']?> · Up to 50 per page</p></div></div>
  <?php if($result['error']):?><div class="ent-warning">Queue data is temporarily unavailable. Open the associated module or contact the administrator.</div>
  <?php elseif(!$result['rows']):?><div class="ent-empty">No records match this queue on the selected page.</div>
  <?php else:?><div class="ent-table-wrap"><table class="ent-table">
    <thead><tr><th scope="col">Reference</th><th scope="col">Patient</th><th scope="col">Record date (stored)</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead>
    <tbody><?php foreach($result['rows'] as $row):?><tr>
      <td><?=e($row['reference'])?></td><td><?=e($row['patient_name']??'—')?></td><td><?=e(substr((string)$row['record_date'],0,10)?:'—')?></td><td><span class="ent-row-status"><?=e(opsLabel($row['status']))?></span></td>
      <td><a class="ent-inline-link" href="<?=e($row['url'])?>">Open <i data-lucide="arrow-right"></i></a></td>
    </tr><?php endforeach;?></tbody>
  </table></div><?php endif;?>
  <nav class="ent-pagination" aria-label="Queue pages">
   <?php if($result['page']>1):?><a class="ent-secondary" href="<?=e(entLink('modules/enterprise/queue.php',['practice_id'=>$pid,'queue'=>$key,'page'=>$result['page']-1]))?>">Previous</a><?php endif;?>
   <?php if($result['page']<1000 && $result['total']!==null && $result['page']*50<$result['total']):?><a class="ent-secondary" href="<?=e(entLink('modules/enterprise/queue.php',['practice_id'=>$pid,'queue'=>$key,'page'=>$result['page']+1]))?>">Next</a><?php endif;?>
  </nav>
 </section>
</div>
<?php require __DIR__.'/../../includes/footer.php';?>
