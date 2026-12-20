<?php

require_once __DIR__ .
    '/../../config/security-functions.php';

requirePermission('settings.manage');

$healthDatabase = false;

$healthLatency = 0;

try {

    $healthStart = microtime(true);

    $healthDatabase =
        (int)securityQuery("SELECT 1")->fetchColumn() === 1;

    $healthLatency = round(
        (microtime(true) - $healthStart) * 1000,
        2
    );

} catch (Throwable $exception) {

    error_log($exception->getMessage());
}

$healthTables = [
    'users',
    'organizations',
    'practices',
    'patients',
    'patient_insurances',
    'eligibility_checks',
    'medical_codes',
    'charges',
    'claims',
    'payments',
    'denials',
    'activity_logs',
    'organization_settings',
    'system_notifications',
    'notification_reads',
    'password_change_logs',
    'medx_facilities',
    'medx_appointments',
    'medx_visits',
    'medx_tasks',
    'medx_visit_intake',
    'medx_chart_notes',
    'medx_chart_items',
    'medx_clinical_orders',
    'medx_medication_records',
    'medx_immunizations',
    'medx_telehealth_sessions',
    'medx_statements',
    'medx_portal_accounts',
    'medx_portal_requests',
    'medx_portal_login_limits',
    'medx_integration_jobs',
    'medx_portal_slots',
    'medx_portal_booking_events',
    'medx_portal_record_releases',
    'medx_portal_access_requests',
    'medx_provider_availability',
    'medx_provider_schedule_exceptions',
    'medx_provider_accounts'
];

$healthExistingTables = [];

