<?php

declare(strict_types=1);

require_once __DIR__
    . '/../../config/authorization-functions.php';

requirePermission('authorizations.view');

$auManage = hasPermission(
    'authorizations.manage'
);

$auPatientId = (int) (
    $_GET['patient_id'] ?? 0
);

$auEditId = (int) (
    $_GET['edit'] ?? 0
);

$auStatus = (string) (
    $_GET['status'] ?? ''
);

$auSearch = trim(
    (string) ($_GET['search'] ?? '')
);

$auForm = auDefaults();

$auError = '';

$auSuccess =
    $_SESSION['authorization_success'] ?? '';

unset($_SESSION['authorization_success']);

if ($auEditId > 0) {

    requirePermission('authorizations.manage');

    $auForm = auGet($auEditId);

    $auPatientId = (int) $auForm['patient_id'];
}

$auPatient = $auPatientId
    ? paPatient($auPatientId)
    : null;

$auPolicyList = $auPatient
    ? auPolicies($auPatient)
    : [];

$auPatientList = auPatients();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    requirePermission('authorizations.manage');

    if (!verifyCsrf(
        $_POST['csrf_token'] ?? ''
    )) {

        http_response_code(403);

        exit('Invalid security token.');
    }

    try {

        $auPatientId = (int) (
            $_POST['patient_id'] ?? 0
        );

        $auEditId = (int) (
            $_POST['authorization_id'] ?? 0
        );

        auSave(
            $auPatientId,
            $_POST,
            $auEditId
        );

        $_SESSION['authorization_success'] =
            'Authorization saved successfully.';

        header(
            'Location: index.php?patient_id='
            . $auPatientId
        );

        exit;

    } catch (PDOException $ex) {

        error_log($ex->getMessage());

        $auError = 'Database operation failed.';

    } catch (RuntimeException $ex) {

        $auError = $ex->getMessage();

    } catch (Throwable $ex) {

        error_log($ex->getMessage());

        $auError = 'Unable to save authorization.';
    }

    $auForm = array_replace(
        $auForm,
        array_filter(
            $_POST,
            fn($value) => is_string($value)
        )
    );

    $auPatient = paPatient($auPatientId);

    $auPolicyList = auPolicies($auPatient);
}

$auRows = auList(
    $auPatientId,
    $auStatus,
    $auSearch
);

$auCounts = [
    'total' => count($auRows),
    'approved' => 0,
    'pending' => 0,
    'denied' => 0
];

foreach ($auRows as $row) {

    if (isset($auCounts[$row['status']])) {
        $auCounts[$row['status']]++;
    }
}

header('Cache-Control: no-store, private');

$pageTitle = 'Prior Authorization Center';

require __DIR__ . '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= e(BASE_URL) ?>assets/css/documents.css">

<link rel="stylesheet"
      href="<?= e(BASE_URL) ?>assets/css/document-management.css">

