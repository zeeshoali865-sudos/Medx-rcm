<?php
declare(strict_types=1);
function opsStart(string $title,string $description,string $active,array $practice,array $practices,string $error=''): void {
    $pageTitle=$title;
    require __DIR__.'/header.php';
    $routes=[
        ['index.php','Operations','layout-dashboard',['appointments.view','visits.view','tasks.view','facilities.manage']],
        ['schedule.php','Schedule','calendar-days',['appointments.view']],
        ['visits.php','Encounters','clipboard-list',['visits.view']],
        ['intake.php','Intake','heart-pulse',['intake.view']],
        ['tasks.php','Task Board','list-checks',['tasks.view']],
        ['facilities.php','Locations','map-pin',['facilities.manage']]
    ];
    ?>
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/operations.css?v=2">
    <div class="medx-ops">
        <div class="ops-head">
            <div><h1><?= e($title) ?></h1><p><?= e($description) ?></p></div>
            <form method="get" class="ops-context">
                <label>Practice<select name="practice_id">
                    <?php foreach($practices as $item): ?>
                    <option value="<?= (int)$item['id'] ?>" <?= (int)$item['id']===(int)$practice['id']?'selected':'' ?>><?= e($item['practice_name']) ?></option>
                    <?php endforeach; ?>
                </select></label>
                <button class="ops-btn secondary">Switch</button>
            </form>
        </div>
        <?php if(!isset(currentUser()['provider_account'])):?><nav class="ops-shell-tabs" aria-label="Operations navigation">
        <?php foreach($routes as [$route,$label,$icon,$perms]):
            $visible=false; foreach($perms as $perm) if(hasPermission($perm)) {$visible=true;break;}
            if(!$visible) continue; ?>
            <a href="<?= e(opsUrl($route,(int)$practice['id'])) ?>" <?= $active===$route?'aria-current="page"':'' ?>><i data-lucide="<?= e($icon) ?>"></i><?= e($label) ?></a>
        <?php endforeach; ?>
        </nav><?php endif;?>
        <?php if($error): ?><div role="alert" class="ops-alert error"><?= e($error) ?></div><?php endif; ?>
        <?php if($notice=opsFlash()): ?><div role="status" class="ops-alert"><?= e($notice) ?></div><?php endif; ?>
    <?php
}
function opsEnd(): void { echo '</div>'; require __DIR__.'/footer.php'; }
function opsBadge(string $status): void { echo '<span class="ops-pill '.e($status).'">'.e(opsLabel($status)).'</span>'; }
function opsStat(string $label,int $number,string $detail='',bool $accent=false): void {
    echo '<article class="ops-stat'.($accent?' accent':'').'"><span>'.e($label).'</span><strong>'.number_format($number).'</strong>';
    if($detail) echo '<small>'.e($detail).'</small>';echo '</article>';
}
function opsEmpty(string $title,string $description,string $icon='clipboard-list'): void {
    echo '<div class="ops-empty"><i data-lucide="'.e($icon).'"></i><strong>'.e($title).'</strong><p>'.e($description).'</p></div>';
}
function opsActionForm(array $practice,string $action,string $idName,int $id,string $label,string $style='secondary'): void {?>
    <form method="post">
        <?php opsFormToken($practice); ?>
        <input type="hidden" name="action" value="<?= e($action) ?>">
        <input type="hidden" name="<?= e($idName) ?>" value="<?= $id ?>">
        <button class="ops-btn small <?= e($style) ?>"><?= e($label) ?></button>
    </form>
<?php }
