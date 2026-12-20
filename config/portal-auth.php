<?php
declare(strict_types=1);

// This standalone training portal never loads the staff authentication/session code.
require_once __DIR__.'/environment.php';
date_default_timezone_set('UTC');
if(!medxLocalRequest()&&(!medxPortalRemoteEnabled()||!medxHttps()||!medxPublicHostMatches())){
    http_response_code(403);exit('Remote training portal is disabled. Configure the approved HTTPS host and enable MEDX_PORTAL_REMOTE.');
}
require_once __DIR__.'/database.php';
ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');ini_set('session.use_trans_sid','0');
session_name('MEDX_PATIENT_PORTAL');
session_set_cookie_params(['lifetime'=>0,'path'=>BASE_URL.'portal/','secure'=>medxHttps(),'httponly'=>true,'samesite'=>'Strict']);
session_start();
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
$portalScriptNonce=base64_encode(random_bytes(18));
header("Content-Security-Policy: default-src 'self'; style-src 'self'; script-src 'nonce-{$portalScriptNonce}'; img-src 'self' data:; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
header('Referrer-Policy: no-referrer');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
function portalE($v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function portalQuery(string $sql,array $params=[]): PDOStatement {global $pdo;$stmt=$pdo->prepare($sql);$stmt->execute($params);return $stmt;}
function portalNow(): string {return gmdate('Y-m-d H:i:s');}
function portalAudit(int $organizationId,string $action,int $recordId): void {
    // Portal actors have no staff user_id. Keep only scoped event metadata in the existing audit log.
    try {
        portalQuery("INSERT INTO activity_logs(organization_id,user_id,action,module,record_id,description,ip_address)
            VALUES(?,NULL,?,'patient_portal',?,'Patient portal account activity.',?)",
            [$organizationId,$action,$recordId,$_SERVER['REMOTE_ADDR']??null]);
    } catch(Throwable $e) {
        error_log('Patient portal audit write failed: '.get_class($e).' '.$e->getCode());
        throw $e;
    }
}
function portalText(string $key,int $max): string {
    $v=$_POST[$key]??'';if(!is_string($v))throw new DomainException('Invalid form value.');
    $v=trim($v);if(mb_strlen($v)>$max)throw new DomainException('Text exceeds the allowed length.');return $v;
}
function portalPass(string $key): string {
    $v=$_POST[$key]??'';if(!is_string($v)||strlen($v)>72||str_contains($v,"\0"))throw new DomainException('Invalid password.');return $v;
}
function portalResetSession(): void {
    $_SESSION=[];session_regenerate_id(true);$_SESSION['portal_csrf']=bin2hex(random_bytes(32));
}
if(isset($_SESSION['account_id'])&&time()-(int)($_SESSION['last_activity']??0)>1800)portalResetSession();
if(!isset($_SESSION['portal_csrf']))$_SESSION['portal_csrf']=bin2hex(random_bytes(32));
function portalToken(): void {echo '<input type="hidden" name="csrf_token" value="'.portalE($_SESSION['portal_csrf']).'">';}
function portalCheckCsrf(): void {
    $token=$_POST['csrf_token']??null;
    if(!is_string($token)||!hash_equals($_SESSION['portal_csrf'],$token)){http_response_code(403);exit('Invalid security token.');}
}
function portalAccount(bool $lock=false): ?array {
    $id=(int)($_SESSION['account_id']??0);$version=(int)($_SESSION['auth_version']??0);
    if(!$id||!$version)return null;
    $r=portalQuery("SELECT a.*,p.first_name,p.last_name,p.patient_number,pr.practice_name,pr.timezone
      FROM medx_portal_accounts a JOIN patients p ON p.id=a.patient_id AND p.organization_id=a.organization_id AND p.practice_id=a.practice_id
      JOIN practices pr ON pr.id=a.practice_id AND pr.organization_id=a.organization_id
      JOIN organizations o ON o.id=a.organization_id
      WHERE a.id=? AND a.auth_version=? AND a.status='active' AND p.status='active' AND pr.status='active' AND o.status='active'".($lock?' FOR UPDATE':''),[$id,$version])->fetch();
    if(!$r){portalResetSession();return null;}$_SESSION['last_activity']=time();return $r;
}
function portalRateLimit(string $login): bool {
    global $pdo;
    $keys=[hash('sha256','ip:'.($_SERVER['REMOTE_ADDR']??''))=>30,hash('sha256','handle:'.$login)=>8];
    try{
        $pdo->beginTransaction();$allowed=true;
        foreach($keys as $key=>$limit){
            portalQuery("INSERT INTO medx_portal_login_limits(key_hash,attempts,window_start) VALUES(?,1,UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE attempts=IF(window_start<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 15 MINUTE),1,LEAST(attempts+1,1000000)),
             window_start=IF(window_start<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 15 MINUTE),UTC_TIMESTAMP(),window_start)",[$key]);
            if((int)portalQuery("SELECT attempts FROM medx_portal_login_limits WHERE key_hash=?",[$key])->fetchColumn()>$limit)$allowed=false;
        }
        $pdo->commit();return $allowed;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();return false;}
}
function portalLogin(string $login,string $pass): bool {
    if(!portalRateLimit($login))return false;
    $r=portalQuery("SELECT a.id,a.organization_id,a.password_hash,a.auth_version FROM medx_portal_accounts a
      JOIN patients p ON p.id=a.patient_id AND p.organization_id=a.organization_id AND p.practice_id=a.practice_id
      JOIN practices pr ON pr.id=a.practice_id AND pr.organization_id=a.organization_id
      JOIN organizations o ON o.id=a.organization_id
      WHERE a.login_name=? AND a.status='active' AND p.status='active' AND pr.status='active' AND o.status='active' LIMIT 1",[$login])->fetch();
    // Fixed dummy bcrypt hash for uniform invalid-account password verification.
    $dummy='$2y$10$MUec8NfLYYxBHPGpUuaeTeZQqpU4peVgNVDPNj95hOmTxfQ6ZCSNm';
    $valid=password_verify($pass,$r['password_hash']??$dummy);
    if(!$r||!$valid)return false;
    portalAudit((int)$r['organization_id'],'portal_login',(int)$r['id']);
    portalResetSession();$_SESSION['account_id']=(int)$r['id'];$_SESSION['auth_version']=(int)$r['auth_version'];$_SESSION['last_activity']=time();
    return true;
}
function portalRedirect(): void {header('Location: '.BASE_URL.'portal/index.php');exit;}
function portalToday(array $a): string {
    try{$zone=new DateTimeZone($a['timezone']);}catch(Throwable $e){$zone=new DateTimeZone('UTC');}
    return (new DateTimeImmutable('now',$zone))->format('Y-m-d');
}
function portalDate(string $key,array $a): ?string {
    $s=portalText($key,10);if($s==='')return null;
    if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$s))throw new DomainException('Enter a valid preferred date.');
    $date=DateTimeImmutable::createFromFormat('!Y-m-d',$s);if(!$date||$date->format('Y-m-d')!==$s||$s<portalToday($a)||$s>'2100-12-31')throw new DomainException('Choose a future or current date.');
    return $s;
}
function portalChangePassword(array $a): void {
    global $pdo;
    $old=portalPass('current_password');$new=portalPass('new_password');$confirm=portalPass('confirm_password');
    if(!password_verify($old,$a['password_hash']))throw new DomainException('Current password is incorrect.');
    if(strlen($new)<12||$new!==$confirm||$new===$old)throw new DomainException('Use a different password of at least 12 characters and confirm it.');
    $stmt=portalQuery("UPDATE medx_portal_accounts SET password_hash=?,must_change=0,auth_version=auth_version+1 WHERE id=? AND auth_version=? AND status='active'",
        [password_hash($new,PASSWORD_DEFAULT),$a['id'],$a['auth_version']]);
    if($stmt->rowCount()!==1)throw new DomainException('Account changed. Sign in again.');
    $id=(int)$a['id'];$version=(int)$a['auth_version']+1;
    portalAudit((int)$a['organization_id'],'portal_password_changed',$id);
    portalResetSession();$_SESSION['account_id']=$id;$_SESSION['auth_version']=$version;$_SESSION['last_activity']=time();
}
function portalCreateRequest(array $a): void {
    global $pdo;
    $category=portalText('category',20);
    if(!in_array($category,['appointment','billing','administrative'],true))throw new DomainException('Select a request category.');
    $msg=portalText('message',2000);if($msg==='')throw new DomainException('Enter a request message.');
    $date=$category==='appointment'?portalDate('preferred_date',$a):null;
    try{
        $pdo->beginTransaction();$locked=portalAccount(true);
        if(!$locked||$locked['must_change'])throw new DomainException('Sign in again.');
        if((int)portalQuery("SELECT COUNT(*) FROM medx_portal_requests WHERE organization_id=? AND practice_id=? AND patient_id=? AND status IN('open','responded')",
            [$a['organization_id'],$a['practice_id'],$a['patient_id']])->fetchColumn()>=20)throw new DomainException('There are too many open requests. Wait for staff to close existing requests.');
        portalQuery("INSERT INTO medx_portal_requests(organization_id,practice_id,patient_id,account_id,category,preferred_date,message) VALUES(?,?,?,?,?,?,?)",
            [$a['organization_id'],$a['practice_id'],$a['patient_id'],$a['id'],$category,$date,$msg]);
        portalAudit((int)$a['organization_id'],'portal_request_created',(int)$pdo->lastInsertId());
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
