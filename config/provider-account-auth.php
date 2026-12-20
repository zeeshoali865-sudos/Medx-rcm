<?php
declare(strict_types=1);
// Staff authentication helpers only. Patient portal continues to have independent sessions.
function providerAccountsInstalled(): bool {
    static $installed=null;
    if($installed===null){
        global $pdo;
        $installed=(bool)$pdo->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='medx_provider_accounts'")->fetchColumn();
    }
    return $installed;
}
function providerAccountState(int $userId,int $organizationId): ?array {
    if(!providerAccountsInstalled())return null;
    global $pdo;
    $stmt=$pdo->prepare("SELECT l.*,d.first_name,d.last_name,d.credentials,d.specialty,d.email AS provider_email,d.status AS provider_status,p.practice_name,p.timezone,p.status AS practice_status,
        EXISTS(SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.organization_id=l.organization_id AND ur.user_id=l.user_id AND r.role_slug='clinical_provider') AS has_role,
        EXISTS(SELECT 1 FROM practice_assignments pa WHERE pa.organization_id=l.organization_id AND pa.practice_id=l.practice_id AND pa.user_id=l.user_id) AS has_practice,
        NOT EXISTS(SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=l.user_id AND (ur.organization_id<>l.organization_id OR r.role_slug<>'clinical_provider')) AS sole_role,
        NOT EXISTS(SELECT 1 FROM practice_assignments pa WHERE pa.user_id=l.user_id AND (pa.organization_id<>l.organization_id OR pa.practice_id<>l.practice_id)) AS sole_practice
        FROM medx_provider_accounts l
        LEFT JOIN providers d ON d.id=l.provider_id AND d.organization_id=l.organization_id AND d.practice_id=l.practice_id
        LEFT JOIN practices p ON p.id=l.practice_id AND p.organization_id=l.organization_id
        WHERE l.user_id=? LIMIT 1");
    $stmt->execute([$userId]);$row=$stmt->fetch();
    if(!$row)return null;
    $row['valid']=(int)$row['organization_id']===$organizationId&&$row['provider_status']==='active'&&$row['practice_status']==='active'&&(int)$row['has_role']===1&&(int)$row['has_practice']===1&&(int)$row['sole_role']===1&&(int)$row['sole_practice']===1;
    return $row;
}
function providerRequiresLink(int $userId,int $organizationId): bool {
    global $pdo;
    $s=$pdo->prepare("SELECT r.role_slug FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? AND ur.organization_id=?");
    $s->execute([$userId,$organizationId]);$roles=$s->fetchAll(PDO::FETCH_COLUMN);
    return in_array('clinical_provider',$roles,true)&&!in_array('admin',$roles,true);
}
// Provider-only route boundary. Legacy practice-wide modules remain available to other authorized staff.
function providerRouteAllowed(string $script,string $base): bool {
    if(!str_starts_with($script,$base))return false;
    $route=substr($script,strlen($base));
    return in_array($route,[
        'dashboards/','dashboards/index.php','dashboards/provider.php',
        'auth/provider-password.php','auth/logout.php',
        'modules/settings/profile.php','modules/settings/password.php',
        'modules/providers/patients.php','modules/operations/visits.php','modules/operations/intake.php','modules/advanced/chart.php',
        'modules/advanced/orders.php','modules/advanced/medications.php',
        'modules/advanced/immunizations.php','modules/advanced/telehealth.php','modules/portal/releases.php'
    ],true);
}
function providerPermissionAllowed(string $permission): bool {
    return in_array($permission,[
        'dashboard.view','patients.view','appointments.view','visits.view','intake.view','intake.manage',
        'clinical.view','clinical.manage','orders.view','orders.manage',
        'medications.view','medications.manage','immunizations.view','immunizations.manage','telehealth.view','portal.records'
    ],true);
}
// A treatment relationship is an assigned non-cancelled/no-show appointment or non-cancelled visit.
// This is a demo scope policy; it is not a production consent/assignment workflow.
function providerCareScope(array $user,array $practice,string $alias='p'): array {
    if(!isset($user['provider_account']))return ['',[]];
    $l=$user['provider_account'];
    if((int)$l['practice_id']!==(int)$practice['id']||(int)$l['organization_id']!==(int)$user['organization_id'])throw new DomainException('Provider practice access denied.');
    if($alias!=='p')throw new LogicException('Unexpected patient alias.');
    $provider=(int)$l['provider_id'];
    return [" AND (EXISTS(SELECT 1 FROM medx_appointments ca WHERE ca.organization_id=p.organization_id AND ca.practice_id=p.practice_id AND ca.patient_id=p.id AND ca.provider_id=? AND ca.status NOT IN ('cancelled','no_show')) OR EXISTS(SELECT 1 FROM medx_visits cv WHERE cv.organization_id=p.organization_id AND cv.practice_id=p.practice_id AND cv.patient_id=p.id AND cv.provider_id=? AND cv.status<>'cancelled'))",[$provider,$provider]];
}
