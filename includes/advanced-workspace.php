<?php
declare(strict_types=1);
require_once __DIR__.'/../config/advanced-functions.php';
require_once __DIR__.'/../includes/operations-layout.php';
require_once __DIR__.'/../includes/advanced-layout.php';
if(!isset($advTab)||!array_key_exists($advTab,advTabs())){http_response_code(404);exit('Module not found.');}
$tab=$advTab;$cfg=advTabs()[$tab];requirePermission($cfg[2]);
[$user,$practices,$practice]=opsContext();advNeedInstall();$pid=(int)$practice['id'];$scope=opsParams($user,$practice);
$canManage=$cfg[3]!==null&&hasPermission($cfg[3]);$patientId=opsId($_POST['patient_id']??$_GET['patient_id']??0);
$patient=null;$error='';$patients=[];$credential=null;
if(!in_array($tab,['population','review'],true)){
    $patients=opsPatients($user,$practice);
    if($patientId){try{$patient=opsPatient($user,$practice,$patientId,false);}catch(DomainException $ex){http_response_code(404);exit('Patient not found.');}}
}
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!$canManage){http_response_code(403);exit('Access denied.');}
    opsRequireCsrf();
    if(!$patient){http_response_code(400);exit('Select a patient.');}
    if($patient['status']!=='active' && !in_array($tab,['statements','portal-admin','portal-requests'],true)){http_response_code(409);exit('Patient is inactive.');}
    if($patient['status']!=='active' && $tab==='portal-admin' && ($_POST['action']??'')==='issue'){http_response_code(409);exit('Cannot issue credentials to an inactive patient.');}
    $error=opsTransaction(function()use($tab,$user,$practice,$patientId){
        // Serialize with appointment changes and recheck the care relationship before any provider write.
        if(isset($user['provider_account'])){
            if(!opsQuery("SELECT id FROM practices WHERE organization_id=? AND id=? AND status='active' FOR UPDATE",opsParams($user,$practice))->fetchColumn())throw new DomainException('Practice unavailable.');
            opsPatient($user,$practice,$patientId);
        }
        $action=advRequired('action',40);
        switch($tab){
            case 'chart':advChartSave($user,$practice,$patientId,$action);break;
            case 'orders':advOrderSave($user,$practice,$patientId,$action);break;
            case 'medications':advMedicationSave($user,$practice,$patientId,$action);break;
            case 'immunizations':advImmunizationSave($user,$practice,$patientId,$action);break;
            case 'telehealth':advTelehealthSave($user,$practice,$patientId,$action);break;
            case 'statements':advStatementSave($user,$practice,$patientId,$action);break;
            case 'portal-admin':advPortalAccountSave($user,$practice,$patientId,$action);break;
            case 'portal-requests':advPortalRequestSave($user,$practice,$patientId,$action);break;
            case 'integrations':advIntegrationSave($user,$practice,$patientId,$action);break;
            default:throw new DomainException('Unsupported action.');
        }
    });
    if(!$error){
        // Render issued credential directly, avoiding a plaintext session flash.
        // Refresh/resubmission may reset the credential; warn the administrator.
        if($tab==='portal-admin' && isset($GLOBALS['advOneTimeCredential'])){$credential=$GLOBALS['advOneTimeCredential'];unset($GLOBALS['advOneTimeCredential']);}
        else advRedirect($tab,$pid,$patientId);
    }else unset($GLOBALS['advOneTimeCredential']);
}
advStart($tab,$practice,$practices,$patients,$patientId,$error);
if(in_array($tab,['population','review'],true)){
    require __DIR__.'/advanced-review.php';advEnd();return;
}
if(!$patient){
    if($tab==='portal-requests'){
        $inbox=opsQuery("SELECT r.id,r.patient_id,r.category,r.status,r.created_at,p.patient_number,CONCAT(p.first_name,' ',p.last_name) AS patient_name
            FROM medx_portal_requests r JOIN patients p ON p.id=r.patient_id AND p.organization_id=r.organization_id AND p.practice_id=r.practice_id
            WHERE r.organization_id=? AND r.practice_id=? AND r.status<>'closed' ORDER BY r.created_at DESC LIMIT 200",$scope)->fetchAll();
        echo '<section class="ops-panel"><h2>Open requests</h2><div class="ops-worklist">';
        foreach($inbox as $r){advCardStart($r['patient_name'], $r['status'],$r['patient_number'].' · '.opsLabel($r['category']));echo '<a class="ops-btn small secondary" href="'.e(advUrl($tab,$pid,['patient_id'=>(int)$r['patient_id']])).'">Open requests</a></article>';}
        if(!$inbox)opsEmpty('No open requests','New portal requests appear here.');echo '</div></section>';
    }else opsEmpty('Select a patient','Choose a patient in the selected practice to open this workspace.','user-search');
    advEnd();return;
}
$args=[...$scope,$patientId];$visits=advVisitOptions($user,$practice,$patientId);
if($tab==='chart')require __DIR__.'/advanced-chart.php';
elseif($tab==='orders')require __DIR__.'/advanced-orders.php';
elseif($tab==='medications')require __DIR__.'/advanced-medications.php';
elseif($tab==='immunizations')require __DIR__.'/advanced-immunizations.php';
elseif($tab==='telehealth')require __DIR__.'/advanced-telehealth.php';
elseif($tab==='statements')require __DIR__.'/advanced-statements.php';
elseif($tab==='portal-admin'||$tab==='portal-requests')require __DIR__.'/advanced-portal.php';
elseif($tab==='integrations')require __DIR__.'/advanced-integrations.php';
advEnd();
