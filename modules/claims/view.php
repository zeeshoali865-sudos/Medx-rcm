<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/claim-functions.php';

requirePermission('claims.view');

$user = requireLogin();

$id = filter_var(
    $_GET['id'] ?? 0,
    FILTER_VALIDATE_INT
) ?: 0;

$claim = getClaim($id);

if (
    !$claim ||
    !canAccessPractice((int)$claim['practice_id'])
) {
    http_response_code(404);
    exit('Claim not found.');
}

$org = (int)$claim['organization_id'];

$patientId = (int)$claim['patient_id'];

$chargeId = (int)$claim['charge_id'];

$diagnoses = claimQuery("
    SELECT *
    FROM claim_diagnoses
    WHERE organization_id = ?
      AND claim_id = ?
    ORDER BY diagnosis_position
", [$org, $id])->fetchAll();

$lines = claimQuery("
    SELECT l.*,

        (
            SELECT GROUP_CONCAT(
                d.diagnosis_position
                ORDER BY d.diagnosis_position
            )
            FROM claim_line_diagnoses d
            WHERE d.organization_id =
                l.organization_id
              AND d.claim_id = l.claim_id
              AND d.claim_line_id = l.id
        ) AS pointers

    FROM claim_lines l

    WHERE l.organization_id = ?
      AND l.claim_id = ?

    ORDER BY l.line_number

", [$org, $id])->fetchAll();

$history = claimQuery("
    SELECT *
    FROM claim_status_history
    WHERE organization_id = ?
      AND claim_id = ?
    ORDER BY id DESC
", [$org, $id])->fetchAll();

$insurance = claimQuery("
    SELECT pi.*, py.payer_name

    FROM patient_insurances pi

    INNER JOIN payers py
        ON py.id = pi.payer_id
        AND py.organization_id =
            pi.organization_id

    WHERE pi.organization_id = ?
      AND pi.practice_id = ?
      AND pi.patient_id = ?
      AND pi.id = ?

", [
    $org,
    $claim['practice_id'],
    $patientId,
    $claim['insurance_id']
])->fetch() ?: [];

$statuses = claimStatuses();

$canEdit = hasPermission('claims.correct')
    && in_array(
        $claim['status'],
        ['draft', 'needs_review', 'ready'],
        true
    );

$tabs = [
    'details' => ['Claim Details', 'clipboard-list']
];

if (hasPermission('patients.view')) {

    $tabs['patient'] = [
        'Patient Information', 'user-round'
    ];

    $tabs['insurance'] = ['Insurance', 'shield-check'];
    if (hasPermission('authorizations.view')) $tabs['authorization'] = ['Authorization', 'shield-check'];
    if (hasPermission('referrals.view')) $tabs['referral'] = ['Referrals', 'file-check'];
}

if (
    hasPermission('patients.view') &&
    hasPermission('medical_records.view')
) {
    $tabs['records'] = [
        'Medical Records', 'folder-heart'
    ];
}

if (
    hasPermission('patients.view') &&
    hasPermission('documents.view')
) {
    $tabs['documents'] = [
        'Documents', 'folder-open'
    ];
}

if (
    hasPermission('patients.view') &&
    hasPermission('hcfa.view')
) {
    $tabs['hcfa'] = [
        'HCFA Form', 'file-text'
    ];
}

if (
    hasPermission('patients.view') &&
    hasPermission('patient_notes.view')
) {
    $tabs['notes'] = [
        'Notes', 'notebook-pen'
    ];
}

$tabs['validation'] = [
    'Validation & Submission', 'shield-check'
];

$tabs['history'] = [
    'Claim History', 'history'
];


// MEDX_ACTION_INTEGRATED

if (hasPermission('workstation.manage')) { $tabs['work'] = ['Claim Actions', 'list-checks']; }


// MEDX_EDITOR_INTEGRATED

if (hasPermission('claims.correct')) {

    $tabs['edit'] = [
        'Edit Claim',
        'square-pen'
    ];
}


// MEDX_RESUBMISSION_INTEGRATED

if (
    hasPermission('claims.correct') &&
    hasPermission('workstation.manage')
) {

    $tabs['resubmit'] = [
        'Resubmission',
        'refresh-cw'
    ];
}

$tab = $_GET['tab'] ?? 'details';




if (!is_string($tab) || !isset($tabs[$tab])) {
    $tab = 'details';
}

function cwAmount($amount): string
{
    return '$' . number_format(
        (float)$amount,
        2
    );
}

function cwValue($value): string
{
    return e(
        $value === null || $value === ''
            ? '—'
            : (string)$value
    );
}

function cwPointers($value): string
{
    $letters = [];

    foreach (
        explode(',', (string)$value)
        as $position
    ) {
        $number = (int)$position;

        if ($number >= 1 && $number <= 12) {
            $letters[] = chr(64 + $number);
        }
    }

    return implode(', ', $letters);
}

$pageTitle = 'Claim Workspace';

require __DIR__ .
    '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/claim-workspace.css">

<div class="clw-page">

    <header class="clw-header">

        <div>

            <a href="index.php"
               class="clw-back">

                <i data-lucide="arrow-left"></i>
                Back to Claims

            </a>

            <div class="clw-title">

                <h1>
                    <?= e($claim['claim_number']) ?>
                </h1>

                <span class="clw-status <?= e($claim['status']) ?>">

                    <?= e(
                        $statuses[$claim['status']]
                        ?? $claim['status']
                    ) ?>

                </span>

            </div>

            <p>
                Professional Claim · CMS-1500
                · Test Mode
            </p>

        </div>

        <div class="clw-actions">

            <?php if ($canEdit): ?>

                <a class="clw-button primary"
                   href="?id=<?= $id ?>&tab=edit">

                    <i data-lucide="square-pen"></i>

                    Edit / Correct Claim

                </a>

            <?php endif; ?>

            <a class="clw-button"
               href="?id=<?= $id ?>&tab=validation">

                <i data-lucide="shield-check"></i>

                Validate / Submit

            </a>

        </div>

    </header>

    <section class="clw-patient">

        <div class="clw-avatar">

            <i data-lucide="user-round"></i>

        </div>

        <div class="clw-patient-name">

            <h2>
                <?= e(
                    $claim['first_name'] . ' ' .
                    $claim['last_name']
                ) ?>
            </h2>

            <p>
                Account:
                <?= cwValue($claim['patient_number']) ?>
            </p>

        </div>

        <div class="clw-patient-field">

            <span>Date of Birth</span>

            <strong>
                <?= e(usDate($claim['date_of_birth'])) ?>
            </strong>

        </div>

        <div class="clw-patient-field">

            <span>Date of Service</span>

            <strong>
                <?= e(usDate($claim['service_date'])) ?>
            </strong>

        </div>

        <div class="clw-patient-field">

            <span>Insurance</span>

            <strong>
                <?= cwValue($claim['payer_name']) ?>
            </strong>

        </div>

        <div class="clw-patient-field">

            <span>Provider</span>

            <strong>
                <?= cwValue($claim['provider_name']) ?>
            </strong>

        </div>

    </section>

    <section class="clw-financial">

        <?php foreach ([
            ['Total Charges', 'total_billed', 'receipt'],
            ['Insurance / Patient Paid', 'total_paid', 'wallet'],
            ['Adjustments', 'total_adjustment', 'calculator'],
            ['Patient Responsibility', 'patient_responsibility', 'user-round'],
            ['Outstanding Balance', 'outstanding_balance', 'circle-dollar-sign']
        ] as $metric): ?>

            <div class="clw-metric">

                <div>

                    <span><?= e($metric[0]) ?></span>

                    <i data-lucide="<?= e($metric[2]) ?>"></i>

                </div>

                <strong>
                    <?= cwAmount($claim[$metric[1]]) ?>
                </strong>

            </div>

        <?php endforeach; ?>

    </section>

    
<!-- MEDX_QUICK_ACTIONS -->

<style>

.clw-quick-actions {
    display: grid;
    grid-template-columns:
        repeat(auto-fit, minmax(130px, 1fr));
    gap: 10px;
}

.clw-quick-action {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 10px;
    min-height: 85px;
    padding: 14px;
    background: #131f30;
    border: 1px solid #26364a;
    border-radius: 9px;
    color: #f1f5f9;
    text-decoration: none;
    font-size: 12px;
    transition: .2s;
}

.clw-quick-action svg {
    width: 23px;
    height: 23px;
    color: #2dd4bf;
}

.clw-quick-action:hover,
.clw-quick-action.active {
    background: #2dd4bf15;
    border-color: #2dd4bf;
    color: #2dd4bf;
}

</style>

<section class="clw-quick-actions">

    <?php foreach ([

        'edit' => [
            'Edit Claim',
            'square-pen'
        ],

        'records' => [
            'Medical Records',
            'folder-heart'
        ],

        'hcfa' => [
            'HCFA Form',
            'file-text'
        ],

        'documents' => [
            'Documents',
            'folder-open'
        ],

        'work' => [
            'Bucket & Notes',
            'layers'
        ],

        'resubmit' => [
            'Resubmission',
            'refresh-cw'
        ]

    ] as $quickKey => $quickItem): ?>

        <?php if (isset($tabs[$quickKey])): ?>

            <a class="clw-quick-action <?= $tab === $quickKey
                ? 'active' : '' ?>"

               href="?id=<?= $id ?>&tab=<?= e($quickKey) ?>">

                <i data-lucide="<?= e($quickItem[1]) ?>"></i>

                <?= e($quickItem[0]) ?>

            </a>

        <?php endif; ?>

    <?php endforeach; ?>

</section>

<nav class="clw-tabs">


        <?php foreach ($tabs as $key => $item): ?>

            <a href="?id=<?= $id ?>&tab=<?= e($key) ?>"

               class="<?= $tab === $key
                   ? 'active' : '' ?>">

                <i data-lucide="<?= e($item[1]) ?>"></i>

                <?= e($item[0]) ?>

            </a>

        <?php endforeach; ?>

    </nav>

    <?php if ($tab === 'details'): ?>

        <section class="clw-panel">

            <div class="clw-panel-heading">

                <h3>Encounter Information</h3>

                <span>Professional Billing</span>

            </div>

            <div class="clw-fields">

                <?php foreach ([
                    'Claim Number' => $claim['claim_number'],
                    'Practice' => $claim['practice_name'],
                    'Rendering Provider' => $claim['provider_name'],
                    'Provider NPI' => $claim['npi'],
                    'Date of Service' => usDate($claim['service_date']),
                    'Place of Service' => $claim['place_of_service'],
                    'Insurance' => $claim['payer_name'],
                    'Member ID' => $insurance['member_id'] ?? '',
                    'Plan Name' => $insurance['plan_name'] ?? ''
                ] as $label => $value): ?>

                    <div class="clw-field">

                        <span><?= e($label) ?></span>

                        <strong><?= cwValue($value) ?></strong>

                    </div>

                <?php endforeach; ?>

            </div>

        </section>

        <section class="clw-panel">

            <div class="clw-panel-heading">

                <h3>Diagnosis Codes</h3>

                <span>
                    <?= count($diagnoses) ?> diagnoses
                </span>

            </div>

            <div class="clw-table-wrap">

                <table class="clw-table">

                    <thead>

                        <tr>

                            <th>Pointer</th>
                            <th>ICD-10</th>
                            <th>Description</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($diagnoses as $row): ?>

                            <tr>

                                <td>

                                    <span class="clw-code">

                                        <?= e(chr(
                                            64 +
                                            (int)$row['diagnosis_position']
                                        )) ?>

                                    </span>

                                </td>

                                <td class="clw-accent">
                                    <?= cwValue($row['code_snapshot']) ?>
                                </td>

                                <td>
                                    <?= cwValue($row['description_snapshot']) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <section class="clw-panel">

            <div class="clw-panel-heading">

                <h3>Procedure & Service Lines</h3>

                <span>
                    <?= count($lines) ?> service lines
                </span>

            </div>

            <div class="clw-table-wrap">

                <table class="clw-table">

                    <thead>

                        <tr>

                            <th>#</th>
                            <th>CPT / HCPCS</th>
                            <th>Description</th>
                            <th>Modifiers</th>
                            <th>DX</th>
                            <th>Units</th>
                            <th>Charge</th>
                            <th>Paid</th>
                            <th>Adjustment</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($lines as $row): ?>

                            <tr>

                                <td>
                                    <?= (int)$row['line_number'] ?>
                                </td>

                                <td class="clw-accent">
                                    <?= cwValue($row['code_snapshot']) ?>
                                </td>

                                <td>
                                    <?= cwValue($row['description_snapshot']) ?>
                                </td>

                                <td>

                                    <?= cwValue(implode(
                                        ', ',
                                        array_filter([
                                            $row['modifier_1'],
                                            $row['modifier_2'],
                                            $row['modifier_3'],
                                            $row['modifier_4']
                                        ])
                                    )) ?>

                                </td>

                                <td>
                                    <?= cwValue(cwPointers($row['pointers'])) ?>
                                </td>

                                <td>
                                    <?= cwValue($row['units']) ?>
                                </td>

                                <td>
                                    <?= cwAmount($row['line_total']) ?>
                                </td>

                                <td>
                                    <?= cwAmount($row['paid_amount']) ?>
                                </td>

                                <td>
                                    <?= cwAmount($row['adjustment_amount']) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <div class="clw-total">

                Total Billed

                <strong>
                    <?= cwAmount($claim['total_billed']) ?>
                </strong>

            </div>

        </section>

    <?php elseif ($tab === 'patient'): ?>

        <section class="clw-panel">

            <div class="clw-panel-heading">

                <h3>Patient Demographics</h3>
<?php if (hasPermission('patients.manage')): ?><a class="clw-button primary" href="<?= BASE_URL ?>modules/patients/edit.php?id=<?= $patientId ?>">Edit Patient</a><?php endif; ?>

                <a class="clw-button"
                   href="<?= BASE_URL ?>modules/patients/view.php?id=<?= $patientId ?>">

                    Patient Account

                </a>

            </div>

            <div class="clw-fields">

                <?php foreach ([
                    'First Name' => $claim['first_name'],
                    'Last Name' => $claim['last_name'],
                    'Account Number' => $claim['patient_number'],
                    'DOB' => usDate($claim['date_of_birth']),
                    'Gender' => ucfirst($claim['gender']),
                    'Address' => $claim['address'],
                    'City' => $claim['city'],
                    'State' => $claim['state'],
                    'ZIP Code' => $claim['zip_code']
                ] as $label => $value): ?>

                    <div class="clw-field">

                        <span><?= e($label) ?></span>

                        <strong><?= cwValue($value) ?></strong>

                    </div>

                <?php endforeach; ?>

            </div>

        </section>

    <?php elseif ($tab === 'insurance'): ?>

        <section class="clw-panel">

            <div class="clw-panel-heading">

                <h3>Insurance Information</h3>
<?php if (hasPermission('insurance.manage')): ?>
<a class="clw-button primary" href="<?= BASE_URL ?>modules/insurance/create.php?patient_id=<?= $patientId ?>">+ Add Insurance</a>
<?php if ($insurance): ?><a class="clw-button" href="<?= BASE_URL ?>modules/insurance/edit.php?id=<?= (int)$insurance['id'] ?>">Edit Policy</a><?php endif; ?>
<?php endif; ?>
<?php if ($insurance && hasPermission('documents.view')): ?><a class="clw-button" href="<?= BASE_URL ?>modules/insurance/cards.php?patient_id=<?= $patientId ?>&insurance_id=<?= (int)$insurance['id'] ?>">Insurance Cards</a><?php endif; ?>

            </div>

            <div class="clw-fields">

                <?php foreach ([
                    'Payer' => $insurance['payer_name'] ?? '',
                    'Member ID' => $insurance['member_id'] ?? '',
                    'Group Number' => $insurance['group_number'] ?? '',
                    'Plan Name' => $insurance['plan_name'] ?? '',
                    'Priority' => $insurance['insurance_priority'] ?? '',
                    'Subscriber First Name' => $insurance['subscriber_first_name'] ?? '',
                    'Subscriber Last Name' => $insurance['subscriber_last_name'] ?? '',
                    'Relationship' => $insurance['relationship'] ?? '',
                    'Eligibility' => $insurance['eligibility_status'] ?? ''
                ] as $label => $value): ?>

                    <div class="clw-field">

                        <span><?= e($label) ?></span>

                        <strong><?= cwValue($value) ?></strong>

                    </div>

                <?php endforeach; ?>

            </div>

        </section>

    <?php elseif ($tab === 'history'): ?>

        <section class="clw-panel">

            <div class="clw-panel-heading">

                <h3>Claim Activity History</h3>

            </div>

            <div class="clw-table-wrap">

                <table class="clw-table">

                    <thead>

                        <tr>

                            <th>Date / Time (UTC)</th>
                            <th>Action</th>
                            <th>Previous Status</th>
                            <th>New Status</th>
                            <th>Remarks</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($history as $row): ?>

                            <tr>

                                <td>
                                    <?= cwValue($row['created_at']) ?>
                                </td>

                                <td>
                                    <?= cwValue($row['action']) ?>
                                </td>

                                <td>
                                    <?= cwValue($row['previous_status']) ?>
                                </td>

                                <td>
                                    <?= cwValue($row['new_status']) ?>
                                </td>

                                <td>
                                    <?= cwValue($row['remarks']) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        </section>

    <?php else: ?>

        <?php

        

$frameUrl = '';

if ($tab === 'resubmit') {

    $frameUrl = BASE_URL .
        'modules/claims/resubmit.php?id=' .
        $id;
}


if ($tab === 'edit') {

    $frameUrl = BASE_URL .
        'modules/claims/edit.php?id=' .
        $id;
}


        
if ($tab === 'work') {

    $frameUrl = BASE_URL .
        'modules/claims/actions.php?id=' .
        $id;

} elseif (in_array($tab, ['authorization','referral'], true)) {
    $frameUrl = BASE_URL . 'modules/patients/view.php?id=' . $patientId . '&tab=' . ($tab === 'authorization' ? 'authorizations' : 'referrals');
} elseif ($tab === 'records') {


            $frameUrl = BASE_URL .
                'modules/patients/view.php?id=' .
                $patientId .
                '&tab=medical-records';

        } elseif ($tab === 'documents') {

            $frameUrl = BASE_URL .
                'modules/patients/view.php?id=' .
                $patientId .
                '&tab=documents';

        } elseif ($tab === 'notes') {

            $frameUrl = BASE_URL .
                'modules/patients/view.php?id=' .
                $patientId .
                '&tab=notes';

        } elseif ($tab === 'hcfa') {

            $frameUrl = BASE_URL .
                'modules/hcfa/view.php?charge_id=' .
                $chargeId;

        } elseif ($tab === 'validation') {

            $frameUrl = 'report.php?id=' . $id;
        }

        ?>

        <section class="clw-panel">

            <div class="clw-panel-heading">

                <h3><?= e($tabs[$tab][0]) ?></h3>

                <a class="clw-button"
                   href="<?= e($frameUrl) ?>"
                   target="_blank"
                   rel="noopener">

                    <i data-lucide="external-link"></i>

                    Open Full Screen

                </a>

            </div>

            <?php if ($tab === 'records' && hasPermission('medical_records.manage')): ?>
<a class="clw-button primary" target="medxClaimFrame" href="<?= BASE_URL ?>modules/documents/upload.php?patient_id=<?= $patientId ?>&category=medical_records&document_date=<?= e($claim['service_date']) ?>">+ Add Medical Record</a>
<?php elseif ($tab === 'documents' && hasPermission('documents.manage')): ?>
<a class="clw-button primary" target="medxClaimFrame" href="<?= BASE_URL ?>modules/documents/upload.php?patient_id=<?= $patientId ?>&category=other">+ Add Document</a>
<?php endif; ?>
<a class="clw-button" target="medxClaimFrame" href="<?= e($frameUrl . (strpos($frameUrl, '?') === false ? '?' : '&') . 'embed=1') ?>">Refresh / Back to list</a>
<iframe name="medxClaimFrame"
                class="clw-frame"
                src="<?= e($frameUrl . (strpos($frameUrl, '?') === false ? '?' : '&') . 'embed=1') ?>"
                title="<?= e($tabs[$tab][0]) ?>">
            </iframe>

        </section>

    <?php endif; ?>

</div>

<?php require __DIR__ .
    '/../../includes/footer.php'; ?>
