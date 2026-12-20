        </main>

    </div>

</div>

<?php

$medxDashboardJsVersion = filemtime(
    __DIR__ . '/../assets/js/dashboard.js'
);

?>

<?php if (hasPermission('dashboard.view')): ?>
<dialog id="ent-module-dialog" class="ent-dialog" aria-labelledby="ent-dialog-title">
 <div class="ent-dialog-head"><h2 id="ent-dialog-title">Find a module</h2><button type="button" id="ent-dialog-close" aria-label="Close module search"><i data-lucide="x"></i></button></div>
 <div data-ent-filter-root>
  <label class="ent-filter"><i data-lucide="search"></i><input id="ent-dialog-search" type="search" data-ent-filter placeholder="Search accessible modules..." aria-label="Search accessible modules" autocomplete="off"></label>
  <p class="ent-search-empty" data-ent-empty hidden>No matching modules.</p>
  <div class="ent-dialog-list">
   <?php foreach(medxVisibleNavigation() as $entGroup=>$entItems):?><section data-ent-group><h3><?=e($entGroup)?></h3>
    <?php foreach($entItems as $entItem):?><a data-ent-item data-ent-name="<?=e($entGroup.' '.$entItem[0])?>" href="<?=BASE_URL.e($entItem[2])?>"><i data-lucide="<?=e($entItem[1])?>"></i><span><?=e($entItem[0])?></span><i data-lucide="arrow-right"></i></a><?php endforeach;?>
   </section><?php endforeach;?>
  </div>
 </div>
</dialog>
<?php endif;?>
<script src="<?= BASE_URL ?>assets/vendor/lucide-local.js?v=1.8.0"></script>

<script src="<?= BASE_URL ?>assets/js/dashboard.js?v=<?= $medxDashboardJsVersion ?>"></script>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/responsive-workspace.css?v=<?= filemtime(__DIR__ . '/../assets/css/responsive-workspace.css') ?>">
<script src="<?= BASE_URL ?>assets/js/enterprise.js?v=4.0"></script>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/enterprise.css?v=4.0">
</body>

</html>