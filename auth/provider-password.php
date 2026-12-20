<?php
declare(strict_types=1);
require_once __DIR__.'/../config/security-functions.php';
$user=requireLogin();
if(empty($user['provider_account']['must_change'])){header('Location: '.BASE_URL.'dashboards/');exit;}
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    securityVerifyPost();
    if(time()-(int)($_SESSION['password_last_attempt']??0)<3)$error='Please wait before trying again.';
    else{
        $_SESSION['password_last_attempt']=time();
        try{securityChangePassword($_POST);header('Location: '.BASE_URL.'dashboards/');exit;}
        catch(Throwable $ex){$error=securityError($ex);}
    }
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Provider password | MEDX SOFT</title><link rel="stylesheet" href="<?=BASE_URL?>assets/css/provider-access.css?v=1"></head><body><main class="provider-access"><div class="pa-brand"><span>+</span> MEDX SOFT</div><h1>Create your personal password</h1><p>Hi <?=e($user['full_name'])?>. Change your administrator-issued temporary password before accessing your clinical workspace.</p><?php if($error):?><div class="pa-error" role="alert"><?=e($error)?></div><?php endif;?><form method="post"><input type="hidden" name="csrf_token" value="<?=e($_SESSION['csrf_token'])?>"><label>Temporary password<input type="password" name="current_password" maxlength="72" autocomplete="current-password" required></label><label>New password (12–72 bytes)<input type="password" name="new_password" minlength="12" maxlength="72" autocomplete="new-password" required></label><label>Confirm new password<input type="password" name="confirm_password" minlength="12" maxlength="72" autocomplete="new-password" required></label><button>Save password and continue</button></form><form method="post" action="<?=BASE_URL?>auth/logout.php"><input type="hidden" name="csrf_token" value="<?=e($_SESSION['csrf_token'])?>"><button class="pa-secondary">Sign out</button></form></main></body></html>
