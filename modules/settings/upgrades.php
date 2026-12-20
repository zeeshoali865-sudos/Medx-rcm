<?php
declare(strict_types=1);
require_once __DIR__.'/../../config/auth.php';
require_once __DIR__.'/../../config/migration-functions.php';
requirePermission('settings.manage');$actor=requireLogin();
if(!in_array('admin',array_column(getUserRoles(),'role_slug'),true)){http_response_code(403);exit('Administrator only.');}
$local=medxLocalRequest();$notice=[];$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!$local){http_response_code(403);exit('Remote migrations use the separate CLI account.');}
    if(!verifyCsrf($_POST['csrf_token']??null)){http_response_code(403);exit('Invalid security token.');}
    if(($_POST['confirm_backup']??'')!=='yes')$error='Confirm that you exported the database backup first.';
    else try{$notice=mxApply($pdo);}catch(Throwable $ex){error_log('MEDX upgrade: '.get_class($ex).' '.$ex->getCode());$error=$ex instanceof PDOException?'Database permissions or schema error. Review the server log; no destructive statements were used.':$ex->getMessage();}
}
try{$state=mxStatus($pdo);}catch(Throwable $ex){$state=['base_missing'=>['Unable to inspect schema'],'base_incompatible'=>[],'stages'=>[]];}
$pageTitle='Database Upgrade Center';require __DIR__.'/../../includes/header.php';
?>
<link rel="stylesheet" href="<?=BASE_URL?>assets/css/operations.css">
<div class="medx-ops"><div class="ops-head"><div><h1>Database Upgrade Center</h1><p>Apply missing additive upgrades to the configured database. Existing patient and billing records are preserved.</p></div><a class="ops-btn secondary" href="<?=BASE_URL?>modules/settings/health.php">System health</a></div>
<?php if($error):?><div role="alert" class="ops-alert error"><?=e($error)?></div><?php endif;?>
<?php foreach($notice as $message):?><div class="ops-alert"><?=e($message)?></div><?php endforeach;?>
<?php if($state['base_missing']||$state['base_incompatible']):?><section class="ops-panel"><h2>Baseline needs attention</h2><p><?=e(implode(', ',array_merge($state['base_missing'],$state['base_incompatible'])))?></p><p>Import or restore a compatible existing MEDX database. This tool does not create a new blank medical database.</p></section><?php else:?>
<section class="ops-panel"><h2>Installed modules</h2><div class="ops-worklist">
<?php foreach($state['stages'] as $stage):?><article class="ops-workcard"><div class="ops-workcard-head"><h3><?=e($stage['label'])?></h3><strong><?= $stage['complete']?'Ready':'Upgrade required'?></strong></div><p><?=e($stage['complete']?'Required tables and permission definitions present.':implode(', ',array_merge($stage['missing'],$stage['incompatible'],$stage['missing_roles'],$stage['missing_permissions'],$stage['missing_grants'])))?></p></article><?php endforeach;?></div>
<?php if($local):?><form method="post"><input type="hidden" name="csrf_token" value="<?=e($_SESSION['csrf_token'])?>"><label style="display:block;margin:16px 0"><input type="checkbox" required name="confirm_backup" value="yes"> I backed up the database and approve the missing module's standard permission grants.</label><button class="ops-btn" type="submit">Apply missing upgrades</button></form><?php else:?><p>For hosting, apply missing upgrades from the server using the separate migration account (setup/migrate.php). Web schema changes are disabled outside localhost.</p><?php endif;?></section><?php endif;?></div>
<?php require __DIR__.'/../../includes/footer.php';?>
