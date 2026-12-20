<?php

declare(strict_types=1);

require_once __DIR__
    . '/../../config/patient-account-functions.php';

$accountId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

$accountPatient = paPatient((int) $accountId);

header('Cache-Control: no-store, private');

$accountTabs = paTabs();

$accountTab = is_string($_GET['tab'] ?? null)
    ? $_GET['tab']
    : 'overview';

if (!isset($accountTabs[$accountTab])) {

    http_response_code(403);
    exit('Access denied.');
}

$accountName = trim(
    $accountPatient['first_name'] . ' ' .
    ($accountPatient['middle_name'] ?? '') . ' ' .
    $accountPatient['last_name']
);

$accountInitials = strtoupper(
    substr($accountPatient['first_name'], 0, 1) .
    substr($accountPatient['last_name'], 0, 1)
);

$accountInsurance = paInsurance($accountPatient);

$accountPrimary = null;

foreach ($accountInsurance as $policy) {

    if (
        $policy['insurance_priority'] === 'primary' &&
        $policy['status'] === 'active'
    ) {
        $accountPrimary = $policy;
        break;
    }
}

$accountDocuments = [];
$accountAuth = [];
$accountReferrals = [];
$accountClaims = [];
$accountNotes = [];
$accountTimeline = [];

$accountFinancial = hasPermission('claims.view')
    ? paFinancialSummary($accountPatient)
    : null;

if (in_array(
    $accountTab,
    ['overview', 'documents', 'insurance', 'medical-records'],
    true
)) {

    $accountDocuments = paDocuments(
        $accountPatient,
        $accountTab === 'medical-records'
    );
}

if (
    hasPermission('authorizations.view') &&
    in_array(
        $accountTab,
        ['overview', 'authorizations'],
        true
    )
) {
    $accountAuth = paAuthorizations($accountPatient);
}

if (
    hasPermission('referrals.view') &&
    in_array(
        $accountTab,
        ['overview', 'referrals'],
        true
    )
) {
    $accountReferrals = paReferrals($accountPatient);
}

if ($accountTab === 'billing') {
    $accountClaims = paClaims($accountPatient);
}

if ($accountTab === 'notes') {
    $accountNotes = paNotes($accountPatient);
}

if ($accountTab === 'timeline') {
    $accountTimeline = paTimeline($accountPatient);
}

$accountPractice = paQuery(
    "SELECT timezone FROM practices
     WHERE organization_id = ?
     AND id = ?",
    [
        $accountPatient['organization_id'],
        $accountPatient['practice_id']
    ]
)->fetch();

try {

    $accountZone = new DateTimeZone(
        $accountPractice['timezone']
        ?? 'America/New_York'
    );

} catch (Throwable $ex) {

    $accountZone = new DateTimeZone(
        'America/New_York'
    );
}

$accountToday = new DateTimeImmutable(
    'today',
    $accountZone
);

$accountAge = (new DateTimeImmutable(
    $accountPatient['date_of_birth'],
    $accountZone
))->diff($accountToday)->y;

function paViewDateTime($value): string
{
    global $accountZone;

    if (!$value) {
        return '—';
    }

    return (new DateTimeImmutable(
        $value,
        new DateTimeZone('UTC')
    ))->setTimezone($accountZone)
      ->format('m/d/Y h:i A');
}

function paViewStatus($status): void
{
    $status = (string) $status;

    $color = match ($status) {

        'active',
        'approved',
        'paid',
        'verified',
        'accepted' => 'green',

        'pending',
        'partially_approved',
        'partially_paid',
        'needs_review' => 'amber',

        'denied',
        'expired',
        'rejected',
        'inactive',
        'exhausted' => 'red',

        default => 'blue'
    };

    echo '<span class="pa-status pa-'
        . e($color) . '">'
        . e(paLabel($status))
        . '</span>';
}

