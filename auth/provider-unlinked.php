<?php
declare(strict_types=1);
require_once __DIR__.'/../config/auth.php';
$user=requireLogin();
if(isset($user['provider_account'])||!providerRequiresLink((int)$user['id'],(int)$user['organization_id'])){header('Location: '.BASE_URL.'dashboards/');exit;}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Provider account setup | MEDX SOFT</title><link rel="stylesheet" href="<?=BASE_URL?>assets/css/provider-access.css?v=1"></head><body><main class="provider-access"><div class="pa-brand"><span>+</span> MEDX SOFT</div><h1>Provider account setup</h1><p>Your clinical login is not linked to a provider record. Ask the practice administrator to link your existing account in Providers. Your clinical workspace will be available after verified linking and signing in again.</p><form method="post" action="<?=BASE_URL?>auth/logout.php"><input type="hidden" name="csrf_token" value="<?=e($_SESSION['csrf_token'])?>"><button>Sign out</button></form></main></body></html>
