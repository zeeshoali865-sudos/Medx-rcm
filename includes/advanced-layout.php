<?php
declare(strict_types=1);
function advStart(string $tab,array $practice,array $practices,array $patients,int $patientId,string $error=''): void {
    $config=advTabs()[$tab];$pageTitle=$config[0];
    require __DIR__.'/header.php';
    ?>
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/operations.css?v=3">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/advanced.css?v=3">
    <div class="medx-ops medx-advanced">
      <div class="ops-head">
        <div><h1><?=e($pageTitle)?></h1><p><?= e([
          'chart'=>'Document visit history, SOAP notes, problems and reported allergies.',
          'orders'=>'Track local laboratory and imaging orders and manually recorded results.',
          'medications'=>'Maintain medication history and local prescription preparation records.',
          'immunizations'=>'Record documented or patient-reported vaccine history.',
          'telehealth'=>'Coordinate virtual appointment readiness and follow-up.',
          'statements'=>'Review and release dated patient-responsibility snapshots.',
          'portal-admin'=>'Issue or revoke patient-specific portal credentials.',
          'portal-requests'=>'Review patient appointment, billing and administrative requests.',
          'population'=>'Review practice-level operational gaps and outreach lists.',
          'review'=>'Identify incomplete documentation and outstanding work.',
          'integrations'=>'Stage and evaluate local test jobs without external transmission.'
        ][$tab]) ?></p></div>
        <form method="get" class="ops-context">
          <label>Practice<select name="practice_id"><?php foreach($practices as $p):?><option value="<?=(int)$p['id']?>" <?=(int)$p['id']===(int)$practice['id']?'selected':''?>><?=e($p['practice_name'])?></option><?php endforeach;?></select></label>
          <button class="ops-btn secondary">Switch practice</button>
        </form>
      </div>
      <?php if($error):?><div class="ops-alert error" role="alert"><?=e($error)?></div><?php endif;?>
      <?php if($notice=opsFlash()):?><div class="ops-alert" role="status"><?=e($notice)?></div><?php endif;?>
      <?php if(!in_array($tab,['population','review'],true)):?>
      <section class="ops-panel adv-patient-select">
        <form method="get" class="ops-toolbar"><input type="hidden" name="practice_id" value="<?=(int)$practice['id']?>">
          <label>Patient<select name="patient_id" required><option value="">Select active patient</option>
          <?php foreach($patients as $p):?><option value="<?=(int)$p['id']?>" <?=(int)$p['id']===$patientId?'selected':''?>><?=e($p['last_name'].', '.$p['first_name'].' · '.$p['patient_number'])?></option><?php endforeach;?>
          </select></label><button class="ops-btn"><i data-lucide="user-search"></i> Open patient</button>
          <?php if($patientId && hasPermission('patients.view')&&!isset(currentUser()['provider_account'])):?><a class="ops-btn secondary" href="<?=BASE_URL?>modules/patients/view.php?id=<?=$patientId?>">Patient profile</a><?php endif;?>
        </form>
        <?php if($patientId):?><nav class="adv-shortcuts" aria-label="Patient workspaces"><?php foreach(advTabs() as $key=>$item):if(in_array($key,['population','review'],true)||!hasPermission($item[2]))continue;?><a href="<?=e(advUrl($key,(int)$practice['id'],['patient_id'=>$patientId]))?>" <?= $key===$tab?'aria-current="page"':'' ?>><?=e($item[0])?></a><?php endforeach;?></nav><?php endif;?>
      </section>
      <?php endif;?>
    <?php
}
function advEnd(): void { opsEnd(); }
function advForm(array $practice,int $patientId,string $action,int $id=0): void {
    echo '<form method="post">';opsFormToken($practice);
    echo '<input type="hidden" name="patient_id" value="'.$patientId.'"><input type="hidden" name="action" value="'.e($action).'">';
    if($id)echo '<input type="hidden" name="record_id" value="'.$id.'">';
}
function advInput(string $name,string $label,string $type='text',$value='',int $max=200,bool $required=false): void {
    echo '<label>'.e($label).'<input name="'.e($name).'" type="'.e($type).'" value="'.e($value).'" maxlength="'.$max.'"'.($required?' required':'').'></label>';
}
function advSelect(string $name,string $label,array $items,$selected='',bool $required=true,string $placeholder='Select'): void {
    echo '<label>'.e($label).'<select name="'.e($name).'"'.($required?' required':'').'><option value="">'.e($placeholder).'</option>';
    foreach($items as $key=>$nameText)echo '<option value="'.e($key).'"'.((string)$key===(string)$selected?' selected':'').'>'.e($nameText).'</option>';
    echo '</select></label>';
}
function advTextArea(string $name,string $label,string $value='',int $max=1000,bool $required=false): void {
    echo '<label class="ops-wide">'.e($label).'<textarea name="'.e($name).'" maxlength="'.$max.'"'.($required?' required':'').'>'.e($value).'</textarea></label>';
}
function advButton(string $label,string $style=''): void {echo '<button class="ops-btn '.e($style).'">'.e($label).'</button>';}
function advAction(array $practice,int $patientId,int $id,string $action,string $label,string $style='secondary'): void {
    advForm($practice,$patientId,$action,$id);advButton($label,'small '.$style);echo '</form>';
}
function advCardStart(string $title,string $status,string $subtitle=''): void {
    echo '<article class="ops-workcard"><div class="ops-workcard-head"><div><h3>'.e($title).'</h3>';
    if($subtitle!=='')echo '<div class="ops-meta">'.e($subtitle).'</div>';echo '</div>';opsBadge($status);echo '</div>';
}
function advDetail(string $label,$value): void {
    if($value!==null&&$value!=='')echo '<div class="adv-detail"><strong>'.e($label).'</strong><p>'.nl2br(e($value)).'</p></div>';
}
function advVisitOptions(array $user,array $practice,int $patientId): array {
    $items=[];foreach(advVisits($user,$practice,$patientId) as $v)$items[$v['id']]=$v['encounter_number'].' · '.$v['service_date'].' · '.opsLabel($v['status']);return $items;
}
