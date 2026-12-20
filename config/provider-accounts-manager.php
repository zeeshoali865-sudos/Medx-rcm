<?php
declare(strict_types=1);
require_once __DIR__.'/provider-availability-staff.php';
require_once __DIR__.'/validation.php';

function pcaAdmin(array $user): bool {
    return hasPermission('users.manage')&&in_array('admin',array_column(getUserRoles(),'role_slug'),true);
}
function pcaNeedAdmin(array $user): void {
    if(!pcaAdmin($user)){http_response_code(403);exit('Provider account administration requires administrator access.');}
}
function pcaLock(array $user,array $practice): void {
    pcaNeedAdmin($user);
    if(!opsQuery("SELECT id FROM organizations WHERE id=? AND status='active' FOR UPDATE",[$user['organization_id']])->fetchColumn()||
       !opsQuery("SELECT id FROM practices WHERE organization_id=? AND id=? AND status='active' FOR UPDATE",opsParams($user,$practice))->fetchColumn())throw new DomainException('Organization or practice unavailable.');
}
function pcaProvider(array $user,array $practice,int $id,bool $lock=false): ?array {
    return opsQuery("SELECT d.*,l.id AS link_id,l.user_id AS login_user_id,l.must_change,l.auth_version,u.status AS login_status,u.email AS login_email FROM providers d
        LEFT JOIN medx_provider_accounts l ON l.provider_id=d.id AND l.organization_id=d.organization_id AND l.practice_id=d.practice_id
        LEFT JOIN users u ON u.id=l.user_id
        WHERE d.organization_id=? AND d.practice_id=? AND d.id=?".($lock?' FOR UPDATE':''),[...opsParams($user,$practice),$id])->fetch()?:null;
}
function pcaEmail(string $email): string {
    $email=strtolower(trim($email));
    if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>191)throw new DomainException('Enter a valid provider login email.');
    return $email;
}
function pcaPassword($value,$confirmed): string {
    if(!is_string($value)||!is_string($confirmed)||strlen($value)<12||strlen($value)>72||str_contains($value,"\0")||$value!==$confirmed)throw new DomainException('Enter and confirm a password of 12–72 bytes.');
    return $value;
}
function pcaIdentity(array $data): array {
    $first=opsText($data['first_name']??'',100);$last=opsText($data['last_name']??'',100);
    if($first===''||$last===''||mb_strlen($first.' '.$last)>150)throw new DomainException('Enter first and last name (combined at most 150 characters).');
    $email=pcaEmail(opsText($data['email']??'',191));
    $npi=opsText($data['npi']??'',10);if(!validNpi($npi))throw new DomainException('Enter a valid 10-digit individual NPI with checksum.');
    $taxonomy=strtoupper(opsText($data['taxonomy_code']??'',10));if($taxonomy!==''&&!validTaxonomy($taxonomy))throw new DomainException('Enter a valid taxonomy code.');
    $type=opsText($data['provider_type']??'',30);if(!in_array($type,['physician','nurse_practitioner','physician_assistant','other'],true))throw new DomainException('Choose provider type.');
    $status=opsText($data['status']??'',20);if(!in_array($status,['active','inactive'],true))throw new DomainException('Choose provider status.');
    return ['first_name'=>$first,'last_name'=>$last,'credentials'=>opsText($data['credentials']??'',30)?:null,'npi'=>$npi,'taxonomy_code'=>$taxonomy?:null,'specialty'=>opsText($data['specialty']??'',100)?:null,'provider_type'=>$type,'email'=>$email,'phone'=>opsText($data['phone']??'',30)?:null,'status'=>$status];
}
function pcaClinicalRole(): int {
    $id=(int)opsQuery("SELECT id FROM roles WHERE role_slug='clinical_provider'")->fetchColumn();
    if(!$id)throw new DomainException('Clinical Provider role is missing. Import core v3 migration.');return $id;
}
function pcaUniqueEmail(array $user,string $email,int $providerId=0,int $accountUser=0): void {
    // Separate parameter comparisons avoid different email column collations.
    if(opsQuery("SELECT id FROM providers WHERE organization_id=? AND email=? AND id<>? LIMIT 1",[$user['organization_id'],$email,$providerId])->fetchColumn())throw new DomainException('This email belongs to another provider. Use a unique email.');
    if(opsQuery("SELECT id FROM users WHERE email=? AND id<>? LIMIT 1",[$email,$accountUser])->fetchColumn())throw new DomainException('A login with this email already exists. Use verified link existing account instead.');
}
function pcaCreateLogin(array $user,array $practice,array $provider,string $password): int {
    $scope=opsParams($user,$practice);$providerId=(int)$provider['id'];$email=pcaEmail((string)$provider['email']);
    pcaUniqueEmail($user,$email,$providerId);
    if(opsQuery("SELECT id FROM medx_provider_accounts WHERE provider_id=? LIMIT 1 FOR UPDATE",[$providerId])->fetchColumn())throw new DomainException('Provider already has a linked account.');
    $name=trim($provider['first_name'].' '.$provider['last_name']);
    if($name===''||mb_strlen($name)>150)throw new DomainException('Provider name is too long for account. Edit provider details first.');
    global $pdo;
    opsQuery("INSERT INTO users(full_name,email,phone,password,status) VALUES(?,?,?,?,?)",[$name,$email,$provider['phone']?:null,password_hash($password,PASSWORD_DEFAULT),$provider['status']==='active'?'active':'suspended']);
    $id=(int)$pdo->lastInsertId();
    opsQuery("INSERT INTO organization_members(organization_id,user_id,status) VALUES(?,?,'active')",[$scope[0],$id]);
    opsQuery("INSERT INTO user_roles(organization_id,user_id,role_id) VALUES(?,?,?)",[$scope[0],$id,pcaClinicalRole()]);
    opsQuery("INSERT INTO practice_assignments(organization_id,practice_id,user_id) VALUES(?,?,?)",[...$scope,$id]);
    opsQuery("INSERT INTO medx_provider_accounts(organization_id,practice_id,provider_id,user_id,created_by) VALUES(?,?,?,?,?)",[...$scope,$providerId,$id,$user['id']]);
    opsAudit($user,'provider_account_created','providers',$providerId);
    return $id;
}
function pcaLinkExisting(array $user,array $practice,array $p): void {
    if($p['link_id'])throw new DomainException('Provider already has a linked account.');
    if($p['status']!=='active')throw new DomainException('Activate the provider before linking an existing login.');
    $scope=opsParams($user,$practice);$email=pcaEmail((string)$p['email']);
    $account=opsQuery("SELECT id,status,full_name FROM users WHERE email=? LIMIT 1 FOR UPDATE",[$email])->fetch();
    if(!$account||$account['status']!=='active')throw new DomainException('No active existing account found for this exact email.');
    if((int)$account['id']===(int)$user['id'])throw new DomainException('You cannot link your own administrator account.');
    pcaUniqueEmail($user,$email,(int)$p['id'],(int)$account['id']);
    $id=(int)$account['id'];
    if(opsQuery("SELECT id FROM medx_provider_accounts WHERE user_id=? LIMIT 1 FOR UPDATE",[$id])->fetchColumn())throw new DomainException('This login is already linked to a different provider.');
    $members=opsQuery("SELECT organization_id,status FROM organization_members WHERE user_id=?",[$id])->fetchAll();
    $roles=opsQuery("SELECT r.role_slug FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.organization_id=? AND ur.user_id=?",[$scope[0],$id])->fetchAll(PDO::FETCH_COLUMN);
    $assign=opsQuery("SELECT practice_id FROM practice_assignments WHERE organization_id=? AND user_id=?",[$scope[0],$id])->fetchAll(PDO::FETCH_COLUMN);
    if(count($members)!==1||(int)$members[0]['organization_id']!==$scope[0]||$members[0]['status']!=='active'||count($roles)!==1||$roles[0]!=='clinical_provider'||count($assign)!==1||(int)$assign[0]!==$scope[1])throw new DomainException('Existing account must have only Clinical Provider role and the exact assigned practice in this organization. Resolve its access first.');
    $name=trim($p['first_name'].' '.$p['last_name']);if(mb_strlen($name)>150)throw new DomainException('Provider name too long.');
    opsQuery("UPDATE users SET full_name=?,phone=? WHERE id=?",[$name,$p['phone']?:null,$id]);
    // No automatic password reset, no email-only ownership claim; admin independently verified identity.
    opsQuery("INSERT INTO medx_provider_accounts(organization_id,practice_id,provider_id,user_id,must_change,created_by) VALUES(?,?,?,?,0,?)",[...$scope,$p['id'],$id,$user['id']]);
    opsAudit($user,'provider_account_linked','providers',(int)$p['id']);
}
function pcaHasHours(array $scope,int $provider): bool {
    return (bool)opsQuery("SELECT r.id FROM medx_provider_availability r LEFT JOIN medx_facilities f ON f.id=r.facility_id AND f.organization_id=r.organization_id AND f.practice_id=r.practice_id AND f.status='active' WHERE r.organization_id=? AND r.practice_id=? AND r.provider_id=? AND r.status='active' AND r.weekday BETWEEN 1 AND 7 AND r.start_minute<r.end_minute AND r.end_minute<=1440 AND r.duration_minutes BETWEEN 10 AND 240 AND (r.facility_id IS NULL OR f.id IS NOT NULL) LIMIT 1",[...$scope,$provider])->fetchColumn();
}
function pcaSave(array $user,array $practice,array $post): ?array {
    pcaLock($user,$practice);
    $scope=opsParams($user,$practice);
    $action=$post['action']??'';
    if($action==='create_provider'){
        $d=pcaIdentity($post);$password=pcaPassword($post['password']??null,$post['password_confirm']??null);
        pcaUniqueEmail($user,$d['email']);pcaClinicalRole();
        if($d['status']==='active'&&($post['confirm_schedule']??'')!=='yes')throw new DomainException('Confirm the provider’s actual weekly availability for an active provider.');
        if($d['status']==='active'&&(!paInstalled()||!hasPermission('portal.slots')||!hasPermission('appointments.manage')))throw new DomainException('Scheduling upgrade or permission missing.');
        opsQuery("INSERT INTO providers(organization_id,practice_id,first_name,last_name,credentials,npi,taxonomy_code,specialty,provider_type,email,phone,status) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)",[...$scope,...array_values($d)]);
        global $pdo;$id=(int)$pdo->lastInsertId();$p=$d+['id'=>$id];pcaCreateLogin($user,$practice,$p,$password);
        if($d['status']==='active'){
            $weekly=$post;$weekly['action']='weekly';$weekly['provider_id']=(string)$id;$weekly['facility_id']='0';$weekly['replace']='';
            paStaffSave($user,$practice,$weekly);
        }
        opsAudit($user,'provider_created','providers',$id);
        return null;
    }
    $id=opsId($post['provider_id']??0);
    if($action==='bulk'){
        if(($post['confirm_bulk']??'')!=='yes')throw new DomainException('Confirm verified delivery of temporary credentials.');
        $rows=opsQuery("SELECT d.* FROM providers d LEFT JOIN medx_provider_accounts l ON l.provider_id=d.id WHERE d.organization_id=? AND d.practice_id=? AND d.status='active' AND l.id IS NULL ORDER BY d.id FOR UPDATE",$scope)->fetchAll();
        $created=[];$skipped=0;
        // Existing email matches are deliberately skipped, not silently linked or reset.
        foreach($rows as $p){
            if(count($created)>=100)break;
            $email=strtolower(trim((string)$p['email']));
            if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>191||mb_strlen(trim($p['first_name'].' '.$p['last_name']))>150||
                opsQuery("SELECT id FROM users WHERE email=? LIMIT 1",[$email])->fetchColumn()||
                opsQuery("SELECT id FROM providers WHERE organization_id=? AND email=? AND id<>? LIMIT 1",[$scope[0],$email,$p['id']])->fetchColumn()){$skipped++;continue;}
            $secret=bin2hex(random_bytes(16));pcaCreateLogin($user,$practice,$p,$secret);
            $created[]=['name'=>$p['first_name'].' '.$p['last_name'],'email'=>$email,'password'=>$secret];
        }
        return ['credentials'=>$created,'skipped'=>$skipped];
    }
    $p=pcaProvider($user,$practice,$id,true);if(!$p)throw new DomainException('Provider not found in selected practice.');
    if($action==='create_login'){
        $password=pcaPassword($post['password']??null,$post['password_confirm']??null);
        pcaCreateLogin($user,$practice,$p,$password);return null;
    }
    if($action==='link_existing'){
        if(($post['confirm_link']??'')!=='yes')throw new DomainException('Confirm that you verified account and provider ownership.');
        pcaLinkExisting($user,$practice,$p);return null;
    }
    if($action==='edit_provider'){
        $d=pcaIdentity($post);$uid=(int)($p['login_user_id']??0);
        $needsHours=$d['status']==='active'&&!pcaHasHours($scope,$id);
        if($needsHours&&($post['confirm_schedule']??'')!=='yes')throw new DomainException('Set and confirm weekly working hours before activating this provider.');
        if($p['status']==='active'&&$d['status']==='inactive'&&opsQuery("SELECT id FROM medx_appointments WHERE organization_id=? AND practice_id=? AND provider_id=? AND status IN ('scheduled','confirmed','checked_in') AND end_at>UTC_TIMESTAMP() LIMIT 1 FOR UPDATE",[...$scope,$id])->fetchColumn())throw new DomainException('Reassign or cancel this provider’s upcoming appointments before deactivation.');
        if($uid)pcaUniqueEmail($user,$d['email'],$id,$uid);
        else{
            if(opsQuery("SELECT id FROM providers WHERE organization_id=? AND email=? AND id<>? LIMIT 1",[$scope[0],$d['email'],$id])->fetchColumn())throw new DomainException('This email belongs to another provider.');
        }
        opsQuery("UPDATE providers SET first_name=?,last_name=?,credentials=?,npi=?,taxonomy_code=?,specialty=?,provider_type=?,email=?,phone=?,status=? WHERE organization_id=? AND practice_id=? AND id=?",[...array_values($d),...$scope,$id]);
        if($needsHours){
            $weekly=$post;$weekly['action']='weekly';$weekly['provider_id']=(string)$id;$weekly['facility_id']='0';$weekly['replace']='';
            paStaffSave($user,$practice,$weekly);
        }
        if($uid){
            opsQuery("UPDATE users SET full_name=?,email=?,phone=?,status=? WHERE id=?",[$d['first_name'].' '.$d['last_name'],$d['email'],$d['phone'],$d['status']==='active'?'active':'suspended',$uid]);
            opsQuery("UPDATE medx_provider_accounts SET auth_version=auth_version+1,updated_by=? WHERE organization_id=? AND practice_id=? AND provider_id=?",[$user['id'],...$scope,$id]);
        }
        opsAudit($user,'provider_updated','providers',$id);return null;
    }
    if($action==='reset_password'){
        if(!$p['login_user_id'])throw new DomainException('Create or link the account first.');
        $password=pcaPassword($post['password']??null,$post['password_confirm']??null);
        opsQuery("UPDATE users SET password=? WHERE id=?",[password_hash($password,PASSWORD_DEFAULT),$p['login_user_id']]);
        opsQuery("UPDATE medx_provider_accounts SET must_change=1,auth_version=auth_version+1,updated_by=? WHERE organization_id=? AND practice_id=? AND provider_id=?",[$user['id'],...$scope,$id]);
        opsAudit($user,'provider_password_reset','providers',$id);return null;
    }
    throw new DomainException('Invalid provider action.');
}
