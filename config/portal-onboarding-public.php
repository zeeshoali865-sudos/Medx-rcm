<?php
declare(strict_types=1);
require_once __DIR__.'/portal2-patient.php';
require_once __DIR__.'/portal-onboarding-shared.php';
function p3Ready(): void {
    p2RequireInstalled();
    if(!p3Installed()){http_response_code(503);exit('Patient registration setup is incomplete. Contact your practice administrator.');}
}
function p3Nonce(string $kind): string {
    return $_SESSION['p3_nonce'][$kind]=bin2hex(random_bytes(20));
}
function p3ConsumeNonce(string $kind): void {
    portalCheckCsrf();$sent=$_POST['form_nonce']??null;$nonce=$_SESSION['p3_nonce'][$kind]??null;
    if(!is_string($sent)||!is_string($nonce)||!hash_equals($nonce,$sent))throw new DomainException('This form was already submitted. Please try again.');
    unset($_SESSION['p3_nonce'][$kind]);
}
// Independent rate limits reuse the existing counter table. No raw email/login/IP stored as keys.
function p3Throttle(string $kind,string $value): void {
    global $pdo;$keys=[hash('sha256','p3:'.$kind.':ip:'.($_SERVER['REMOTE_ADDR']??''))=>15,hash('sha256','p3:'.$kind.':value:'.$value)=>5];
    $pdo->beginTransaction();
    try{
        $allowed=true;
        foreach($keys as $key=>$limit){
            p2Query("INSERT INTO medx_portal_login_limits(key_hash,attempts,window_start) VALUES(?,1,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE attempts=IF(window_start<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 15 MINUTE),1,LEAST(attempts+1,1000000)),window_start=IF(window_start<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 15 MINUTE),UTC_TIMESTAMP(),window_start)",[$key]);
            if((int)p2Query("SELECT attempts FROM medx_portal_login_limits WHERE key_hash=?",[$key])->fetchColumn()>$limit)$allowed=false;
        }
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    if(!$allowed)throw new DomainException('Too many requests. Try again in 15 minutes or contact the practice.');
}
function p3Contact(): array {
    $phone=portalText('phone',30);$email=portalText('email',191);
    if($phone===''&&$email==='')throw new DomainException('Enter a phone number or email for the practice to contact you.');
    if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))throw new DomainException('Enter a valid email.');
    if($phone!==''&&(!preg_match('/^[0-9+() .-]+$/D',$phone)||strlen(preg_replace('/\D/','',$phone))<7))throw new DomainException('Enter a valid phone number.');
    return [$phone?:null,$email?:null];
}
function p3Submit(string $kind): string {
    global $pdo;
    if(!in_array($kind,['registration','recovery'],true))throw new LogicException('Invalid request type.');
    if(portalAccount())throw new DomainException('Sign out before requesting a new account.');
    p3ConsumeNonce($kind);
    $p=p3PracticeById(p2Id($_POST['practice_id']??0));$login=p3LoginName(portalText('requested_login',64));
    p3Throttle($kind,$login);
    [$phone,$email]=p3Contact();$patientKind=$patientNumber=$first=$last=$dob=$gender=$address=$city=$state=$zip=null;
    if($kind==='registration'){
        $patientKind=portalText('patient_kind',30);if(!in_array($patientKind,['new_patient','existing_patient'],true))throw new DomainException('Choose whether you are already a patient.');
        $patientNumber=portalText('patient_number',40)?:null;
        $first=portalText('first_name',100);$last=portalText('last_name',100);
        if($first===''||$last==='')throw new DomainException('First and last name are required.');
        $dob=p3AdultDob(portalText('date_of_birth',10));$gender=portalText('gender',15);
        if(!in_array($gender,['male','female','other','unknown'],true))throw new DomainException('Choose a gender option.');
        $address=portalText('address',255)?:null;$city=portalText('city',100)?:null;$state=strtoupper(portalText('state',2))?:null;$zip=portalText('zip_code',10)?:null;
        if($state&&!preg_match('/^[A-Z]{2}$/D',$state))throw new DomainException('Use a two-letter state abbreviation.');
        if(($_POST['consent']??'')!=='1')throw new DomainException('Confirm that the practice must verify your identity.');
    }
    $receipt=p3NewReceipt();
    $pdo->beginTransaction();
    try{
        // No patient or account lookup: neither registration nor recovery reveals existence.
        p2Query("INSERT INTO medx_portal_access_requests(organization_id,practice_id,request_type,receipt_hash,requested_login,patient_kind,patient_number,first_name,last_name,date_of_birth,gender,phone,email,address,city,state,zip_code) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
          [(int)$p['organization_id'],(int)$p['id'],$kind,p3ReceiptHash($receipt),$login,$patientKind,$patientNumber,$first,$last,$dob,$gender,$phone,$email,$address,$city,$state,$zip]);
        $id=(int)$pdo->lastInsertId();portalAudit((int)$p['organization_id'],'portal_access_request_submitted',$id);$pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    return $receipt;
}
function p3Status(): ?string {
    p3ConsumeNonce('status');
    $receipt=strtoupper(portalText('receipt',50));if(!preg_match('/^MEDX-[A-F0-9]{40}$/D',$receipt))throw new DomainException('Enter the full request code you received.');
    p3Throttle('status',p3ReceiptHash($receipt));
    $r=p2Query("SELECT status FROM medx_portal_access_requests WHERE receipt_hash=? LIMIT 1",[p3ReceiptHash($receipt)])->fetch();
    if(!$r)return null;
    // Intentionally no patient ID, username, identity details, or password. A completed/rejected request only reveals processed status.
    return $r['status']==='pending'?'Pending practice review':'Review completed — contact the practice for next steps';
}
