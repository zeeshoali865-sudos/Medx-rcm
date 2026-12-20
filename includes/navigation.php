<?php
declare(strict_types=1);
require_once __DIR__.'/../config/auth.php';

function medxNavigation(): array {
    $linked=isset(currentUser()['provider_account']);
    if($linked)return [
        'WORKSPACE'=>[
            ['My Clinical Dashboard','layout-dashboard','dashboards/provider.php','dashboard.view'],
            ['My Patients','users','modules/providers/patients.php','patients.view'],
            ['My Encounters','clipboard-list','modules/operations/visits.php','visits.view'],
            ['Patient Intake','heart-pulse','modules/operations/intake.php','intake.view'],
        ],
        'CLINICAL WORKSPACE'=>[
            ['Clinical Chart','notebook-pen','modules/advanced/chart.php','clinical.view'],
            ['Laboratory & Imaging','flask-conical','modules/advanced/orders.php','orders.view'],
            ['Medication & eRx Drafts','pill','modules/advanced/medications.php','medications.view'],
            ['Immunization History','syringe','modules/advanced/immunizations.php','immunizations.view'],
            ['Telehealth Coordination','video','modules/advanced/telehealth.php','telehealth.view'],
            ['Patient Record Releases','file-check','modules/portal/releases.php',['portal.records','patients.view']],
        ],
        'MY ACCOUNT'=>[
            ['My Profile','user-round','modules/settings/profile.php','dashboard.view'],
            ['Change Password','lock-keyhole','modules/settings/password.php','dashboard.view'],
        ],
    ];
    return [
        'WORKSPACE'=>[
            [$linked?'My Clinical Dashboard':'Dashboard','layout-dashboard',$linked?'dashboards/provider.php':'dashboards/index.php','dashboard.view'],
            ...($linked?[]:[['Revenue Dashboard','chart-no-axes-combined','dashboards/revenue.php','dashboard.view']]),
            ['Module Directory','layout-grid','modules/enterprise/catalog.php','dashboard.view'],
            ['Practice Operations','activity','modules/operations/index.php',['any'=>['appointments.view','visits.view','tasks.view','facilities.manage']]],
            ['Patient / Claim Search','search','modules/workstation/index.php',['workstation.search','patients.view']],
            ['Notifications','bell','modules/notifications/index.php','dashboard.view'],
        ],
        'PATIENT CARE'=>[
            ['Appointments','calendar-days','modules/operations/schedule.php','appointments.view'],
            ['Encounters','clipboard-list','modules/operations/visits.php','visits.view'],
            ['Patients','users','modules/patients/index.php','patients.view'],
            ['Patient Intake','heart-pulse','modules/operations/intake.php','intake.view'],
            ['Practice Tasks','list-checks','modules/operations/tasks.php','tasks.view'],
        ],
        'CLINICAL WORKSPACE'=>[
            ['Clinical Chart','notebook-pen','modules/advanced/chart.php','clinical.view'],
            ['Laboratory & Imaging','flask-conical','modules/advanced/orders.php','orders.view'],
            ['Medication & eRx Drafts','pill','modules/advanced/medications.php','medications.view'],
            ['Immunization History','syringe','modules/advanced/immunizations.php','immunizations.view'],
            ['Telehealth Coordination','video','modules/advanced/telehealth.php','telehealth.view'],
            ['Documentation Review','clipboard-check','modules/advanced/review.php','review.view'],
            ['Population Health','users','modules/advanced/population.php','population.view'],
        ],
        'PATIENT PORTAL'=>[
            ['Portal Accounts','user-check','modules/advanced/portal-admin.php','portal.accounts'],
            ['Patient Registration Requests','user-plus','modules/portal/onboarding.php',['portal.onboarding','portal.accounts','patients.view']],
            ['Provider Availability','calendar-clock','modules/portal/availability.php',['portal.slots','appointments.manage']],
            ['Special Booking Slots','calendar-days','modules/portal/slots.php',['portal.slots','appointments.manage']],
            ['Patient Record Releases','file-check','modules/portal/releases.php',['portal.records','patients.view']],
            ['Patient Requests','messages-square','modules/advanced/portal-requests.php','portal.requests'],
        ],
        'INSURANCE WORKFLOW'=>[
            ['Patient Insurance','shield','modules/insurance/index.php','insurance.manage'],
            ['Payer Directory','building-2','modules/insurance/payers.php','insurance.manage'],
            ['Eligibility','shield-check','modules/eligibility/index.php','eligibility.manage'],
            ['Authorizations','clipboard-check','modules/authorizations/index.php',['authorizations.view','patients.view']],
            ['Referrals','arrow-right-left','modules/referrals/index.php',['referrals.view','patients.view']],
            ['Patient Notes','notebook-pen','modules/patient-notes/index.php',['patient_notes.view','patients.view']],
        ],
        'REVENUE CYCLE'=>[
            ['Medical Coding','code-2','modules/coding/index.php','coding.manage'],
            ['Charge Entry','clipboard-plus','modules/charges/index.php','charges.manage'],
            ['Claims','files','modules/claims/index.php','claims.view'],
            ['HCFA Forms','file-text','modules/hcfa/index.php',['hcfa.view','patients.view']],
            ['Patient Statements','receipt','modules/advanced/statements.php','statements.view'],
            ['Payments','wallet','modules/payments/index.php','payments.manage'],
            ['ERA Remittances','receipt','modules/payments/era.php','payments.manage'],
            ['Denials','shield-alert','modules/denials/index.php','denials.manage'],
            ['Accounts Receivable','chart-no-axes-combined','modules/ar/index.php','ar.manage'],
            ['RCM Work Buckets','layers','modules/workstation/buckets.php',['workstation.view','claims.view','patients.view']],
            ['Reports & Analytics','bar-chart-3','modules/analytics/index.php','reports.view'],
        ],
        'ADMINISTRATION'=>[
            ['Practices','building-2','modules/practices/index.php','practices.manage'],
            ['Service Locations','map-pin','modules/operations/facilities.php','facilities.manage'],
            ['Providers & Accounts','stethoscope','modules/providers/index.php','providers.manage'],
            ['Employees','users-round','modules/employees/index.php','users.manage'],
            ['Audit Logs','shield-check','modules/audit/index.php','audit.view'],
            ['Integration Test Center','network','modules/advanced/integrations.php','integrations.view'],
            ['System Settings','settings','modules/settings/index.php','settings.manage'],
        ],
        'MY ACCOUNT'=>[
            ['My Profile','user-round','modules/settings/profile.php','dashboard.view'],
            ['Change Password','lock-keyhole','modules/settings/password.php','dashboard.view'],
        ],
    ];
}
function medxCanSeeNavigation($required): bool {
    if(is_string($required))return hasPermission($required);
    if(isset($required['any'])){
        foreach($required['any'] as $permission)if(hasPermission($permission))return true;
        return false;
    }
    foreach($required as $permission)if(!hasPermission($permission))return false;
    return true;
}
function medxVisibleNavigation(): array {
    static $visible=null;
    if ($visible!==null) return $visible;
    $root=dirname(__DIR__);$visible=[];
    foreach(medxNavigation() as $group=>$items){
        foreach($items as $item)if(is_file($root.'/'.$item[2]) && medxCanSeeNavigation($item[3]))$visible[$group][]=$item;
    }
    return $visible;
}
function medxNavigationActive(string $route): bool {
    $current=str_replace('\\','/',$_SERVER['SCRIPT_NAME']??'');
    $current='/'.ltrim($current,'/');
    if(substr($current,-strlen('/'.$route))==='/'.$route)return true;
    // A listed exact route must not also highlight a parent group.
    foreach(medxNavigation() as $items)foreach($items as $item)
        if(substr($current,-strlen('/'.$item[2]))==='/'.$item[2])return false;
    $groups=[
        'modules/claims/index.php'=>['/modules/claims/'],
        'modules/patients/index.php'=>['/modules/patients/','/modules/documents/','/modules/enterprise/journey.php'],
        'dashboards/index.php'=>['/modules/enterprise/queue.php'],
        'modules/insurance/index.php'=>['/modules/insurance/'],
        'modules/authorizations/index.php'=>['/modules/authorizations/'],
        'modules/referrals/index.php'=>['/modules/referrals/'],
        'modules/patient-notes/index.php'=>['/modules/patient-notes/'],
        'modules/charges/index.php'=>['/modules/charges/'],
        'modules/coding/index.php'=>['/modules/coding/'],
        'modules/payments/index.php'=>['/modules/payments/'],
        'modules/hcfa/index.php'=>['/modules/hcfa/'],
        'modules/denials/index.php'=>['/modules/denials/'],
        'modules/ar/index.php'=>['/modules/ar/'],
        'modules/analytics/index.php'=>['/modules/analytics/','/modules/assistant/'],
        'modules/workstation/buckets.php'=>['/modules/workstation/'],
        'modules/practices/index.php'=>['/modules/practices/'],
        'modules/providers/index.php'=>['/modules/providers/'],
        'modules/employees/index.php'=>['/modules/employees/'],
        'modules/audit/index.php'=>['/modules/audit/'],
        'modules/settings/index.php'=>['/modules/settings/'],
        'modules/notifications/index.php'=>['/modules/notifications/']
    ];
    foreach($groups[$route]??[] as $prefix)if(strpos($current,$prefix)!==false)return true;
    return false;
}
