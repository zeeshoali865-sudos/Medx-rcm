<?php
declare(strict_types=1);
require_once __DIR__.'/../config/enterprise-functions.php';
requirePermission('dashboard.view');
$entUser=requireLogin();
if(isset($entUser['provider_account'])){header('Location: '.BASE_URL.'dashboards/provider.php');exit;}
$entPr=opsPracticeList();
$entPractice=entPractice($entPr);
$entV2=opsInstalled();
$entV3=advInstalled();
$entQueues=$entPractice?entQueues($entUser,$entPractice,$entV2,$entV3):[];
$entGroups=medxVisibleNavigation();
$entRoles=implode(' / ',array_column(getUserRoles(),'role_name'));
$entDate='';$entZone='';
if($entPractice){try{$entZone=$entPractice['timezone'];$entDate=(new DateTimeImmutable('now',opsTimezone($entZone)))->format('l, F j, Y');}catch(Throwable $e){$entZone='Invalid practice timezone';}}
$entPid=(int)($entPractice['id']??0);
$entActions=[
 ['Patient register','users','modules/patients/index.php','patients.view'],
 ['Appointment schedule','calendar-days','modules/operations/schedule.php','appointments.view'],
 ['Find patient / claim','search','modules/workstation/index.php',['workstation.search','patients.view']],
 ['Create charge','clipboard-plus','modules/charges/create.php','charges.manage'],
 ['Claims register','files','modules/claims/index.php','claims.view'],
 ['My task board','list-checks','modules/operations/tasks.php','tasks.view'],
];
$pageTitle='Enterprise Workspace';
require __DIR__.'/../includes/header.php';
?>
<div class="ent-page">
    <section class="ent-intro">
        <div>
            <p class="ent-kicker">MEDX · ENTERPRISE</p>
            <h1>Welcome, <?=e(explode(' ',trim($entUser['full_name']))[0])?>.</h1>
            <p class="ent-subtitle"><?=e($entRoles?:'Staff')?> · <?=e($entUser['organization_name'])?></p>
            <div class="ent-intro-links">
                <a class="ent-primary" href="#ent-workqueues">View work queues <i data-lucide="arrow-down-right"></i></a>
                <a class="ent-secondary" href="#ent-directory">Explore modules <i data-lucide="arrow-right"></i></a>
            </div>
        </div>
        <div class="ent-context">
            <div class="ent-context-heading"><i data-lucide="building-2"></i><span>Current practice</span></div>
            <?php if($entPractice): ?>
                <form method="get" action="<?=e(BASE_URL)?>dashboards/index.php">
                    <label class="ent-sr" for="ent-practice">Select practice</label>
                    <select id="ent-practice" name="practice_id"><?php foreach($entPr as $p):?>
                        <option value="<?=(int)$p['id']?>" <?=(int)$p['id']===$entPid?'selected':''?>><?=e($p['practice_name'])?></option>
                    <?php endforeach;?></select>
                    <button class="ent-secondary" type="submit">Apply</button>
                </form>
                <small><?=e($entDate)?> · <?=e($entZone)?></small>
            <?php else: ?>
                <strong>No active practice assigned</strong>
                <small>Ask your administrator to assign a practice.</small>
            <?php endif;?>
            <span class="ent-test"><i data-lucide="flask-conical"></i> Test workspace · Synthetic data only</span>
        </div>
    </section>
    <?php if(!$entV2||!$entV3||!providerAccountsInstalled()): ?>
        <aside class="ent-warning" role="status"><i data-lucide="alert-triangle"></i><div><strong>Database upgrades required.</strong> <?php if(hasPermission('settings.manage')):?><a href="<?=BASE_URL?>modules/settings/upgrades.php">Open Database Upgrade Center</a>.<?php else:?>Contact your administrator.<?php endif;?> Unavailable workflows are omitted from the queue dashboard.</div></aside>
    <?php endif;?>
    <section class="ent-section">
        <div class="ent-section-head"><div><h2>Quick actions</h2><p>Open your permitted workflows directly.</p></div><a class="ent-inline-link" href="<?=e(entLink('modules/enterprise/catalog.php'))?>">All modules <i data-lucide="arrow-right"></i></a></div>
        <div class="ent-actions">
            <?php foreach($entActions as [$title,$icon,$route,$perm]):if(!is_file(dirname(__DIR__).'/'.$route)||!medxCanSeeNavigation($perm))continue;
                if(str_starts_with($route,'modules/operations/')&&(!$entV2||!$entPractice))continue;?>
                <a href="<?=e(entLink($route,$entPid?['practice_id'=>$entPid]:[]))?>" class="ent-action"><i data-lucide="<?=e($icon)?>"></i><span><?=e($title)?></span><i data-lucide="chevron-right"></i></a>
            <?php endforeach;?>
        </div>
    </section>
    <section class="ent-section" id="ent-workqueues">
        <div class="ent-section-head"><div><h2>Operational work queues</h2><p><?= $entPractice?'Live counts for '.e($entPractice['practice_name']).'.':'Select an assigned practice to view work queues.'?> Legacy registers may show all authorized practices.</p></div><a class="ent-inline-link" href="<?=e(entLink('dashboards/revenue.php'))?>">Revenue dashboard <i data-lucide="arrow-right"></i></a></div>
        <?php if(!$entQueues):?><div class="ent-empty">No accessible queue is available for this practice.</div><?php else:?>
        <div class="ent-queue-grid">
            <?php foreach($entQueues as $item):?><a class="ent-queue" href="<?=e(entLink('modules/enterprise/queue.php',['practice_id'=>$entPid,'queue'=>$item['key']]))?>">
                <div class="ent-queue-top"><span class="ent-icon"><i data-lucide="<?=e($item['icon'])?>"></i></span><i data-lucide="arrow-up-right"></i></div>
                <span class="ent-number"><?= $item['count']===null?'—':number_format($item['count']) ?></span>
                <strong><?=e($item['title'])?></strong><small><?=e($item['count']===null?'Count unavailable; open module to review.':$item['hint'])?></small>
            </a><?php endforeach;?>
        </div><?php endif;?>
    </section>
    <section class="ent-section" id="ent-directory">
        <div class="ent-section-head"><div><h2>Workspace modules</h2><p>Only modules permitted for your account are shown.</p></div></div>
        <div class="ent-module-grid">
        <?php foreach($entGroups as $group=>$items):?>
            <article class="ent-module-group"><h3><?=e(ucwords(strtolower($group)))?></h3>
            <?php foreach($items as $item):
              $q=$entPid&&(str_starts_with($item[2],'modules/operations/')||str_starts_with($item[2],'modules/advanced/'))?['practice_id'=>$entPid]:[];?>
                <a href="<?=e(entLink($item[2],$q))?>"><i data-lucide="<?=e($item[1])?>"></i><span><?=e($item[0])?></span><i data-lucide="chevron-right"></i></a>
            <?php endforeach;?></article>
        <?php endforeach;?>
        </div>
    </section>
</div>
<?php require __DIR__.'/../includes/footer.php';?>