function paEmpty(
    string $icon,
    string $title,
    string $message
): void {
    ?>
    <div class="pa-empty">
        <div class="pa-empty-icon">
            <i data-lucide="<?= e($icon) ?>"></i>
        </div>
        <h3><?= e($title) ?></h3>
        <p><?= e($message) ?></p>
    </div>
    <?php
}

function paTabUrl(string $tab): string
{
    global $accountId;

    return 'view.php?id=' . (int) $accountId
        . '&tab=' . urlencode($tab);
}

function paDocumentTable(array $documents): void
{
    if (!$documents) {

        paEmpty(
            'folder-open',
            'No Documents Available',
            'Uploaded documents will appear here.'
        );

        return;
    }
    ?>

    <div class="pa-table-wrap">

        <table class="pa-table">

            <thead>
                <tr>
                    <th>Document</th>
                    <th>Category</th>
                    <th>Date</th>
                    <th>Size</th>
                    <th>Verification</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

            <?php foreach ($documents as $doc): ?>

                <tr>

                    <td>
                        <div class="pa-file">

                            <div class="pa-file-icon">
                                <i data-lucide="file-text"></i>
                            </div>

                            <div>
                                <strong>
                                    <?= e($doc['document_title']) ?>
                                </strong>
                                <small>
                                    <?= e($doc['original_filename'] ?? '') ?>
                                </small>
                            </div>

                        </div>
                    </td>

                    <td>
                        <?= e($doc['category_name']) ?>
                    </td>

                    <td>
                        <?= e(usDate($doc['document_date'])) ?>
                    </td>

                    <td>
                        <?= e(paFileSize($doc['file_size'])) ?>
                    </td>

                    <td>
                        <?php paViewStatus(
                            $doc['verification_status']
                        ); ?>
                    </td>

                    <td>

                        <?php if (
                            $doc['version_number'] &&
                            is_file(
                                __DIR__
                                . '/../documents/view.php'
                            )
                        ): ?>

                            <a class="pa-button"
                               target="_blank"
                               rel="noopener noreferrer"
                               href="../documents/view.php?id=<?= (int) $doc['id'] ?>">
                                <i data-lucide="eye"></i>
                                View
                            </a>
                            <a class="pa-button" href="../documents/download.php?id=<?= (int)$doc['id'] ?>">Download</a>

                        <?php else: ?>

                            <span class="pa-muted">
                                Viewer pending
                            </span>

                        <?php endif; ?>

                    </td>

                </tr>

            <?php endforeach; ?>

            </tbody>

        </table>

    </div>

    <?php
}

$pageTitle = 'Patient Account 360°';

require __DIR__ . '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= e(BASE_URL) ?>assets/css/patient-account.css">