if ($healthDatabase) {

    $healthExistingTables = securityQuery("
        SELECT TABLE_NAME
        FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
    ")->fetchAll(PDO::FETCH_COLUMN);
}

$healthMissing = array_diff(
    $healthTables,
    $healthExistingTables
);


$healthPrivatePath=getenv('MEDX_DOCUMENT_PATH') ?: (PHP_OS_FAMILY==='Windows'?'C:/xampp/medx-private/patient-documents':dirname(__DIR__,3).'/medx-private/patient-documents');
$healthPrivateResolved=realpath($healthPrivatePath);
$healthWebroot=realpath($_SERVER['DOCUMENT_ROOT']??'')?:realpath(dirname(__DIR__,2));
$healthOutside=false;
if($healthPrivateResolved&&$healthWebroot){
    $healthPathNorm=str_replace('\\','/',$healthPrivateResolved);
    $healthWebNorm=rtrim(str_replace('\\','/',$healthWebroot),'/');
    if(PHP_OS_FAMILY==='Windows'){$healthPathNorm=strtolower($healthPathNorm);$healthWebNorm=strtolower($healthWebNorm);}
    $healthOutside=$healthPathNorm!==$healthWebNorm&&!str_starts_with($healthPathNorm,$healthWebNorm.'/');
}
$healthHttps=medxHttps();
$healthReleaseChecks=[
    ['Required schema', !$healthMissing, !$healthMissing?'Listed database tables exist.':'Open Database Upgrade Center to inspect and apply missing core and portal upgrades.'],
    ['Local frontend assets', is_file(dirname(__DIR__,2).'/assets/vendor/lucide-local.js')&&is_file(dirname(__DIR__,2).'/assets/css/enterprise.css'), 'Enterprise UI and local icon files.'],
    ['Required PHP extensions', extension_loaded('pdo_mysql')&&extension_loaded('mbstring')&&extension_loaded('fileinfo'), 'PDO MySQL, MBString, Fileinfo.'],
    ['Private document storage', $healthOutside&&is_writable($healthPrivateResolved), 'Directory must exist, be writable, and reside outside the web root.'],
    ['Remote training portal', medxPortalRemoteEnabled()&&medxPublicHostMatches()&&$healthHttps, medxPortalRemoteEnabled()?'Remote opt-in set; configured HTTPS host must match.':'Disabled by default; only synthetic staging may enable it.'],
    ['HTTPS connection', $healthHttps, $healthHttps?'Direct HTTPS detected.':'HTTP is acceptable only for local synthetic-data development.'],
    ['Dedicated database account', strtolower(getenv('MEDX_DB_USER')?:'root')!=='root' && (getenv('MEDX_DB_PASSWORD')?:'')!=='', 'Set dedicated credentials through the runtime environment for hosted deployments.'],
];

$pageTitle = 'System Health';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/security.css">

<div class="sec-hero">

    <div>

        <span class="sec-eyebrow">
            APPLICATION MONITORING
        </span>

        <h1>System Health</h1>

        <p>
            Review application runtime and
            database availability.
        </p>

    </div>

    <div><a href="upgrades.php" class="primary-btn">Database Upgrade Center</a> <a href="health.php" class="primary-btn">

        <i data-lucide="refresh-cw"></i>

        Refresh Status

    </a></div>

</div>

<div class="sec-stats">

    <article class="sec-stat">

        <i data-lucide="database"></i>

        <span>Database Connection</span>

        <h2><?= $healthDatabase ? 'Online' : 'Offline' ?></h2>

    </article>

    <article class="sec-stat">

        <i data-lucide="activity"></i>

        <span>Database Query Time</span>

        <h2>
            <?= $healthDatabase
                ? e((string)$healthLatency) . ' ms'
                : 'Unavailable' ?>
        </h2>

    </article>

    <article class="sec-stat">

        <i data-lucide="layers"></i>

        <span>Required Tables Available</span>

        <h2>

            <?= count($healthTables) - count($healthMissing) ?>

            / <?= count($healthTables) ?>

        </h2>

    </article>

</div>

<section class="sec-panel">
    <h2>Enterprise Release Checks</h2>
    <p>Runtime indicators only. Passing these checks does not demonstrate security compliance, production readiness, or external connectivity.</p>
    <div class="ent-table-wrap">
    <table class="ent-table"><thead><tr><th scope="col">Check</th><th scope="col">Status</th><th scope="col">Details</th></tr></thead><tbody>
    <?php foreach($healthReleaseChecks as [$label,$pass,$message]):?><tr><td><?=e($label)?></td><td><span class="ent-row-status"><?= $pass?'Detected':'Review needed' ?></span></td><td><?=e($message)?></td></tr><?php endforeach;?>
    <tr><td>Live payer, pharmacy, lab and video connections</td><td><span class="ent-row-status">Not connected</span></td><td>All existing claim and external integration workflows remain local/test simulations.</td></tr>
    <tr><td>Clinical safety / legal signing / certification</td><td><span class="ent-row-status">Not validated</span></td><td>Training records only. Independent clinical, security and compliance assessment required.</td></tr>
    </tbody></table></div>
</section>

<section class="sec-panel">

    <h2>Application Environment</h2>

    <div class="sec-details">

        <?php foreach ([
            'PHP Version' => PHP_VERSION,
            'PHP Memory Limit' => ini_get('memory_limit'),
            'PDO MySQL' => extension_loaded('pdo_mysql')
                ? 'Available' : 'Missing',
            'MBString' => extension_loaded('mbstring')
                ? 'Available' : 'Missing',
            'HTTPS' => (
                !empty($_SERVER['HTTPS']) &&
                $_SERVER['HTTPS'] !== 'off'
            ) ? 'Enabled' : 'Not enabled',
            'Application Timezone' => date_default_timezone_get(),
            'Last Health Check' => gmdate('m/d/Y H:i:s') . ' UTC'
        ] as $healthLabel => $healthValue): ?>

            <div>

                <span><?= e($healthLabel) ?></span>

                <strong><?= e($healthValue) ?></strong>

            </div>

        <?php endforeach; ?>

    </div>

</section>

<section class="sec-panel">

    <h2>Core Database Table Status</h2>

    <div class="sec-control-grid">

        <?php foreach ($healthTables as $healthTable): ?>

            <?php
            $healthAvailable = in_array(
                $healthTable,
                $healthExistingTables,
                true
            );
            ?>

            <div class="sec-control">

                <i data-lucide="database"></i>

                <strong><?= e($healthTable) ?></strong>

                <span class="sec-status <?= $healthAvailable
                    ? 'success' : 'critical' ?>">

                    <?= $healthAvailable
                        ? 'Available' : 'Missing' ?>

                </span>

            </div>

        <?php endforeach; ?>

    </div>

</section>

<div class="sec-notice">

    This is a basic application health check.
    It does not verify backups, server uptime,
    database integrity or regulatory compliance.

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>