<?php
declare(strict_types=1);
require_once __DIR__.'/operations-functions.php';
require_once __DIR__.'/portal-onboarding-shared.php';

function p3Request(array $user,array $practice,int $id,bool $lock=false): ?array {
    return opsQuery("SELECT * FROM medx_portal_access_requests WHERE organization_id=? AND practice_id=? AND id=?".($lock?' FOR UPDATE':''),[...opsParams($user,$practice),$id])->fetch()?:null;
}
function p3Candidates(array $user,array $practice,array $r): array {
    if($r['request_type']!=='registration')return [];
    return opsQuery("SELECT id,patient_number,first_name,last_name,date_of_birth,email,phone,status FROM patients WHERE organization_id=? AND practice_id=? AND (
        (date_of_birth=? AND LOWER(first_name)=LOWER(?) AND LOWER(last_name)=LOWER(?))
        OR (? IS NOT NULL AND patient_number=?) OR (? IS NOT NULL AND email=?) OR (? IS NOT NULL AND phone=?))
        ORDER BY id DESC LIMIT 50",
        [...opsParams($user,$practice),$r['date_of_birth'],$r['first_name'],$r['last_name'],$r['patient_number'],$r['patient_number'],$r['email'],$r['email'],$r['phone'],$r['phone']])->fetchAll();
}
function p3RecoveryAccount(array $user,array $practice,array $r,bool $lock=false): ?array {
    return opsQuery("SELECT a.id,a.login_name,a.status,a.patient_id,p.patient_number,p.first_name,p.last_name,p.date_of_birth,p.phone,p.email,p.status AS patient_status
      FROM medx_portal_accounts a JOIN patients p ON p.id=a.patient_id AND p.organization_id=a.organization_id AND p.practice_id=a.practice_id
      WHERE a.organization_id=? AND a.practice_id=? AND a.login_name=? LIMIT 1".($lock?' FOR UPDATE':''),[...opsParams($user,$practice),$r['requested_login']])->fetch()?:null;
}
function p3StaffReview(array $user,array $practice,array $post): ?array {
    requirePermission('portal.onboarding');requirePermission('portal.accounts');requirePermission('patients.view');
    global $pdo;$scope=opsParams($user,$practice);$id=opsId($post['request_id']??0);
    if(!opsQuery("SELECT id FROM practices WHERE organization_id=? AND id=? AND status='active' FOR UPDATE",$scope)->fetchColumn())throw new DomainException('Practice unavailable.');
    $r=p3Request($user,$practice,$id,true);
    if(!$r||$r['status']!=='pending')throw new DomainException('Request is no longer pending in this practice.');
    $action=$post['action']??'';
    if($action==='reject'){
        $note=opsText($post['review_note']??'',500);if($note==='')throw new DomainException('Enter an internal review reason.');
        opsQuery("UPDATE medx_portal_access_requests SET status='rejected',reviewed_by=?,reviewed_at=UTC_TIMESTAMP(),review_note=? WHERE organization_id=? AND practice_id=? AND id=?",
            [$user['id'],$note,...$scope,$id]);
        opsAudit($user,'portal_access_request_rejected','patient_portal',$id);return null;
    }
    if(($post['confirm_identity']??'')!=='yes')throw new DomainException('Verify identity independently before approving.');
    $method=opsText($post['verification_method']??'',40);
    if(!in_array($method,['in_person','verified_existing_contact'],true))throw new DomainException('Choose the verification method used.');
    $note=opsText($post['review_note']??'',500);
    $secret=bin2hex(random_bytes(16));$hash=password_hash($secret,PASSWORD_DEFAULT);
    if($r['request_type']==='recovery'){
        if($action!=='reset')throw new DomainException('Invalid recovery action.');
        $a=p3RecoveryAccount($user,$practice,$r,true);
        if(!$a||$a['status']!=='active'||$a['patient_status']!=='active')throw new DomainException('No active account available for recovery. Use account administration after verifying identity.');
        $patientId=(int)$a['patient_id'];$accountId=(int)$a['id'];$login=$a['login_name'];
        // Explicit reset only after review. Do not enable disabled accounts or modify identity.
        $stmt=opsQuery("UPDATE medx_portal_accounts SET password_hash=?,must_change=1,auth_version=auth_version+1,updated_by=? WHERE organization_id=? AND practice_id=? AND patient_id=? AND id=? AND status='active'",
            [$hash,$user['id'],...$scope,$patientId,$accountId]);
        if($stmt->rowCount()!==1)throw new DomainException('Account changed. Review again.');
        $audit='portal_recovery_completed';
    }else{
        if(!in_array($action,['approve_existing','approve_new'],true))throw new DomainException('Choose registration action.');
        $login=p3LoginName(opsText($post['approved_login']??'',64));
        // Username uniqueness is global in the existing portal, but never disclose the other owner.
        if(opsQuery("SELECT id FROM medx_portal_accounts WHERE login_name=? LIMIT 1",[$login])->fetchColumn())throw new DomainException('Username unavailable. Choose a different username or use recovery for an existing account.');
        $candidates=p3Candidates($user,$practice,$r);
        if($action==='approve_existing'){
            $patientId=opsId($post['existing_patient_id']??0);$candidateIds=array_map('intval',array_column($candidates,'id'));
            if(!$patientId||!in_array($patientId,$candidateIds,true))throw new DomainException('Select a matching candidate. Resolve mismatched identity in the patient register before proceeding.');
            $p=opsQuery("SELECT id,date_of_birth,status FROM patients WHERE organization_id=? AND practice_id=? AND id=? FOR UPDATE",[...$scope,$patientId])->fetch();
            if(!$p||$p['status']!=='active'||$p['date_of_birth']!==$r['date_of_birth'])throw new DomainException('Selected patient is inactive or date of birth does not match. Resolve identity first.');
        }else{
            requirePermission('patients.manage');
            if($r['patient_kind']!=='new_patient'||$r['patient_number']||$candidates)throw new DomainException('Potential existing patient record detected. Review matching records; do not create a duplicate.');
            if($method!=='in_person')throw new DomainException('New patient registrations in this demo require in-person verification.');
            $country=opsQuery("SELECT country FROM practices WHERE organization_id=? AND id=?",$scope)->fetchColumn();
            if(!is_string($country)||!preg_match('/^[A-Z]{2}$/D',$country))$country='US';
            p3AdultDob($r['date_of_birth']);
            opsQuery("INSERT INTO patients(organization_id,practice_id,patient_number,first_name,last_name,date_of_birth,gender,phone,email,address,city,state,zip_code,country,status) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,'active')",
                [...$scope,generatePatientNumber(),$r['first_name'],$r['last_name'],$r['date_of_birth'],$r['gender'],$r['phone'],$r['email'],$r['address'],$r['city'],$r['state'],$r['zip_code'],$country]);
            $patientId=(int)$pdo->lastInsertId();logPatientActivity('patient_created',$patientId);
        }
        if(opsQuery("SELECT id FROM medx_portal_accounts WHERE organization_id=? AND practice_id=? AND patient_id=? FOR UPDATE",[...$scope,$patientId])->fetchColumn())throw new DomainException('Patient already has a portal account. Do not overwrite it through registration; use verified recovery.');
        opsQuery("INSERT INTO medx_portal_accounts(organization_id,practice_id,patient_id,login_name,password_hash,created_by) VALUES(?,?,?,?,?,?)",
            [...$scope,$patientId,$login,$hash,$user['id']]);
        $accountId=(int)$pdo->lastInsertId();$audit='portal_registration_approved';
    }
    $stmt=opsQuery("UPDATE medx_portal_access_requests SET status='completed',patient_id=?,account_id=?,verification_method=?,reviewed_by=?,reviewed_at=UTC_TIMESTAMP(),review_note=? WHERE organization_id=? AND practice_id=? AND id=? AND status='pending'",
        [$patientId,$accountId,$method,$user['id'],$note?:null,...$scope,$id]);
    if($stmt->rowCount()!==1)throw new DomainException('Request changed. Refresh and review again.');
    opsAudit($user,$audit,'patient_portal',$id,$patientId,(int)$practice['id']);
    // Caller renders this only if opsTransaction commits; never persist the plaintext in sessions, logs, or requests.
    return ['login'=>$login,'password'=>$secret];
}