<div class="pa-workspace">

    <!-- Breadcrumb -->

    <div class="pa-breadcrumb">

        <a href="index.php">
            <i data-lucide="arrow-left"></i>
            Patients
        </a>

        <i data-lucide="chevron-right"></i>

        <span>Patient Account 360°</span>

    </div>

    <!-- Patient Header -->

    <section class="pa-hero">

        <div class="pa-hero-main">

            <div class="pa-avatar">
                <?= e($accountInitials) ?>
            </div>

            <div class="pa-patient-info">

                <span class="pa-eyebrow">
                    PATIENT ACCOUNT 360°
                </span>

                <h1><?= e($accountName) ?></h1>

                <div class="pa-patient-meta">

                    <span>
                        <i data-lucide="fingerprint"></i>
                        <?= e($accountPatient['patient_number']) ?>
                    </span>

                    <span>
                        <i data-lucide="calendar"></i>
                        <?= e(usDate(
                            $accountPatient['date_of_birth']
                        )) ?>
                    </span>

                    <span>
                        <?= (int) $accountAge ?> years
                    </span>

                    <span>
                        <?= e(paLabel(
                            $accountPatient['gender']
                        )) ?>
                    </span>

                </div>

                <div class="pa-patient-meta">

                    <span>
                        <i data-lucide="building-2"></i>
                        <?= e($accountPatient['practice_name']) ?>
                    </span>

                    <?php paViewStatus(
                        $accountPatient['status']
                    ); ?>

                </div>

            </div>

            <div class="pa-hero-actions">
                <?php if(hasPermission('portal.records')): ?>
                    <a class="pa-button" href="<?= BASE_URL ?>modules/portal/releases.php?practice_id=<?= (int)$accountPatient['practice_id'] ?>&amp;patient_id=<?= (int)$accountId ?>"><i data-lucide="file-check"></i> Release Patient Records</a>
                <?php endif; ?>
                <a class="pa-button" href="<?= BASE_URL ?>modules/enterprise/journey.php?id=<?= (int)$accountId ?>"><i data-lucide="route"></i> Patient Journey</a>
                    <?php if(hasPermission('clinical.view')): ?>
                    <a class="pa-button" href="<?= BASE_URL ?>modules/advanced/chart.php?practice_id=<?= (int)$accountPatient['practice_id'] ?>&amp;patient_id=<?= (int)$accountId ?>"><i data-lucide="notebook-pen"></i> Clinical Chart</a>
                <?php endif; ?>
                <?php if(hasPermission('statements.view')): ?>
                    <a class="pa-button" href="<?= BASE_URL ?>modules/advanced/statements.php?practice_id=<?= (int)$accountPatient['practice_id'] ?>&amp;patient_id=<?= (int)$accountId ?>"><i data-lucide="receipt"></i> Statements</a>
                <?php endif; ?>


                <?php if (hasPermission('appointments.view')): ?>
                    <a class="pa-button" href="<?= BASE_URL ?>modules/operations/schedule.php?practice_id=<?= (int)$accountPatient['practice_id'] ?>&amp;patient_id=<?= (int)$accountId ?>">
                        <i data-lucide="calendar-days"></i> Appointments
                    </a>
                <?php endif; ?>
                <?php if (hasPermission('visits.view')): ?>
                    <a class="pa-button" href="<?= BASE_URL ?>modules/operations/visits.php?practice_id=<?= (int)$accountPatient['practice_id'] ?>&amp;patient_id=<?= (int)$accountId ?>">
                        <i data-lucide="clipboard-list"></i> Encounters
                    </a>
                <?php endif; ?>


                <?php if (
                    hasPermission('patients.manage')
                ): ?>

                    <a class="pa-button pa-primary"
                       href="edit.php?id=<?= (int) $accountId ?>">

                        <i data-lucide="square-pen"></i>
                        Edit Patient

                    </a>

                <?php endif; ?>

                <a class="pa-button"
                   href="index.php">

                    <i data-lucide="users"></i>
                    Patient List

                </a>

            </div>

        </div>

        <div class="pa-hero-footer">

            <i data-lucide="shield-check"></i>

            Test mode workspace.
            Authorized access only.

        </div>

    </section>

    <!-- Quick Information -->

    <section class="pa-metrics">

        <article class="pa-metric">

            <div class="pa-metric-icon pa-teal-icon">
                <i data-lucide="credit-card"></i>
            </div>

            <div>
                <small>Primary Insurance</small>

                <strong>
                    <?= e(
                        $accountPrimary['payer_name']
                        ?? 'Not Available'
                    ) ?>
                </strong>

                <span>
                    <?= e(
                        $accountPrimary['plan_name']
                        ?? 'No active primary policy'
                    ) ?>
                </span>
            </div>

        </article>

        <article class="pa-metric">

            <div class="pa-metric-icon pa-blue-icon">
                <i data-lucide="shield-check"></i>
            </div>

            <div>
                <small>Last Eligibility Result</small>

                <strong>
                    <?= e(paLabel(
                        $accountPrimary['eligibility_status']
                        ?? 'not_verified'
                    )) ?>
                </strong>

                <span>
                    <?= e(paViewDateTime(
                        $accountPrimary['eligibility_checked_at']
                        ?? null
                    )) ?>
                </span>
            </div>

        </article>

        <?php if ($accountFinancial !== null): ?>

            <article class="pa-metric">

                <div class="pa-metric-icon pa-purple-icon">
                    <i data-lucide="file-text"></i>
                </div>

                <div>
                    <small>Processed Claims</small>

                    <strong>
                        <?= (int) $accountFinancial['total_claims'] ?>
                    </strong>

                    <span>Submitted and adjudicated</span>
                </div>

            </article>

            <article class="pa-metric">

                <div class="pa-metric-icon pa-amber-icon">
                    <i data-lucide="wallet"></i>
                </div>

                <div>
                    <small>Outstanding AR</small>

                    <strong class="pa-money">
                        <?= e(paMoney(
                            $accountFinancial['balance']
                        )) ?>
                    </strong>

                    <span>Insurance and patient balances</span>
                </div>

            </article>

        <?php endif; ?>

    </section>

    <!-- Navigation Tabs -->

    <nav class="pa-tabs"
         aria-label="Patient account navigation">

        <?php foreach ($accountTabs as $key => $item): ?>

            <a href="<?= e(paTabUrl($key)) ?>"
               class="<?= $accountTab === $key
                   ? 'pa-tab pa-tab-active'
                   : 'pa-tab' ?>"
               <?= $accountTab === $key
                   ? 'aria-current="page"'
                   : '' ?>>

                <i data-lucide="<?= e($item[1]) ?>"></i>

                <?= e($item[0]) ?>

            </a>

        <?php endforeach; ?>

    </nav>

    <!-- Overview -->

    <?php if ($accountTab === 'overview'): ?>

        <div class="pa-overview-grid">

            <section class="pa-panel">

                <div class="pa-panel-heading">

                    <div>
                        <h2>Patient Demographics</h2>
                        <p>Personal and contact information</p>
                    </div>

                    <i data-lucide="contact"></i>

                </div>

                <div class="pa-detail-grid">

                    <?php

                    $details = [
                        'Full Name' => $accountName,
                        'Patient Number' =>
                            $accountPatient['patient_number'],
                        'Date of Birth' =>
                            usDate($accountPatient['date_of_birth']),
                        'Gender' =>
                            paLabel($accountPatient['gender']),
                        'Phone' =>
                            $accountPatient['phone'],
                        'Email' =>
                            $accountPatient['email'],
                        'Address' =>
                            $accountPatient['address'],
                        'City' =>
                            $accountPatient['city'],
                        'State' =>
                            $accountPatient['state'],
                        'ZIP Code' =>
                            $accountPatient['zip_code'],
                        'Country' => 'United States',
                        'Practice' =>
                            $accountPatient['practice_name']
                    ];

                    foreach ($details as $label => $value):
                    ?>

                        <div class="pa-detail">
                            <small><?= e($label) ?></small>
                            <strong>
                                <?= e($value ?: '—') ?>
                            </strong>
                        </div>

                    <?php endforeach; ?>

                </div>

            </section>

            <section class="pa-panel">

                <div class="pa-panel-heading">

                    <div>
                        <h2>Account Workspace</h2>
                        <p>Patient records at a glance</p>
                    </div>

                    <i data-lucide="layers"></i>

                </div>

                <div class="pa-quick-list">

                    <?php

                    $quickItems = [
                        [
                            'insurance',
                            'credit-card',
                            'Insurance Policies',
                            count($accountInsurance)
                        ],
                        [
                            'documents',
                            'folder-open',
                            'Available Documents',
                            count($accountDocuments)
                        ],
                        [
                            'medical-records',
                            'clipboard-list',
                            'Medical Records',
                            count(array_filter(
                                $accountDocuments,
                                fn($d) => in_array(
                                    $d['category_slug'],
                                    paClinicalCategories(),
                                    true
                                )
                            ))
                        ],
                        [
                            'authorizations',
                            'shield-check',
                            'Prior Authorizations',
                            count($accountAuth)
                        ],
                        [
                            'referrals',
                            'file-check',
                            'Patient Referrals',
                            count($accountReferrals)
                        ]
                    ];

                    foreach ($quickItems as $item):

                        if (!isset(
                            $accountTabs[$item[0]]
                        )) {
                            continue;
                        }
                    ?>

                        <a class="pa-quick-item"
                           href="<?= e(paTabUrl($item[0])) ?>">

                            <div class="pa-file-icon">
                                <i data-lucide="<?= e($item[1]) ?>"></i>
                            </div>

                            <strong><?= e($item[2]) ?></strong>

                            <span class="pa-count">
                                <?= (int) $item[3] ?>
                            </span>

                            <i data-lucide="chevron-right"></i>

                        </a>

                    <?php endforeach; ?>

                </div>

            </section>

        </div>

    <!-- Insurance -->

    <?php elseif ($accountTab === 'insurance'): ?>

        <section class="pa-panel">

            <div class="pa-panel-heading">

                <div>
                    <h2>Insurance Coverage</h2>
                    <p>Policies and insurance card attachments</p>
                </div>

                <?php if (
                    hasPermission('insurance.manage')
                ): ?>

                    <a class="pa-button"
                       href="../insurance/index.php">

                        <i data-lucide="credit-card"></i>
                        Manage Insurance

                    </a>

                <?php endif; ?>

            </div>

            <?php if (!$accountInsurance): ?>

                <?php paEmpty(
                    'credit-card',
                    'No Insurance Policies',
                    'No insurance coverage has been recorded.'
                ); ?>

            <?php endif; ?>

            <?php foreach (
                $accountInsurance as $policy
            ): ?>

                <article class="pa-insurance-card">

                    <div class="pa-insurance-heading">

                        <div class="pa-file-icon">
                            <i data-lucide="credit-card"></i>
                        </div>

                        <div>
                            <small>
                                <?= e(paLabel(
                                    $policy['insurance_priority']
                                )) ?> Insurance
                            </small>

                            <h3><?= e($policy['payer_name']) ?></h3>

                            <p><?= e($policy['plan_name']) ?></p>
                        </div>

                        <?php paViewStatus($policy['status']); ?>

                    </div>

                    <div class="pa-detail-grid">

                        <?php

                        $insuranceDetails = [
                            'Member ID' => $policy['member_id'],
                            'Group Number' => $policy['group_number'],
                            'Effective Date' =>
                                usDate($policy['effective_date']),
                            'Termination Date' =>
                                usDate($policy['termination_date']),
                            'Copay' =>
                                paMoney($policy['copay']),
                            'Deductible' =>
                                paMoney($policy['deductible']),
                            'Coinsurance' =>
                                $policy['coinsurance'] . '%',
                            'Last Eligibility Result' =>
                                paLabel($policy['eligibility_status'])
                        ];

                        foreach (
                            $insuranceDetails as $label => $value
                        ):
                        ?>

                            <div class="pa-detail">

                                <small><?= e($label) ?></small>

                                <strong>
                                    <?= e($value ?: '—') ?>
                                </strong>

                            </div>

                        <?php endforeach; ?>

                    </div>

                    <?php if (
                        paCanViewDocument('insurance_card')
                    ): ?>

                        <div class="pa-card-grid">

                            <?php foreach (
                                ['front', 'back'] as $side
                            ):

                                $cardDocument = null;

                                foreach (
                                    $accountDocuments as $doc
                                ) {

                                    if (
                                        $doc['category_slug']
                                            === 'insurance_card' &&
                                        $doc['card_side'] === $side &&
                                        (int) $doc['insurance_id']
                                            === (int) $policy['id']
                                    ) {
                                        $cardDocument = $doc;
                                        break;
                                    }
                                }
                            ?>

                                <div class="pa-card-placeholder">

                                    <i data-lucide="credit-card"></i>

                                    <h3>
                                        Insurance Card
                                        <?= e(ucfirst($side)) ?>
                                    </h3>

                                    <?php if ($cardDocument): ?>

                                        <p>
                                            <?= e(
                                                $cardDocument['document_title']
                                            ) ?>
                                        </p>

                                        <?php if (is_file(
                                            __DIR__
                                            . '/../documents/view.php'
                                        )): ?>

                                            <a class="pa-button"
                                               target="_blank"
                                               rel="noopener noreferrer"
                                               href="../documents/view.php?id=<?= (int) $cardDocument['id'] ?>">

                                                View Card

                                            </a>

                                        <?php endif; ?>

                                    <?php else: ?>

                                        <p>No card uploaded</p>

                                        <?php if (
                                            hasPermission('documents.manage') &&
                                            is_file(
                                                __DIR__
                                                . '/../documents/upload.php'
                                            )
                                        ): ?>

                                            <a class="pa-button"
                                               href="../documents/upload.php?patient_id=<?= (int) $accountId ?>&insurance_id=<?= (int) $policy['id'] ?>&category=insurance_card&side=<?= e($side) ?>">

                                                <i data-lucide="upload"></i>
                                                Upload Card

                                            </a>

                                        <?php endif; ?>

                                    <?php endif; ?>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                </article>

            <?php endforeach; ?>

        </section>

    <!-- Documents and Medical Records -->

    <?php elseif (
        in_array(
            $accountTab,
            ['documents', 'medical-records'],
            true
        )
    ): ?>

        <section class="pa-panel">

            <div class="pa-panel-heading">

                <div>

                    <h2>
                        <?= $accountTab === 'medical-records'
                            ? 'Medical Records'
                            : 'Patient Document Center' ?>
                    </h2>

                    <p>Secure patient document repository</p>

                </div>

                <?php

                $uploadPermission =
                    $accountTab === 'medical-records'
                    ? 'medical_records.manage'
                    : 'documents.manage';

                ?>

                <?php if (
                    hasPermission($uploadPermission) &&
                    is_file(
                        __DIR__
                        . '/../documents/upload.php'
                    )
                ): ?>

                    <a class="pa-button pa-primary"
                       href="../documents/upload.php?patient_id=<?= (int) $accountId ?>&category=<?= $accountTab === 'medical-records'
                           ? 'medical_records'
                           : 'other' ?>">

                        <i data-lucide="upload"></i>
                        <?= $accountTab === 'medical-records' ? 'Add Medical Record' : 'Add Document' ?>

                    </a>

                <?php endif; ?>

            </div>

            <?php paDocumentTable($accountDocuments); ?>

        </section>

    <!-- Authorization -->

    <?php elseif ($accountTab === 'authorizations'): ?>

        <section class="pa-panel">

            <div class="pa-panel-heading">

                <div>
                    <h2>Prior Authorizations</h2>
                    <p>Approval, validity and utilization tracking</p>
                </div>

                <?php if (
                    hasPermission('authorizations.manage') &&
                    is_file(
                        __DIR__
                        . '/../authorizations/create.php'
                    )
                ): ?>

                    <a class="pa-button pa-primary"
                       href="../authorizations/create.php?patient_id=<?= (int) $accountId ?>">

                        <i data-lucide="plus"></i>
                        New Authorization

                    </a>

                <?php endif; ?>

            </div>

            <?php if (!$accountAuth): ?>

                <?php paEmpty(
                    'shield-check',
                    'No Authorizations',
                    'Prior authorization records will appear here.'
                ); ?>

            <?php else: ?>

                <div class="pa-table-wrap">

                    <table class="pa-table">

                        <thead>
                            <tr>
                                <th>Authorization</th>
                                <th>Payer</th>
                                <th>Effective</th>
                                <th>Expiration</th>
                                <th>Approved Visits</th>
                                <th>Used Visits</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($accountAuth as $a): ?>

                            <tr>

                                <td>
                                    <strong>
                                        <?= e(
                                            $a['authorization_number']
                                            ?: $a['authorization_reference']
                                        ) ?>
                                    </strong>
                                </td>

                                <td><?= e($a['payer_name']) ?></td>

                                <td><?= e(usDate($a['effective_date'])) ?></td>

                                <td><?= e(usDate($a['expiration_date'])) ?></td>

                                <td><?= e($a['approved_visits'] ?? '—') ?></td>

                                <td><?= (int) $a['used_visits'] ?></td>

                                <td><?php paViewStatus($a['status']); ?></td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>

    <!-- Referrals -->

    <?php elseif ($accountTab === 'referrals'): ?>

        <section class="pa-panel">

            <div class="pa-panel-heading">

                <div>
                    <h2>Patient Referrals</h2>
                    <p>Referring and receiving provider records</p>
                </div>

                <?php if (
                    hasPermission('referrals.manage') &&
                    is_file(
                        __DIR__ . '/../referrals/create.php'
                    )
                ): ?>

                    <a class="pa-button pa-primary"
                       href="../referrals/create.php?patient_id=<?= (int) $accountId ?>">

                        <i data-lucide="plus"></i>
                        New Referral

                    </a>

                <?php endif; ?>

            </div>

            <?php if (!$accountReferrals): ?>

                <?php paEmpty(
                    'file-check',
                    'No Referral Records',
                    'Specialist referrals will appear here.'
                ); ?>

            <?php else: ?>

                <div class="pa-table-wrap">

                    <table class="pa-table">

                        <thead>
                            <tr>
                                <th>Referral</th>
                                <th>Referred By</th>
                                <th>Referred To</th>
                                <th>Specialty</th>
                                <th>Expiration</th>
                                <th>Visits Used</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($accountReferrals as $r): ?>

                            <tr>

                                <td>
                                    <?= e(
                                        $r['referral_number']
                                        ?: $r['referral_reference']
                                    ) ?>
                                </td>

                                <td><?= e($r['referring_provider_name']) ?></td>

                                <td><?= e($r['receiving_provider_name']) ?></td>

                                <td><?= e($r['specialty']) ?></td>

                                <td><?= e(usDate($r['expiration_date'])) ?></td>

                                <td>
                                    <?= (int) $r['used_visits'] ?>
                                    /
                                    <?= e($r['authorized_visits'] ?? '—') ?>
                                </td>

                                <td><?php paViewStatus($r['status']); ?></td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>

    <!-- Billing -->

    <?php elseif ($accountTab === 'billing'): ?>

        <div class="pa-financial-grid">

            <?php

            $financialCards = [
                ['Total Billed', 'billed', 'blue'],
                ['Total Collected', 'paid', 'green'],
                ['Adjustments', 'adjustments', 'purple'],
                ['Outstanding AR', 'balance', 'amber']
            ];

            foreach ($financialCards as $card):
            ?>

                <article class="pa-financial-card">

                    <small><?= e($card[0]) ?></small>

                    <strong class="pa-text-<?= e($card[2]) ?>">
                        <?= e(paMoney(
                            $accountFinancial[$card[1]]
                        )) ?>
                    </strong>

                </article>

            <?php endforeach; ?>

        </div>

        <section class="pa-panel">

            <div class="pa-panel-heading">

                <div>
                    <h2>Patient Claim History</h2>
                    <p>All claim statuses, including drafts</p>
                </div>

                <i data-lucide="wallet"></i>

            </div>

            <?php if (!$accountClaims): ?>

                <?php paEmpty(
                    'wallet',
                    'No Claims Available',
                    'Patient billing history will appear here.'
                ); ?>

            <?php else: ?>

                <div class="pa-table-wrap">

                    <table class="pa-table">

                        <thead>
                            <tr>
                                <th>Claim Number</th>
                                <th>Service Date</th>
                                <th>Provider</th>
                                <th>Billed</th>
                                <th>Paid</th>
                                <th>Adjustment</th>
                                <th>Balance</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($accountClaims as $c): ?>

                            <tr>

                                <td>
                                    <a class="pa-link"
                                       href="../claims/view.php?id=<?= (int) $c['id'] ?>">

                                        <?= e($c['claim_number']) ?>

                                    </a>
                                </td>

                                <td><?= e(usDate($c['service_date'])) ?></td>

                                <td><?= e($c['provider_name']) ?></td>

                                <td><?= e(paMoney($c['total_billed'])) ?></td>

                                <td><?= e(paMoney($c['total_paid'])) ?></td>

                                <td><?= e(paMoney($c['total_adjustment'])) ?></td>

                                <td><?= e(paMoney($c['outstanding_balance'])) ?></td>

                                <td><?php paViewStatus($c['status']); ?></td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>

    <!-- Notes -->

    <?php elseif ($accountTab === 'notes'): ?>

        <section class="pa-panel">

            <div class="pa-panel-heading">

                <div>
                    <h2>Patient Account Notes</h2>
                    <p>Internal billing and follow-up communication</p>
                </div>

                <?php if (
                    hasPermission('patient_notes.manage') &&
                    is_file(
                        __DIR__
                        . '/../patient-notes/create.php'
                    )
                ): ?>

                    <a class="pa-button pa-primary"
                       href="../patient-notes/create.php?patient_id=<?= (int) $accountId ?>">

                        <i data-lucide="plus"></i>
                        Add Note

                    </a>

                <?php endif; ?>

            </div>

            <?php if (!$accountNotes): ?>

                <?php paEmpty(
                    'notebook-pen',
                    'No Account Notes',
                    'Internal patient notes will appear here.'
                ); ?>

            <?php else: ?>

                <div class="pa-notes-list">

                    <?php foreach ($accountNotes as $note): ?>

                        <article class="pa-note">

                            <div class="pa-note-heading">

                                <strong>

                                    <?php if ($note['is_pinned']): ?>
                                        <i data-lucide="pin"></i>
                                    <?php endif; ?>

                                    <?= e($note['note_title']) ?>

                                </strong>

                                <?php paViewStatus($note['priority']); ?>

                            </div>

                            <p>
                                <?= nl2br(e($note['note_content'])) ?>
                            </p>

                            <small>
                                <?= e($note['author_name']) ?>
                                ·
                                <?= e(paViewDateTime(
                                    $note['created_at']
                                )) ?>
                            </small>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>

    <!-- Timeline -->

    <?php elseif ($accountTab === 'timeline'): ?>

        <section class="pa-panel">

            <div class="pa-panel-heading">

                <div>
                    <h2>Patient Activity Timeline</h2>
                    <p>Patient account events and activity history</p>
                </div>

                <i data-lucide="history"></i>

            </div>

            <?php if (!$accountTimeline): ?>

                <?php paEmpty(
                    'history',
                    'No Timeline Events',
                    'New patient account activity will appear here.'
                ); ?>

            <?php else: ?>

                <div class="pa-timeline">

                    <?php foreach ($accountTimeline as $event): ?>

                        <article class="pa-timeline-item">

                            <div class="pa-timeline-icon">
                                <i data-lucide="activity"></i>
                            </div>

                            <div class="pa-timeline-content">

                                <small>
                                    <?= e(paViewDateTime(
                                        $event['created_at']
                                    )) ?>
                                </small>

                                <h3>
                                    <?= e($event['activity_title']) ?>
                                </h3>

                                <p>
                                    <?= e(
                                        $event['activity_description']
                                    ) ?>
                                </p>

                                <span>
                                    <?= e(
                                        $event['employee_name']
                                        ?? 'System'
                                    ) ?>
                                </span>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>

    <?php endif; ?>

    <div class="pa-footer">

        <i data-lucide="lock-keyhole"></i>

        MEDX SOFT · Patient Account 360°
        · Revenue Cycle Management

    </div>

</div>

<?php

require __DIR__ . '/../../includes/footer.php';