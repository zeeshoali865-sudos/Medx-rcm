<?php
declare(strict_types=1);
require_once __DIR__.'/operations-functions.php';

function advTabs(): array {
    return [
        'chart'=>['Clinical Chart','notebook-pen','clinical.view','clinical.manage'],
        'orders'=>['Laboratory & Imaging','flask-conical','orders.view','orders.manage'],
        'medications'=>['Medications & eRx Drafts','pill','medications.view','medications.manage'],
        'immunizations'=>['Immunization Registry','syringe','immunizations.view','immunizations.manage'],
        'telehealth'=>['Telehealth Coordination','video','telehealth.view','telehealth.manage'],
        'statements'=>['Patient Statements','receipt','statements.view','statements.manage'],
        'portal-admin'=>['Patient Portal Administration','user-check','portal.accounts','portal.accounts'],
        'portal-requests'=>['Patient Portal Requests','messages-square','portal.requests','portal.requests'],
        'population'=>['Population Health Worklist','users','population.view',null],
        'review'=>['Documentation & Safety Review','clipboard-check','review.view',null],
        'integrations'=>['Integration Test Center','network','integrations.view','integrations.manage']
    ];
}
function advInstalled(): bool {
    return (int)opsQuery("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN
    ('medx_chart_notes','medx_chart_items','medx_clinical_orders','medx_medication_records','medx_immunizations',
    'medx_telehealth_sessions','medx_statements','medx_portal_accounts','medx_portal_requests','medx_portal_login_limits','medx_integration_jobs')")->fetchColumn()===11;
}
function advNeedInstall(): void {
    if (!advInstalled()) {http_response_code(503);if(hasPermission('settings.manage')){header('Location: '.BASE_URL.'modules/settings/upgrades.php');exit;}exit('Clinical workspace setup is incomplete. Contact your administrator.');}
}
function advUrl(string $tab,int $practiceId,array $extra=[]): string {
    if(!isset(advTabs()[$tab]))throw new LogicException('Unknown module.');
    return BASE_URL.'modules/advanced/'.$tab.'.php?'.http_build_query(['practice_id'=>$practiceId]+$extra);
}
function advRedirect(string $tab,int $practiceId,int $patientId=0): void {
    $_SESSION['ops_success']='Record saved.';
    header('Location: '.advUrl($tab,$practiceId,$patientId?['patient_id'=>$patientId]:[]));exit;
}
function advRequired(string $key,int $max): string {
    $s=opsText($_POST[$key]??'',$max);
    if($s==='')throw new DomainException('Complete the required fields.');
    return $s;
}
function advChoice(string $key,array $choices): string {
    $s=opsText($_POST[$key]??'',40);
    if(!in_array($s,$choices,true))throw new DomainException('Invalid selection.');
    return $s;
}
function advOptional(string $key,int $max): ?string {return opsText($_POST[$key]??'',$max)?:null;}
function advRecord(string $table,array $user,array $practice,int $patientId,int $id,bool $lock=false): array {
    // All call sites use fixed table names; no request-supplied identifiers.
    $tables=['medx_chart_notes','medx_chart_items','medx_clinical_orders','medx_medication_records','medx_immunizations','medx_telehealth_sessions','medx_statements','medx_portal_accounts','medx_portal_requests','medx_integration_jobs'];
    if(!in_array($table,$tables,true))throw new LogicException('Invalid table.');
    $row=opsQuery("SELECT * FROM ".$table." WHERE organization_id=? AND practice_id=? AND patient_id=? AND id=?".($lock?' FOR UPDATE':''),
        [...opsParams($user,$practice),$patientId,$id])->fetch();
    if(!$row)throw new DomainException('Record not found in this patient and practice.');
    return $row;
}
function advVisit(array $user,array $practice,int $patientId,int $id,bool $lock=false): array {
    $v=opsVisit($user,$practice,$id,$lock);
    if((int)$v['patient_id']!==$patientId || $v['status']==='cancelled')throw new DomainException('Select an encounter for this patient.');
    return $v;
}
function advVisits(array $user,array $practice,int $patientId): array {
    $args=[...opsParams($user,$practice),$patientId];$filter='';
    if(isset($user['provider_account'])){$filter=' AND provider_id=?';$args[]=(int)$user['provider_account']['provider_id'];}
    return opsQuery("SELECT id,encounter_number,service_date,status FROM medx_visits WHERE organization_id=? AND practice_id=? AND patient_id=? AND status<>'cancelled'".$filter." ORDER BY service_date DESC,id DESC LIMIT 100",$args)->fetchAll();
}
function advAudit(array $user,array $practice,int $patientId,string $action,string $module,int $id): void {
    // Audit metadata only; clinical text is never written into generic activity logs.
    opsAudit($user,$action,$module,$id,$patientId,(int)$practice['id']);
}
function advChartSave(array $user,array $practice,int $patientId,string $action): void {
    requirePermission('clinical.manage'); global $pdo;
    if($action==='item_create'){
        $type=advChoice('item_type',['problem','allergy']);$name=advRequired('item_name',200);$details=advOptional('details',1000);
        opsQuery("INSERT INTO medx_chart_items(organization_id,practice_id,patient_id,item_type,item_name,details,created_by) VALUES(?,?,?,?,?,?,?)",
            [...opsParams($user,$practice),$patientId,$type,$name,$details,$user['id']]);
        advAudit($user,$practice,$patientId,'chart_item_recorded','clinical',(int)$pdo->lastInsertId());return;
    }
    if($action==='item_status'){
        $id=opsId($_POST['record_id']??0);$row=advRecord('medx_chart_items',$user,$practice,$patientId,$id,true);
        $status=advChoice('status',['active','inactive','entered_in_error']);
        if($row['status']==='entered_in_error')throw new DomainException('An entered-in-error record is locked.');
        opsQuery("UPDATE medx_chart_items SET status=?,updated_by=? WHERE id=? AND organization_id=?",[$status,$user['id'],$id,$user['organization_id']]);
        advAudit($user,$practice,$patientId,'chart_item_status','clinical',$id);return;
    }
    if(!in_array($action,['save_note','finalize_note'],true))throw new DomainException('Unknown chart action.');
    $visitId=opsId($_POST['visit_id']??0);advVisit($user,$practice,$patientId,$visitId,true);
    $old=opsQuery("SELECT id,status,row_version,author_id FROM medx_chart_notes WHERE visit_id=? AND organization_id=? AND practice_id=? AND patient_id=? FOR UPDATE",[$visitId,...opsParams($user,$practice),$patientId])->fetch();
    if(isset($user['provider_account'])&&$old&&(int)$old['author_id']!==(int)$user['id'])throw new DomainException('Only the author can edit this draft SOAP note.');
    if($old && $old['status']==='finalized')throw new DomainException('Finalized notes are locked. A clinical amendment workflow is not implemented.');
    $expected=opsId($_POST['expected_version']??0);
    if(($old && (int)$old['row_version']!==$expected)||(!$old&&$expected))throw new DomainException('This note changed. Reload the encounter before saving.');
    $parts=[];foreach(['subjective','objective','assessment','plan'] as $key)$parts[]=opsText($_POST[$key]??'',8000);
    if($action==='finalize_note' && in_array('',$parts,true))throw new DomainException('Complete all SOAP sections or explicitly record unavailable information before finalizing.');
    $status=$action==='finalize_note'?'finalized':'draft';
    $finalizer=$status==='finalized'?$user['id']:null;$finalAt=$status==='finalized'?opsNow():null;
    if($old){
        $id=(int)$old['id'];
        opsQuery("UPDATE medx_chart_notes SET subjective=?,objective=?,assessment=?,plan=?,status=?,row_version=row_version+1,updated_by=?,finalized_by=?,finalized_at=? WHERE id=? AND organization_id=?",
            [...$parts,$status,$user['id'],$finalizer,$finalAt,$id,$user['organization_id']]);
    }else{
        opsQuery("INSERT INTO medx_chart_notes(organization_id,practice_id,patient_id,visit_id,subjective,objective,assessment,plan,status,author_id,finalized_by,finalized_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)",
            [...opsParams($user,$practice),$patientId,$visitId,...$parts,$status,$user['id'],$finalizer,$finalAt]);$id=(int)$pdo->lastInsertId();
    }
    advAudit($user,$practice,$patientId,'soap_'.$status,'clinical',$id);
}
function advOrderSave(array $user,array $practice,int $patientId,string $action): void {
    requirePermission('orders.manage');global $pdo;
    if($action==='create'){
        $visitId=opsId($_POST['visit_id']??0);if($visitId)advVisit($user,$practice,$patientId,$visitId);
        $type=advChoice('order_type',['laboratory','imaging']);
        opsQuery("INSERT INTO medx_clinical_orders(organization_id,practice_id,patient_id,visit_id,order_number,order_type,order_name,reason,created_by) VALUES(?,?,?,?,?,?,?,?,?)",
            [...opsParams($user,$practice),$patientId,$visitId?:null,opsNumber('ORD'),$type,advRequired('order_name',200),advOptional('reason',1000),$user['id']]);
        advAudit($user,$practice,$patientId,'order_draft_created','orders',(int)$pdo->lastInsertId());return;
    }
    $id=opsId($_POST['record_id']??0);$r=advRecord('medx_clinical_orders',$user,$practice,$patientId,$id,true);
    if($action==='edit_draft'){
        if(isset($user['provider_account'])&&(int)$r['created_by']!==(int)$user['id'])throw new DomainException('Only the author can edit this draft.');
        if($r['status']!=='draft')throw new DomainException('Only draft orders can be edited.');
        opsQuery("UPDATE medx_clinical_orders SET order_type=?,order_name=?,reason=?,updated_by=? WHERE id=? AND organization_id=?",
            [advChoice('order_type',['laboratory','imaging']),advRequired('order_name',200),advOptional('reason',1000),$user['id'],$id,$user['organization_id']]);
        advAudit($user,$practice,$patientId,'order_draft_updated','orders',$id);return;
    }
    $allowed=['draft'=>['local_requested','cancelled'],'local_requested'=>['result_recorded','cancelled'],'result_recorded'=>['reviewed']];
    if(!in_array($action,$allowed[$r['status']]??[],true))throw new DomainException('Invalid order status transition.');
    $result=$r['result_text'];$date=$r['result_date'];
    if($action==='result_recorded'){
        $result=advRequired('result_text',8000);$date=opsDate($_POST['result_date']??'');
        if($date>opsToday($practice))throw new DomainException('Result date cannot be in the future.');
    }
    // Reviewing a result is separately restricted to clinical staff.
    if($action==='reviewed')requirePermission('clinical.manage');
    opsQuery("UPDATE medx_clinical_orders SET status=?,result_text=?,result_date=?,updated_by=? WHERE id=? AND organization_id=?",
        [$action,$result,$date,$user['id'],$id,$user['organization_id']]);
    advAudit($user,$practice,$patientId,'order_'.$action,'orders',$id);
}
function advMedicationSave(array $user,array $practice,int $patientId,string $action): void {
    requirePermission('medications.manage');global $pdo;
    if($action==='create'){
        $type=advChoice('record_type',['history','prescription_draft']);
        $visitId=opsId($_POST['visit_id']??0);if($visitId)advVisit($user,$practice,$patientId,$visitId);
        opsQuery("INSERT INTO medx_medication_records(organization_id,practice_id,patient_id,visit_id,medication_name,record_type,strength,directions,quantity_text,pharmacy_text,status,created_by)
            VALUES(?,?,?,?,?,?,?,?,?,?,?,?)",
            [...opsParams($user,$practice),$patientId,$visitId?:null,advRequired('medication_name',200),$type,advOptional('strength',100),advOptional('directions',1000),advOptional('quantity_text',100),advOptional('pharmacy_text',200),$type==='history'?'recorded':'draft',$user['id']]);
        advAudit($user,$practice,$patientId,'medication_record_created','medications',(int)$pdo->lastInsertId());return;
    }
    $id=opsId($_POST['record_id']??0);$r=advRecord('medx_medication_records',$user,$practice,$patientId,$id,true);
    if($action==='edit_draft'){
        if(isset($user['provider_account'])&&(int)$r['created_by']!==(int)$user['id'])throw new DomainException('Only the author can edit this draft.');
        if($r['status']!=='draft'||$r['record_type']!=='prescription_draft')throw new DomainException('Only medication drafts can be edited.');
        opsQuery("UPDATE medx_medication_records SET medication_name=?,strength=?,directions=?,quantity_text=?,pharmacy_text=?,updated_by=? WHERE id=? AND organization_id=?",
            [advRequired('medication_name',200),advOptional('strength',100),advOptional('directions',1000),advOptional('quantity_text',100),advOptional('pharmacy_text',200),$user['id'],$id,$user['organization_id']]);
        advAudit($user,$practice,$patientId,'medication_draft_updated','medications',$id);return;
    }
    $allowed=['recorded'=>['inactive'],'draft'=>['reviewed_draft','cancelled'],'reviewed_draft'=>['cancelled']];
    if(!in_array($action,$allowed[$r['status']]??[],true))throw new DomainException('Invalid medication record transition.');
    opsQuery("UPDATE medx_medication_records SET status=?,updated_by=? WHERE id=? AND organization_id=?",[$action,$user['id'],$id,$user['organization_id']]);
    advAudit($user,$practice,$patientId,'medication_'.$action,'medications',$id);
}
function advImmunizationSave(array $user,array $practice,int $patientId,string $action): void {
    requirePermission('immunizations.manage');global $pdo;
    if($action==='create'){
        $date=opsDate($_POST['administered_on']??'');if($date>opsToday($practice))throw new DomainException('Historical administration date cannot be in the future.');
        $source=advChoice('source',['patient_reported','external_record','local_record']);
        opsQuery("INSERT INTO medx_immunizations(organization_id,practice_id,patient_id,vaccine_name,administered_on,source,manufacturer,lot_number,notes,created_by)
            VALUES(?,?,?,?,?,?,?,?,?,?)",
            [...opsParams($user,$practice),$patientId,advRequired('vaccine_name',200),$date,$source,advOptional('manufacturer',150),advOptional('lot_number',80),advOptional('notes',1000),$user['id']]);
        advAudit($user,$practice,$patientId,'immunization_recorded','immunizations',(int)$pdo->lastInsertId());return;
    }
    if($action!=='entered_in_error')throw new DomainException('Invalid immunization action.');
    $id=opsId($_POST['record_id']??0);$r=advRecord('medx_immunizations',$user,$practice,$patientId,$id,true);
    if($r['status']!=='recorded')throw new DomainException('Record already marked in error.');
    opsQuery("UPDATE medx_immunizations SET status='entered_in_error',updated_by=? WHERE id=? AND organization_id=?",[$user['id'],$id,$user['organization_id']]);
    advAudit($user,$practice,$patientId,'immunization_entered_in_error','immunizations',$id);
}
function advTelehealthSave(array $user,array $practice,int $patientId,string $action): void {
    requirePermission('telehealth.manage');global $pdo;
    if($action==='create'){
        $aid=opsId($_POST['appointment_id']??0);$a=opsAppointment($user,$practice,$aid,true);
        if((int)$a['patient_id']!==$patientId || $a['visit_type']!=='telehealth'||!in_array($a['status'],['scheduled','confirmed','checked_in'],true))throw new DomainException('Select an open telehealth appointment for this patient.');
        if(opsQuery("SELECT id FROM medx_telehealth_sessions WHERE appointment_id=?",[$aid])->fetchColumn())throw new DomainException('This appointment already has a coordination record.');
        opsQuery("INSERT INTO medx_telehealth_sessions(organization_id,practice_id,patient_id,appointment_id,reference_number,created_by) VALUES(?,?,?,?,?,?)",
            [...opsParams($user,$practice),$patientId,$aid,opsNumber('TEL'),$user['id']]);
        advAudit($user,$practice,$patientId,'telehealth_planned','telehealth',(int)$pdo->lastInsertId());return;
    }
    $id=opsId($_POST['record_id']??0);$r=advRecord('medx_telehealth_sessions',$user,$practice,$patientId,$id,true);
    $a=opsAppointment($user,$practice,(int)$r['appointment_id'],true);
    $allowed=['planned'=>['ready','cancelled'],'ready'=>['finished','cancelled']];
    if(!in_array($action,$allowed[$r['status']]??[],true))throw new DomainException('Invalid coordination status.');
    if($action==='ready' && !in_array($a['status'],['confirmed','checked_in'],true))throw new DomainException('Confirm or check in the appointment first.');
    if($action==='finished' && !in_array($a['status'],['checked_in','completed'],true))throw new DomainException('The appointment has not been checked in.');
    opsQuery("UPDATE medx_telehealth_sessions SET status=?,updated_by=? WHERE id=? AND organization_id=?",[$action,$user['id'],$id,$user['organization_id']]);
    advAudit($user,$practice,$patientId,'telehealth_'.$action,'telehealth',$id);
}
function advCents($value): int {
    $s=(string)$value;if(!preg_match('/^\d{1,10}(\.\d{1,2})?$/D',$s))throw new DomainException('Stored financial amount needs review.');
    $p=explode('.',$s);return (int)$p[0]*100+(int)str_pad($p[1]??'',2,'0');
}
function advMoney(int $cents): string { return '$'.number_format($cents/100,2); }
function advStatementSnapshot(array $user,array $practice,int $patientId,bool $lock=false): array {
    // Only explicitly recorded remaining patient responsibility after posted insurer payments.
    // Never treat all claim outstanding as the patient's balance.
    $rows=opsQuery("SELECT c.id,c.claim_number,c.service_date,c.patient_responsibility,c.outstanding_balance,c.currency
        FROM claims c WHERE c.organization_id=? AND c.practice_id=? AND c.patient_id=? AND c.status IN('accepted','partially_paid','paid')
        AND c.patient_responsibility>0 AND c.currency='USD'
        AND EXISTS(SELECT 1 FROM payments p WHERE p.organization_id=c.organization_id AND p.practice_id=c.practice_id AND p.claim_id=c.id
            AND p.payment_source='insurance' AND p.status='posted')
        ORDER BY c.id".($lock?' FOR UPDATE':''),[...opsParams($user,$practice),$patientId])->fetchAll();
    $items=[];$total=0;
    foreach($rows as $r){
        $amount=advCents($r['patient_responsibility']);$balance=advCents($r['outstanding_balance']);
        if($amount>$balance)throw new DomainException('A claim responsibility exceeds the remaining balance. Reconcile payments first.');
        $items[]=['claim_id'=>(int)$r['id'],'claim_number'=>$r['claim_number'],'service_date'=>$r['service_date'],'cents'=>$amount];
        $total+=$amount;
    }
    return ['items'=>$items,'total_cents'=>$total];
}
function advStatementSave(array $user,array $practice,int $patientId,string $action): void {
    requirePermission('statements.manage');global $pdo;
    // Serialize statement publication per patient.
    if(!opsQuery("SELECT id FROM patients WHERE organization_id=? AND practice_id=? AND id=? FOR UPDATE",[...opsParams($user,$practice),$patientId])->fetchColumn())throw new DomainException('Patient not found.');
    if($action==='create'){
        $snapshot=advStatementSnapshot($user,$practice,$patientId,true);
        opsQuery("INSERT INTO medx_statements(organization_id,practice_id,patient_id,statement_number,statement_date,snapshot_json,total_cents,created_by) VALUES(?,?,?,?,?,?,?,?)",
            [...opsParams($user,$practice),$patientId,opsNumber('STM'),opsToday($practice),json_encode($snapshot['items'],JSON_THROW_ON_ERROR),$snapshot['total_cents'],$user['id']]);
        advAudit($user,$practice,$patientId,'statement_draft_created','statements',(int)$pdo->lastInsertId());return;
    }
    $id=opsId($_POST['record_id']??0);$r=advRecord('medx_statements',$user,$practice,$patientId,$id,true);
    if($action==='release' && $r['status']==='draft'){
        $current=advStatementSnapshot($user,$practice,$patientId,true);
        if(json_decode($r['snapshot_json'],true,512,JSON_THROW_ON_ERROR)!==$current['items'] || (int)$r['total_cents']!==$current['total_cents'])throw new DomainException('Claim balances changed. Generate a fresh statement before release.');
        opsQuery("UPDATE medx_statements SET status='superseded',updated_by=? WHERE organization_id=? AND practice_id=? AND patient_id=? AND status='released'",[$user['id'],...opsParams($user,$practice),$patientId]);
        opsQuery("UPDATE medx_statements SET status='released',released_at=?,updated_by=? WHERE id=? AND organization_id=?",[opsNow(),$user['id'],$id,$user['organization_id']]);
    }elseif($action==='void' && in_array($r['status'],['draft','released'],true)){
        opsQuery("UPDATE medx_statements SET status='voided',updated_by=? WHERE id=? AND organization_id=?",[$user['id'],$id,$user['organization_id']]);
    }else throw new DomainException('Invalid statement status.');
    advAudit($user,$practice,$patientId,'statement_'.$action,'statements',$id);
}
function advPortalAccountSave(array $user,array $practice,int $patientId,string $action): void {
    requirePermission('portal.accounts');global $pdo;
    if(!opsQuery("SELECT id FROM patients WHERE organization_id=? AND practice_id=? AND id=? FOR UPDATE",[...opsParams($user,$practice),$patientId])->fetchColumn())throw new DomainException('Patient not found.');
    $r=opsQuery("SELECT id,login_name,status FROM medx_portal_accounts WHERE organization_id=? AND practice_id=? AND patient_id=? FOR UPDATE",[...opsParams($user,$practice),$patientId])->fetch();
    if($action==='issue'){
        $nonce=$_SESSION['adv_issue_nonce'][$patientId]??null;
        $submitted=$_POST['issue_nonce']??null;
        if(!is_string($nonce)||!is_string($submitted)||!hash_equals($nonce,$submitted))throw new DomainException('Credential request was already used. Open the account again.');
        unset($_SESSION['adv_issue_nonce'][$patientId]);
        // Credentials generated locally; password displayed one time and never stored in plaintext.
        $secret=bin2hex(random_bytes(16));$hash=password_hash($secret,PASSWORD_DEFAULT);
        if($r){
            $id=(int)$r['id'];$login=$r['login_name'];
            opsQuery("UPDATE medx_portal_accounts SET password_hash=?,must_change=1,auth_version=auth_version+1,status='active',updated_by=? WHERE id=? AND organization_id=?",[$hash,$user['id'],$id,$user['organization_id']]);
        }else{
            $login='pt-'.bin2hex(random_bytes(10));
            opsQuery("INSERT INTO medx_portal_accounts(organization_id,practice_id,patient_id,login_name,password_hash,created_by) VALUES(?,?,?,?,?,?)",[...opsParams($user,$practice),$patientId,$login,$hash,$user['id']]);
            $id=(int)$pdo->lastInsertId();
        }
        // Caller displays the new credential only after transaction success.
        $GLOBALS['advOneTimeCredential']=['login'=>$login,'password'=>$secret];
        advAudit($user,$practice,$patientId,'portal_credentials_issued','portal',$id);
    }elseif($action==='disable' && $r && $r['status']==='active'){
        opsQuery("UPDATE medx_portal_accounts SET status='disabled',auth_version=auth_version+1,updated_by=? WHERE id=? AND organization_id=?",[$user['id'],$r['id'],$user['organization_id']]);
        advAudit($user,$practice,$patientId,'portal_account_disabled','portal',(int)$r['id']);
    }else throw new DomainException('Invalid account action.');
}
function advPortalRequestSave(array $user,array $practice,int $patientId,string $action): void {
    requirePermission('portal.requests');
    $id=opsId($_POST['record_id']??0);$r=advRecord('medx_portal_requests',$user,$practice,$patientId,$id,true);
    if($r['status']==='closed')throw new DomainException('Request is closed.');
    if($action==='respond' && $r['status']==='open'){
        opsQuery("UPDATE medx_portal_requests SET staff_response=?,status='responded',responded_by=?,responded_at=? WHERE id=? AND organization_id=?",
            [advRequired('staff_response',2000),$user['id'],opsNow(),$id,$user['organization_id']]);
    }elseif($action==='close' && $r['status']==='responded'){
        opsQuery("UPDATE medx_portal_requests SET status='closed' WHERE id=? AND organization_id=?",[$id,$user['organization_id']]);
    }else throw new DomainException('Respond before closing a request.');
    advAudit($user,$practice,$patientId,'portal_request_'.$action,'portal',$id);
}
function advIntegrationSave(array $user,array $practice,int $patientId,string $action): void {
    requirePermission('integrations.manage');global $pdo;
    if($action==='create'){
        $kind=advChoice('job_type',['claim','eligibility','pharmacy']);$source=opsId($_POST['source_id']??0);$date=null;
        if($kind==='claim'){
            requirePermission('claims.view');
            $row=opsQuery("SELECT id,service_date FROM claims WHERE organization_id=? AND practice_id=? AND patient_id=? AND id=? AND status<>'void' FOR UPDATE",[...opsParams($user,$practice),$patientId,$source])->fetch();
            if(!$row)throw new DomainException('Select a claim for this patient.');$date=$row['service_date'];
        }elseif($kind==='eligibility'){
            requirePermission('eligibility.manage');
            $row=opsQuery("SELECT id FROM patient_insurances WHERE organization_id=? AND practice_id=? AND patient_id=? AND id=? AND status='active' FOR UPDATE",[...opsParams($user,$practice),$patientId,$source])->fetch();
            if(!$row)throw new DomainException('Select an active policy for this patient.');$date=opsDate($_POST['service_date']??'');
        }else{
            requirePermission('medications.view');$row=advRecord('medx_medication_records',$user,$practice,$patientId,$source,true);
            if($row['record_type']!=='prescription_draft'||$row['status']!=='reviewed_draft')throw new DomainException('Select a reviewed local medication draft.');
        }
        if(opsQuery("SELECT id FROM medx_integration_jobs WHERE organization_id=? AND practice_id=? AND patient_id=? AND job_type=? AND source_id=? AND status='queued_test' LIMIT 1",[...opsParams($user,$practice),$patientId,$kind,$source])->fetchColumn())throw new DomainException('An open test job already exists for this record.');
        opsQuery("INSERT INTO medx_integration_jobs(organization_id,practice_id,patient_id,job_type,source_id,job_number,service_date,created_by) VALUES(?,?,?,?,?,?,?,?)",
            [...opsParams($user,$practice),$patientId,$kind,$source,opsNumber('TST'),$date,$user['id']]);
        advAudit($user,$practice,$patientId,'integration_test_queued','integrations',(int)$pdo->lastInsertId());return;
    }
    $id=opsId($_POST['record_id']??0);$r=advRecord('medx_integration_jobs',$user,$practice,$patientId,$id,true);
    if($r['status']!=='queued_test'||!in_array($action,['test_pass','test_fail','cancelled'],true))throw new DomainException('Invalid test job transition.');
    opsQuery("UPDATE medx_integration_jobs SET status=?,note=?,updated_by=? WHERE id=? AND organization_id=?",[$action,advOptional('note',1000),$user['id'],$id,$user['organization_id']]);
    advAudit($user,$practice,$patientId,'integration_'.$action,'integrations',$id);
}
