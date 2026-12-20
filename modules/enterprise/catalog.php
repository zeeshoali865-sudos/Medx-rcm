<?php
declare(strict_types=1);
require_once __DIR__.'/../../includes/navigation.php';
requirePermission('dashboard.view');
$groups=medxVisibleNavigation();
$pageTitle='Module Directory';require __DIR__.'/../../includes/header.php';
?>
<div class="ent-page">
 <section class="ent-intro ent-simple-intro"><div><h1>Module directory</h1><p class="ent-subtitle">Find and open the tools assigned to your account.</p></div></section>
 <section class="ent-section" data-ent-filter-root>
   <label class="ent-filter"><i data-lucide="search"></i><input type="search" data-ent-filter placeholder="Search modules by name or category..." aria-label="Search modules" autocomplete="off"></label>
   <p class="ent-search-empty" data-ent-empty hidden>No matching module. Try another name.</p>
   <div class="ent-module-grid">
   <?php foreach($groups as $group=>$items):?><article class="ent-module-group" data-ent-group><h3><?=e(ucwords(strtolower($group)))?></h3>
      <?php foreach($items as $item):?><a data-ent-item data-ent-name="<?=e($group.' '.$item[0])?>" href="<?=BASE_URL.e($item[2])?>"><i data-lucide="<?=e($item[1])?>"></i><span><?=e($item[0])?></span><i data-lucide="chevron-right"></i></a><?php endforeach;?>
   </article><?php endforeach;?>
   </div>
 </section>
</div>
<?php require __DIR__.'/../../includes/footer.php';?>
