<?php
declare(strict_types=1);
require_once __DIR__.'/operations-functions.php';
require_once __DIR__.'/advanced-functions.php';
require_once __DIR__.'/../includes/navigation.php';

/** All work queue SQL below is application-owned; no request-supplied SQL fragments. */
function entScope(array $user,array $practice): array {
    return [(int)$user['organization_id'],(int)$practice['id']];
}
function entPractice(array $practices): ?array {
    if (!$practices) return null;
    if (!isset($_GET['practice_id'])) return $practices[0];
    $id=opsId($_GET['practice_id']);
    foreach($practices as $p) if((int)$p['id']===$id && canAccessPractice($id)) return $p;
    http_response_code(403);exit('Practice access denied.');
}
function entLink(string $route, array $query=[]): string {
    return BASE_URL.$route.($query?'?'.http_build_query($query):'');
}
function entCount(string $sql,array $args): ?int {
    try{return (int)opsQuery($sql,$args)->fetchColumn();}
    catch(Throwable $e){error_log('MEDX Enterprise count unavailable: '.get_class($e).' '.$e->getCode());return null;}
}
function entQueues(array $user,array $p,bool $v2,bool $v3,bool $withCounts=true): array {
    $args=entScope($user,$p);
    try{$today=opsToday($p);}catch(Throwable $e){$today=null;}
    $pid=(int)$p['id'];
    $items=[];
    $add=static function($permission,$title,$hint,$icon,$route,$query,$params,$extra=[])use(&$items,$pid,$withCounts){
        if(!hasPermission($permission))return;
        $items[]=['title'=>$title,'hint'=>$hint,'icon'=>$icon,'url'=>entLink($route,['practice_id'=>$pid]+$extra),
            'count'=>$withCounts?entCount($query,$params):null,'key'=>match($title){
                'Today’s appointments'=>'appointments','Encounters in progress'=>'encounters','Ready for billing'=>'billing','My open tasks'=>'tasks','SOAP drafts'=>'soap','Orders awaiting action'=>'orders','Patient requests'=>'requests','Queued integration tests'=>'integrations','Active patients'=>'patients','Charges needing action'=>'charges','Claims needing review'=>'claims','Open claim balances'=>'ar',default=>''}];
    };
    if($v2 && $today!==null){
        $add('appointments.view','Today’s appointments','Scheduled, confirmed or checked in','calendar-days',
            'modules/operations/schedule.php',"SELECT COUNT(*) FROM medx_appointments WHERE organization_id=? AND practice_id=? AND service_date=? AND status IN ('scheduled','confirmed','checked_in')",[...$args,$today],['day'=>$today]);
        $add('visits.view','Encounters in progress','Waiting or in consultation','clipboard-list',
            'modules/operations/visits.php',"SELECT COUNT(*) FROM medx_visits WHERE organization_id=? AND practice_id=? AND status IN ('waiting','in_progress')",$args);
    }
    if($v2){
        $add('visits.view','Ready for billing','Checked-out encounters awaiting charge link','clipboard-check',
            'modules/operations/visits.php',"SELECT COUNT(*) FROM medx_visits WHERE organization_id=? AND practice_id=? AND status='ready_for_billing'",$args,['status'=>'ready_for_billing']);
        $add('tasks.view','My open tasks','Assigned to you only','list-checks','modules/operations/tasks.php',
            "SELECT COUNT(*) FROM medx_tasks WHERE organization_id=? AND practice_id=? AND assigned_to=? AND status IN ('open','in_progress')",[...$args,(int)$user['id']],['mine'=>1]);
    }
    if($v3){
        $add('review.view','SOAP drafts','Unfinalized clinical documentation','notebook-pen','modules/advanced/review.php',
            "SELECT COUNT(*) FROM medx_chart_notes WHERE organization_id=? AND practice_id=? AND status='draft'",$args);
        $add('orders.view','Orders awaiting action','Local requests or entered results','flask-conical','modules/advanced/orders.php',
            "SELECT COUNT(*) FROM medx_clinical_orders WHERE organization_id=? AND practice_id=? AND status IN ('local_requested','result_recorded')",$args);
        $add('portal.requests','Patient requests','Open portal messages awaiting response','messages-square','modules/advanced/portal-requests.php',
            "SELECT COUNT(*) FROM medx_portal_requests WHERE organization_id=? AND practice_id=? AND status='open'",$args);
        $add('integrations.view','Queued integration tests','Local simulation only','network','modules/advanced/integrations.php',
            "SELECT COUNT(*) FROM medx_integration_jobs WHERE organization_id=? AND practice_id=? AND status='queued_test'",$args);
    }
    // Existing legacy lists may include all authorized practices. Labels describe selected-practice counts only.
    $add('patients.view','Active patients','Registered in this practice','users','modules/patients/index.php',
        "SELECT COUNT(*) FROM patients WHERE organization_id=? AND practice_id=? AND status='active'",$args);
    $add('charges.manage','Charges needing action','Draft or needs review','clipboard-plus','modules/charges/index.php',
        "SELECT COUNT(*) FROM charges WHERE organization_id=? AND practice_id=? AND status IN ('draft','needs_review')",$args);
    $add('claims.view','Claims needing review','Draft, needs review or rejected','files','modules/claims/index.php',
        "SELECT COUNT(*) FROM claims WHERE organization_id=? AND practice_id=? AND status IN ('draft','needs_review','rejected')",$args);
    $add('ar.manage','Open claim balances','Submitted, accepted, denied or partially paid with balance','wallet','modules/ar/index.php',
        "SELECT COUNT(*) FROM claims WHERE organization_id=? AND practice_id=? AND outstanding_balance>0 AND status IN ('submitted','accepted','denied','partially_paid')",$args);
    return $items;
}
/** Read-only care-to-billing overview. Patient already verified by paPatient; verify every scope again. */
function entPatientQueues(array $patient,bool $v2,bool $v3): array{
    $scope=[(int)$patient['organization_id'],(int)$patient['practice_id'],(int)$patient['id']];
    $pid=(int)$patient['practice_id'];$id=(int)$patient['id'];$items=[];
    $add=static function($permission,$title,$desc,$icon,$route,$query,$params,$extra=[])use(&$items,$pid,$id){
        if(!hasPermission($permission))return;
        $items[]=['title'=>$title,'hint'=>$desc,'icon'=>$icon,'url'=>entLink($route,['practice_id'=>$pid,'patient_id'=>$id]+$extra),'count'=>entCount($query,$params)];
    };
    if($v2){
        $add('appointments.view','Appointments','All recorded appointments','calendar-days','modules/operations/schedule.php',
            'SELECT COUNT(*) FROM medx_appointments WHERE organization_id=? AND practice_id=? AND patient_id=?',$scope);
        $add('visits.view','Encounters','All non-cancelled encounters','clipboard-list','modules/operations/visits.php',
            "SELECT COUNT(*) FROM medx_visits WHERE organization_id=? AND practice_id=? AND patient_id=? AND status<>'cancelled'",$scope);
    }
    if($v3){
        $add('clinical.view','Clinical chart','Draft and finalized notes','notebook-pen','modules/advanced/chart.php','SELECT COUNT(*) FROM medx_chart_notes WHERE organization_id=? AND practice_id=? AND patient_id=?',$scope);
        $add('orders.view','Diagnostic orders','Local orders and results','flask-conical','modules/advanced/orders.php','SELECT COUNT(*) FROM medx_clinical_orders WHERE organization_id=? AND practice_id=? AND patient_id=?',$scope);
        $add('medications.view','Medication records','History and local drafts','pill','modules/advanced/medications.php','SELECT COUNT(*) FROM medx_medication_records WHERE organization_id=? AND practice_id=? AND patient_id=?',$scope);
        $add('immunizations.view','Immunizations','Historical immunizations','syringe','modules/advanced/immunizations.php','SELECT COUNT(*) FROM medx_immunizations WHERE organization_id=? AND practice_id=? AND patient_id=?',$scope);
        $add('statements.view','Patient statements','Draft and released snapshots','receipt','modules/advanced/statements.php',"SELECT COUNT(*) FROM medx_statements WHERE organization_id=? AND practice_id=? AND patient_id=? AND status IN ('draft','released')",$scope);
    }
    $add('claims.view','Billing and claims','Non-void claims for this patient','files','modules/patients/view.php',"SELECT COUNT(*) FROM claims WHERE organization_id=? AND practice_id=? AND patient_id=? AND status<>'void'",$scope,['id'=>$id,'tab'=>'billing']);
    return $items;
}

