<?php
declare(strict_types=1);
require_once __DIR__.'/../config/provider-account-auth.php';
function verify(bool $ok,string $name): void{if(!$ok){fwrite(STDERR,"FAIL: ".$name.PHP_EOL);exit(1);}echo "PASS: ".$name.PHP_EOL;}
verify(providerRouteAllowed('/medx-rcm/dashboards/provider.php','/medx-rcm/'),'provider dashboard');
verify(providerRouteAllowed('/medx-rcm/modules/advanced/chart.php','/medx-rcm/'),'assigned chart');
verify(providerRouteAllowed('/modules/portal/releases.php','/'),'root path support');
verify(!providerRouteAllowed('/medx-rcm/modules/patients/index.php','/medx-rcm/'),'practice-wide patient directory blocked');
verify(!providerRouteAllowed('/medx-rcm/modules/claims/view.php','/medx-rcm/'),'billing record route blocked');
verify(!providerRouteAllowed('/other/modules/advanced/chart.php','/medx-rcm/'),'wrong application base rejected');
verify(providerPermissionAllowed('clinical.manage')&&!providerPermissionAllowed('claims.view'),'provider role permissions limited');
$user=['organization_id'=>4,'provider_account'=>['organization_id'=>4,'practice_id'=>7,'provider_id'=>19]];
[$where,$args]=providerCareScope($user,['id'=>7]);
verify(count($args)===2&&$args===[19,19]&&str_contains($where,"ca.status NOT IN ('cancelled','no_show')")&&str_contains($where,"cv.status<>'cancelled'"),'care relationship scope binds correct provider and excludes cancellations');
$blocked=false;try{providerCareScope($user,['id'=>8]);}catch(DomainException $e){$blocked=true;}
verify($blocked,'wrong practice rejected');
verify(providerCareScope(['organization_id'=>4],['id'=>7])===['',[]],'other staff retain existing role scope');
