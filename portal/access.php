<?php
declare(strict_types=1);
require_once __DIR__.'/../config/portal-onboarding-public.php';
p3Ready();
if(portalAccount()){header('Location: '.BASE_URL.'portal/index.php');exit;}
$mode=is_string($_GET['mode']??null)&&in_array($_GET['mode'],['registration','recovery','status'],true)?$_GET['mode']:'registration';
$error='';$receipt=null;$status=null;$checked=false;
if($_SERVER['REQUEST_METHOD']==='POST'){
    try{
        if($mode==='status'){$status=p3Status();$checked=true;}
        else $receipt=p3Submit($mode);
    }catch(DomainException $e){$error=$e->getMessage();}
    catch(Throwable $e){error_log('MEDX access request failed: '.get_class($e).' '.$e->getCode());$error='Unable to complete the request. Try again or contact your practice.';}
}
$practices=$mode==='status'?[]:p3PracticePublic();$nonce=p3Nonce($mode);
function p3e($v):string{return portalE($v);}
function p3Value(string $key):string{return is_string($_POST[$key]??null)?p3e($_POST[$key]):'';}
$title=['registration'=>'Create a patient account','recovery'=>'Request password recovery','status'=>'Check request status'][$mode];
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?=p3e($title)?> | MEDX Patient Portal</title><link rel="stylesheet" href="<?=BASE_URL?>assets/css/patient-portal.css?v=43"></head><body class="p4-auth">
<header class="p2-header"><a href="<?=BASE_URL?>portal/index.php" class="p2-brand"><span class="p2-logo">+</span><span><strong>MEDX <b>SOFT</b></strong><small>Patient portal</small></span></a><a class="p2-ghost" href="<?=BASE_URL?>portal/index.php">Back to sign in</a></header>
<main class="p2-main p3-access">
<div class="p2-notice">Local training environment · Use synthetic data · Practice verification required.</div>
<nav class="p2-tabs" aria-label="Account access">
 <?php foreach(['registration'=>'Create account','recovery'=>'Forgot password','status'=>'Check request status'] as $key=>$label):?><a href="<?=BASE_URL?>portal/access.php?mode=<?=$key?>" <?=$mode===$key?'aria-current="page"':''?>><?=p3e($label)?></a><?php endforeach;?>
</nav>
<?php if($error):?><div class="p2-warning" role="alert"><?=p3e($error)?></div><?php endif;?>
<?php if($receipt):?>
<section class="p2-card"><div class="p2-success">Request submitted to the practice.</div><h1>Save your request code</h1><p>Your request is pending identity verification. This code checks request status only; it is not a login credential.</p><div class="p3-receipt"><code><?=p3e($receipt)?></code></div><p>Copy this code now. No password, OTP or email has been sent. The practice will contact you through a verified channel if appropriate.</p><div class="p2-actions"><a class="p2-primary" href="<?=BASE_URL?>portal/access.php?mode=status">Check request status</a><a class="p2-ghost" href="<?=BASE_URL?>portal/index.php">Return to sign in</a></div></section>
<?php else:?>
<section class="p2-card"><h1><?=p3e($title)?></h1>
<?php if($mode==='registration'):?><p>Request a portal account in three steps: submit your details, verify your identity with the practice, then receive temporary credentials and set your own password. Existing patients are never automatically linked by name or date of birth.</p>
<?php elseif($mode==='recovery'):?><p>Send a recovery request to your practice. For privacy, we will not confirm whether a username exists. Staff must verify your identity before issuing a temporary password; no email reset link is sent.</p>
<?php else:?><p>Enter the request code displayed after registration or recovery. This view does not display patient details or credentials.</p><?php endif;?>
<?php if($checked):?><div class="p2-highlight" role="status"><?=p3e($status??'Request not found. Check the code or contact your practice.')?></div><?php endif;?>
<form method="post" action="<?=BASE_URL?>portal/access.php?mode=<?=$mode?>"><?php portalToken();?><input type="hidden" name="form_nonce" value="<?=p3e($nonce)?>">
<?php if($mode==='status'):?><label>Request code<input name="receipt" required maxlength="50" placeholder="MEDX-..." autocomplete="off"></label><button class="p2-primary">Check status</button>
<?php else:?>
<label>Practice / clinic<select name="practice_id" required><option value="">Choose your practice</option><?php foreach($practices as $p):?><option value="<?=(int)$p['id']?>" <?=p2Id($_POST['practice_id']??0)===(int)$p['id']?'selected':''?>><?=p3e($p['practice_name'])?></option><?php endforeach;?></select></label>
<?php if($mode==='registration'):?>
<label>Patient type<select name="patient_kind"><option value="new_patient">I am a new patient</option><option value="existing_patient" <?=($_POST['patient_kind']??'')==='existing_patient'?'selected':''?>>I already visit this practice</option></select></label>
<label>Existing patient number (if known)<input name="patient_number" maxlength="40" value="<?=p3Value('patient_number')?>" autocomplete="off"></label>
<div class="p3-fields"><label>First name<input name="first_name" required maxlength="100" value="<?=p3Value('first_name')?>" autocomplete="given-name"></label><label>Last name<input name="last_name" required maxlength="100" value="<?=p3Value('last_name')?>" autocomplete="family-name"></label><label>Date of birth<input type="date" name="date_of_birth" required value="<?=p3Value('date_of_birth')?>" max="<?=gmdate('Y-m-d')?>" autocomplete="bday"></label><label>Gender<select name="gender"><?php foreach(['unknown'=>'Prefer not to say / unknown','female'=>'Female','male'=>'Male','other'=>'Other'] as $key=>$label):?><option value="<?=$key?>" <?=($_POST['gender']??'')===$key?'selected':''?>><?=p3e($label)?></option><?php endforeach;?></select></label></div>
<?php endif;?>
<div class="p3-fields"><label>Phone<input name="phone" type="tel" maxlength="30" value="<?=p3Value('phone')?>" autocomplete="tel"></label><label>Email<input name="email" type="email" maxlength="191" value="<?=p3Value('email')?>" autocomplete="email"></label></div><p class="p2-muted">Provide at least one contact method. Submitted contact details alone do not prove identity.</p>
<?php if($mode==='registration'):?><div class="p3-fields"><label class="p3-full">Address<input name="address" maxlength="255" value="<?=p3Value('address')?>" autocomplete="street-address"></label><label>City<input name="city" maxlength="100" value="<?=p3Value('city')?>" autocomplete="address-level2"></label><label>State (two letters)<input name="state" maxlength="2" value="<?=p3Value('state')?>" autocomplete="address-level1"></label><label>ZIP code<input name="zip_code" maxlength="10" value="<?=p3Value('zip_code')?>" autocomplete="postal-code"></label></div><?php endif;?>
<label><?=$mode==='registration'?'Choose a username':'Account username'?><input name="requested_login" required minlength="4" maxlength="48" value="<?=p3Value('requested_login')?>" autocomplete="username" pattern="[A-Za-z0-9][A-Za-z0-9._\-]{3,47}"></label>
<?php if($mode==='registration'):?><label class="p3-check"><input type="checkbox" name="consent" value="1" required> I am requesting an account for myself. I understand the practice must verify my identity before activation. I will set my own password after receiving temporary credentials.</label><?php endif;?>
<button class="p2-primary"><?=$mode==='registration'?'Submit registration request':'Submit recovery request'?></button>
<?php endif;?>
</form></section>
<?php endif;?>
</main><footer>MEDX Patient Portal · Local training</footer></body></html>