/** Direct scoped queue records. These are fixed application metadata, not arbitrary identifiers. */
function entQueueRecords(string $key,array $user,array $practice,bool $v2,bool $v3): array{
    $pid=(int)$practice['id'];$args=entScope($user,$practice);
    // permission, table, status/date predicate, visible reference, date column, detail route, link mode
    $defs=[
        'appointments'=>['appointments.view','medx_appointments',"r.service_date=? AND r.status IN ('scheduled','confirmed','checked_in')",'r.appointment_number','r.service_date','modules/operations/schedule.php','appointment',2],
        'encounters'=>['visits.view','medx_visits',"r.status IN ('waiting','in_progress')",'r.encounter_number','r.service_date','modules/operations/visits.php','id',2],
        'billing'=>['visits.view','medx_visits',"r.status='ready_for_billing'",'r.encounter_number','r.service_date','modules/operations/visits.php','id',2],
        'tasks'=>['tasks.view','medx_tasks',"r.assigned_to=? AND r.status IN ('open','in_progress')",'r.title','r.due_date','modules/operations/tasks.php','mine',2],
        'soap'=>['review.view','medx_chart_notes',"r.status='draft'","CONCAT('SOAP #',r.id)",'r.created_at','modules/advanced/review.php','practice',3],
        'orders'=>['orders.view','medx_clinical_orders',"r.status IN ('local_requested','result_recorded')","CONCAT('Order #',r.id)",'r.created_at','modules/advanced/orders.php','patient',3],
        'requests'=>['portal.requests','medx_portal_requests',"r.status='open'","CONCAT('Request #',r.id)",'r.created_at','modules/advanced/portal-requests.php','patient',3],
        'integrations'=>['integrations.view','medx_integration_jobs',"r.status='queued_test'","CONCAT('Test #',r.id)",'r.created_at','modules/advanced/integrations.php','patient',3],
        'patients'=>['patients.view','patients',"r.status='active'",'r.patient_number','r.created_at','modules/patients/view.php','patient_id',1],
        'charges'=>['charges.manage','charges',"r.status IN ('draft','needs_review')",'r.charge_number','r.service_date','modules/charges/view.php','id',1],
        'claims'=>['claims.view','claims',"r.status IN ('draft','needs_review','rejected')",'r.claim_number','r.service_date','modules/claims/view.php','id',1],
        'ar'=>['ar.manage','claims',"r.outstanding_balance>0 AND r.status IN ('submitted','accepted','denied','partially_paid')",'r.claim_number','r.service_date','modules/ar/index.php','practice',1]
    ];
    if(!isset($defs[$key])){http_response_code(404);exit('Queue not found.');}
    [$permission,$table,$filter,$label,$date,$route,$mode,$version]=$defs[$key];
    requirePermission($permission);
    if(($version===2&&!$v2)||($version===3&&!$v3)){http_response_code(503);exit('Install the required database migration.');}
    if($key==='appointments')$args[]=opsToday($practice);
    if($key==='tasks')$args[]=(int)$user['id'];
    $patientExpr=$key==='patients'?'r.id':'r.patient_id';
    $canSeeName=hasPermission('patients.view');
    $join=$canSeeName?" LEFT JOIN patients p ON p.id=$patientExpr AND p.organization_id=r.organization_id AND p.practice_id=r.practice_id":"";
    $name=$canSeeName?"CONCAT(p.first_name,' ',p.last_name)":"NULL";
    $page=min(1000,max(1,opsId($_GET['page']??1)));$offset=($page-1)*50;
    $total=entCount("SELECT COUNT(*) FROM $table r WHERE r.organization_id=? AND r.practice_id=? AND $filter",$args);
    try{
        $rows=opsQuery("SELECT r.id,$patientExpr AS patient_id,$label AS reference,$date AS record_date,r.status,$name AS patient_name
           FROM $table r $join WHERE r.organization_id=? AND r.practice_id=? AND $filter ORDER BY $date DESC,r.id DESC LIMIT 50 OFFSET $offset",$args)->fetchAll();
    }catch(Throwable $e){error_log('MEDX Enterprise queue unavailable: '.get_class($e).' '.$e->getCode());return ['rows'=>[],'total'=>null,'page'=>$page,'error'=>true];}
    foreach($rows as &$row){
        $q=['practice_id'=>$pid];
        if($mode==='id'||$mode==='patient_id')$q['id']=(int)$row['id'];
        if($mode==='patient' || $mode==='appointment')$q['patient_id']=(int)$row['patient_id'];
        if($mode==='appointment')$q['day']=substr((string)$row['record_date'],0,10);
        if($mode==='mine')$q['mine']=1;
        $row['url']=entLink($route,$q);
    }
    unset($row);
    return ['rows'=>$rows,'total'=>$total,'page'=>$page,'error'=>false];
}