<div class="doc-workspace">

    <?php if ($auPatient): ?>

        <a class="doc-back"
           href="../patients/view.php?id=<?= $auPatientId ?>">

            <i data-lucide="arrow-left"></i>
            Back to Patient Account

        </a>

    <?php endif; ?>

    <section class="doc-hero">

        <div class="doc-icon">
            <i data-lucide="shield-check"></i>
        </div>

        <div class="dm-hero-info">

            <small>REVENUE CYCLE MANAGEMENT</small>

            <h1>Prior Authorization Center</h1>

            <p>
                Manage payer authorization records
                and approval validity.
            </p>

        </div>

        <span class="dm-badge dm-blue">
            Simulation
        </span>

    </section>

    <?php if ($auSuccess): ?>

        <div class="dm-success">
            <?= e($auSuccess) ?>
        </div>

    <?php endif; ?>

    <?php if ($auError): ?>

        <div class="doc-error">
            <?= e($auError) ?>
        </div>

    <?php endif; ?>

    <div class="dm-metrics">

        <?php

        $auCards = [
            ['Displayed Records', 'total', 'files'],
            ['Approved', 'approved', 'shield-check'],
            ['Pending', 'pending', 'clock'],
            ['Denied', 'denied', 'shield-x']
        ];

        foreach ($auCards as $card):
        ?>

            <article class="dm-metric">

                <i data-lucide="<?= e($card[2]) ?>"></i>

                <small><?= e($card[0]) ?></small>

                <strong>
                    <?= $auCounts[$card[1]] ?>
                </strong>

            </article>

        <?php endforeach; ?>

    </div>

    <section class="doc-panel">

        <div class="dm-heading">

            <div>

                <h2>Patient & Record Filters</h2>

                <p>Select a patient or search authorizations</p>

            </div>

            <i data-lucide="search"></i>

        </div>

        <form method="GET" class="doc-form">

            <div class="doc-grid">

                <div class="doc-field">

                    <label>Patient</label>

                    <select name="patient_id">

                        <option value="0">
                            All Assigned Patients
                        </option>

                        <?php foreach (
                            $auPatientList as $patient
                        ): ?>

                            <option
                                value="<?= (int) $patient['id'] ?>"
                                <?= $auPatientId ===
                                    (int) $patient['id']
                                    ? 'selected' : '' ?>>

                                <?= e(
                                    $patient['first_name']
                                    . ' '
                                    . $patient['last_name']
                                    . ' — '
                                    . $patient['patient_number']
                                ) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="doc-field">

                    <label>Status</label>

                    <select name="status">

                        <option value="">
                            All Statuses
                        </option>

                        <?php foreach (
                            auStatuses() as $status
                        ): ?>

                            <option
                                value="<?= e($status) ?>"
                                <?= $auStatus === $status
                                    ? 'selected' : '' ?>>

                                <?= e(auLabel($status)) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="doc-field">

                    <label>Search</label>

                    <input type="search"
                           name="search"
                           value="<?= e($auSearch) ?>"
                           placeholder="Patient, payer or authorization number">

                </div>

            </div>

            <div class="doc-actions">

                <a class="doc-btn" href="index.php">
                    Reset
                </a>

                <button class="doc-btn doc-primary"
                        type="submit">

                    <i data-lucide="search"></i>
                    Apply Filters

                </button>

            </div>

        </form>

    </section>

    <?php if ($auManage && $auPatient): ?>

        <section class="doc-panel">

            <div class="dm-heading">

                <div>

                    <h2>
                        <?= $auEditId
                            ? 'Edit Authorization'
                            : 'New Authorization' ?>
                    </h2>

                    <p>
                        <?= e(
                            $auPatient['first_name']
                            . ' '
                            . $auPatient['last_name']
                        ) ?>
                    </p>

                </div>

                <i data-lucide="file-plus"></i>

            </div>

            <?php if (!$auPolicyList): ?>

                <div class="doc-error">

                    No active insurance policy available.
                    Add insurance before creating authorization.

                </div>

            <?php else: ?>

                <form method="POST" class="doc-form">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e($_SESSION['csrf_token']) ?>">

                    <input type="hidden"
                           name="patient_id"
                           value="<?= $auPatientId ?>">

                    <input type="hidden"
                           name="authorization_id"
                           value="<?= $auEditId ?>">

                    <div class="doc-grid">

                        <div class="doc-field">

                            <label>Insurance Policy *</label>

                            <select name="insurance_id" required>

                                <option value="">
                                    Select Insurance
                                </option>

                                <?php foreach (
                                    $auPolicyList as $policy
                                ): ?>

                                    <option
                                        value="<?= (int) $policy['id'] ?>"
                                        <?= (int) $auForm['insurance_id']
                                            === (int) $policy['id']
                                            ? 'selected' : '' ?>>

                                        <?= e(
                                            $policy['payer_name']
                                            . ' — '
                                            . $policy['member_id']
                                        ) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="doc-field">

                            <label>Authorization Type</label>

                            <select name="authorization_type">

                                <?php foreach (
                                    auTypes() as $type
                                ): ?>

                                    <option
                                        value="<?= e($type) ?>"
                                        <?= $auForm['authorization_type']
                                            === $type
                                            ? 'selected' : '' ?>>

                                        <?= e(auLabel($type)) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="doc-field">

                            <label>Authorization Number</label>

                            <input type="text"
                                   name="authorization_number"
                                   maxlength="100"
                                   value="<?= e($auForm['authorization_number'] ?? '') ?>"
                                   placeholder="AUTH-DEMO-1001">

                        </div>

                        <div class="doc-field">

                            <label>Status</label>

                            <select name="status">

                                <?php foreach (
                                    auStatuses() as $status
                                ): ?>

                                    <option
                                        value="<?= e($status) ?>"
                                        <?= $auForm['status'] === $status
                                            ? 'selected' : '' ?>>

                                        <?= e(auLabel($status)) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <?php

                        $auDates = [
                            'request_date' => 'Request Date *',
                            'decision_date' => 'Decision Date',
                            'effective_date' => 'Effective Date',
                            'expiration_date' => 'Expiration Date'
                        ];

                        foreach (
                            $auDates as $field => $label
                        ):
                        ?>

                            <div class="doc-field">

                                <label><?= e($label) ?></label>

                                <input
                                    type="date"
                                    name="<?= e($field) ?>"
                                    value="<?= e($auForm[$field] ?? '') ?>"
                                    <?= $field === 'request_date'
                                        ? 'required' : '' ?>>

                            </div>

                        <?php endforeach; ?>

                        <?php foreach ([
                            'requested_visits',
                            'approved_visits'
                        ] as $field): ?>

                            <div class="doc-field">

                                <label>
                                    <?= e(auLabel($field)) ?>
                                </label>

                                <input
                                    type="number"
                                    name="<?= e($field) ?>"
                                    min="0"
                                    max="100000"
                                    value="<?= e($auForm[$field] ?? '') ?>">

                            </div>

                        <?php endforeach; ?>

                        <?php

                        $auTextFields = [
                            'diagnosis_code' => 20,
                            'payer_reference' => 100,
                            'payer_contact' => 150
                        ];

                        foreach (
                            $auTextFields as $field => $limit
                        ):
                        ?>

                            <div class="doc-field">

                                <label>
                                    <?= e(auLabel($field)) ?>
                                </label>

                                <input
                                    type="text"
                                    name="<?= e($field) ?>"
                                    maxlength="<?= $limit ?>"
                                    value="<?= e($auForm[$field] ?? '') ?>">

                            </div>

                        <?php endforeach; ?>

                    </div>

                    <?php foreach ([
                        'clinical_reason',
                        'denial_reason',
                        'notes'
                    ] as $field): ?>

                        <div class="doc-field">

                            <label>
                                <?= e(auLabel($field)) ?>
                            </label>

                            <textarea
                                name="<?= e($field) ?>"
                                rows="3"
                                maxlength="5000"><?= e($auForm[$field] ?? '') ?></textarea>

                        </div>

                    <?php endforeach; ?>

                    <div class="doc-security">

                        <i data-lucide="shield-check"></i>

                        Test mode. This form does
                        not submit requests to insurance payers.

                    </div>

                    <div class="doc-actions">

                        <a class="doc-btn"
                           href="index.php?patient_id=<?= $auPatientId ?>">

                            Cancel

                        </a>

                        <button type="submit"
                                class="doc-btn doc-primary">

                            <i data-lucide="save"></i>
                            Save Authorization

                        </button>

                    </div>

                </form>

            <?php endif; ?>

        </section>

    <?php endif; ?>

    <section class="doc-panel">

        <div class="dm-heading">

            <div>

                <h2>Authorization Records</h2>

                <p>
                    Latest 300 matching records
                </p>

            </div>

            <i data-lucide="clipboard-list"></i>

        </div>

        <?php if (!$auRows): ?>

            <div class="dm-empty">

                <i data-lucide="shield"></i>

                <h3>No Authorization Records</h3>

                <p>
                    Select a patient to create an authorization.
                </p>

            </div>

        <?php else: ?>

            <div class="dm-table-wrap">

                <table class="dm-table">

                    <thead>

                        <tr>
                            <th>Patient</th>
                            <th>Payer</th>
                            <th>Authorization No.</th>
                            <th>Type</th>
                            <th>Effective</th>
                            <th>Expiration</th>
                            <th>Approved Visits</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($auRows as $row): ?>

                            <?php

                            $auColor = match (
                                $row['status']
                            ) {

                                'approved' => 'green',

                                'pending',
                                'partially_approved'
                                    => 'amber',

                                'denied',
                                'expired',
                                'exhausted',
                                'cancelled'
                                    => 'red',

                                default => 'blue'
                            };

                            ?>

                            <tr>

                                <td>

                                    <strong>

                                        <?= e(
                                            $row['first_name']
                                            . ' '
                                            . $row['last_name']
                                        ) ?>

                                    </strong>

                                </td>

                                <td>
                                    <?= e($row['payer_name']) ?>
                                </td>

                                <td>
                                    <?= e(
                                        $row['authorization_number']
                                        ?: $row['authorization_reference']
                                    ) ?>
                                </td>

                                <td>
                                    <?= e(auLabel(
                                        $row['authorization_type']
                                    )) ?>
                                </td>

                                <td>
                                    <?= e(usDate(
                                        $row['effective_date']
                                    )) ?>
                                </td>

                                <td>
                                    <?= e(usDate(
                                        $row['expiration_date']
                                    )) ?>
                                </td>

                                <td>
                                    <?= e(
                                        $row['approved_visits']
                                        ?? '—'
                                    ) ?>
                                </td>

                                <td>

                                    <span class="dm-badge dm-<?= e($auColor) ?>">

                                        <?= e(auLabel(
                                            $row['status']
                                        )) ?>

                                    </span>

                                </td>

                                <td>

                                    <?php if ($auManage): ?>

                                        <a class="doc-btn"
                                           href="index.php?edit=<?= (int) $row['id'] ?>">

                                            <i data-lucide="pencil"></i>
                                            Edit

                                        </a>

                                    <?php else: ?>

                                        <a class="doc-btn"
                                           href="../patients/view.php?id=<?= (int) $row['patient_id'] ?>">

                                            Patient

                                        </a>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </section>

</div>

<?php

require __DIR__ . '/../../includes/footer.php';