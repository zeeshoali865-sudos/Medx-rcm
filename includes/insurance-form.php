<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../config/insurance-functions.php';

requirePermission('insurance.manage');

$user = requireLogin();

$pageTitle = $isEdit
    ? 'Edit Insurance'
    : 'Add Insurance';

$errors = [];
$policy = null;
$patient = null;
$values = insuranceDefaults();

if ($isEdit) {

    $id = filter_var(
        $_GET['id'] ?? '',
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    $policy = $id
        ? getInsurance((int) $id)
        : null;

    if (!$policy) {
        http_response_code(404);
        exit('Insurance policy not found.');
    }

    $patient = getPatient(
        (int) $policy['patient_id']
    );

    $values = array_intersect_key(
        $policy,
        insuranceDefaults()
    );

} else {

    $patientId = filter_var(
        $_POST['patient_id']
            ?? $_GET['patient_id']
            ?? '',
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($patientId) {

        $patient = getPatient((int) $patientId);

        if (!$patient) {
            http_response_code(404);
            exit('Patient not found.');
        }
    }

    if ($patient) {

        $values['subscriber_first_name'] =
            $patient['first_name'];

        $values['subscriber_last_name'] =
            $patient['last_name'];

        $values['subscriber_dob'] =
            $patient['date_of_birth'];
    }
}

[$scope, $params] = patientScope('p');

$stmt = $pdo->prepare("
    SELECT
        p.id,
        p.first_name,
        p.last_name,
        p.patient_number

    FROM patients p

    INNER JOIN practices pr
        ON pr.id = p.practice_id
        AND pr.organization_id = p.organization_id

    WHERE $scope
      AND p.status = 'active'
      AND pr.status = 'active'

    ORDER BY p.last_name, p.first_name
");

$stmt->execute($params);

$patients = $stmt->fetchAll();

$payers = insurancePayers();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Invalid request.');
    }

    if (!$patient) {

        $errors[] = 'Select a patient.';

    } else {

        [$values, $errors] =
            validateInsurance($_POST, $patient);

        if (!$errors) {

            try {

                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    SELECT id
                    FROM patients
                    WHERE id = ?
                      AND organization_id = ?
                      AND practice_id = ?
                    FOR UPDATE
                ");

                $stmt->execute([
                    $patient['id'],
                    $patient['organization_id'],
                    $patient['practice_id']
                ]);

                if (
                    !$stmt->fetchColumn() ||
                    !canAccessPractice(
                        (int) $patient['practice_id']
                    )
                ) {
                    throw new RuntimeException(
                        'Patient access denied.'
                    );
                }

                if (insuranceConflict(
                    $values,
                    $patient,
                    $isEdit ? (int) $policy['id'] : 0
                )) {

                    $pdo->rollBack();

                    $errors[] =
                        'An overlapping active policy ' .
                        'already exists for this priority.';

                } else {

                    $data = $values;

                    foreach ($data as $key => $value) {

                        if ($value === '') {
                            $data[$key] = null;
                        }
                    }

                    // Any policy update requires
                    // a new eligibility simulation.

                    $data['eligibility_status'] =
                        'not_verified';

                    $data['eligibility_checked_at'] =
                        null;

                    if ($isEdit) {

                        $sets = [];

                        foreach ($data as $key => $value) {
                            $sets[] = "`$key` = ?";
                        }

                        $stmt = $pdo->prepare("
                            UPDATE patient_insurances
                            SET " . implode(', ', $sets) . "
                            WHERE id = ?
                              AND organization_id = ?
                              AND practice_id = ?
                              AND patient_id = ?
                        ");

                        $stmt->execute(
                            array_merge(
                                array_values($data),
                                [
                                    $policy['id'],
                                    $patient['organization_id'],
                                    $patient['practice_id'],
                                    $patient['id']
                                ]
                            )
                        );

                        $insuranceId = (int) $policy['id'];

                        insuranceAudit(
                            'insurance_updated',
                            $insuranceId
                        );

                    } else {

                        $data['organization_id'] =
                            $patient['organization_id'];

                        $data['practice_id'] =
                            $patient['practice_id'];

                        $data['patient_id'] =
                            $patient['id'];

                        $columns = array_keys($data);

                        $placeholders = implode(
                            ',',
                            array_fill(
                                0,
                                count($columns),
                                '?'
                            )
                        );

                        $stmt = $pdo->prepare(
                            "INSERT INTO patient_insurances (`" .
                            implode('`,`', $columns) .
                            "`) VALUES ($placeholders)"
                        );

                        $stmt->execute(
                            array_values($data)
                        );

                        $insuranceId =
                            (int) $pdo->lastInsertId();

                        insuranceAudit(
                            'insurance_created',
                            $insuranceId
                        );
                    }

                    $pdo->commit();

                    $_SESSION['insurance_success'] =
                        'Insurance policy saved successfully.';

                    header('Location: index.php');
                    exit;
                }

            } catch (Throwable $exception) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log($exception->getMessage());

                $errors[] =
                    'Unable to save insurance policy.';
            }
        }
    }
}

require __DIR__ . '/header.php';

?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/insurance.css">

<section class="welcome-section">

    <div>

        <div class="eyebrow">
            INSURANCE REGISTRATION
        </div>

        <h1><?= e($pageTitle) ?></h1>

        <p>
            Configure patient insurance and benefits.
        </p>

    </div>

    <a href="index.php" class="secondary-btn">

        <i data-lucide="arrow-left"></i>
        Back to Insurance

    </a>

</section>

<?php if ($errors): ?>

    <div class="module-alert error-alert">

        <ul>

            <?php foreach ($errors as $error): ?>

                <li><?= e($error) ?></li>

            <?php endforeach; ?>

        </ul>

    </div>

<?php endif; ?>

<form method="POST" id="insuranceForm">

    <input type="hidden"
           name="csrf_token"
           value="<?= e($_SESSION['csrf_token']) ?>">

    <section class="panel insurance-section">

        <div class="insurance-heading">

            <div class="feature-icon blue">
                <i data-lucide="shield-check"></i>
            </div>

            <div>
                <h3>Policy Information</h3>
                <p>Patient and insurance payer</p>
            </div>

        </div>

        <div class="form-grid">

            <div class="module-field">

                <label>Patient *</label>

                <?php if ($patient): ?>

                    <input type="hidden"
                           name="patient_id"
                           value="<?= (int) $patient['id'] ?>">

                    <input type="text"
                           readonly
                           value="<?= e(
                               $patient['first_name'] . ' ' .
                               $patient['last_name']
                           ) ?>">

                <?php else: ?>

                    <select name="patient_id"
                            id="patientSelect"
                            required>

                        <option value="">
                            Select Patient
                        </option>

                        <?php foreach ($patients as $p): ?>

                            <option value="<?= (int) $p['id'] ?>">

                                <?= e(
                                    $p['first_name'] . ' ' .
                                    $p['last_name'] . ' — ' .
                                    $p['patient_number']
                                ) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                <?php endif; ?>

            </div>

            <div class="module-field">

                <label>Insurance Payer *</label>

                <select name="payer_id" required>

                    <option value="">
                        Select Payer
                    </option>

                    <?php foreach ($payers as $payer): ?>

                        <option value="<?= (int) $payer['id'] ?>"
                            <?= (string) $values['payer_id']
                                === (string) $payer['id']
                                ? 'selected' : '' ?>>

                            <?= e($payer['payer_name']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <?php

            $selectFields = [
                'insurance_priority' => [
                    'Insurance Priority',
                    ['primary', 'secondary', 'tertiary']
                ],
                'status' => [
                    'Record Status',
                    ['active', 'inactive']
                ]
            ];

            ?>

            <?php foreach (
                $selectFields as $key => $field
            ): ?>

                <div class="module-field">

                    <label><?= e($field[0]) ?></label>

                    <select name="<?= e($key) ?>" required>

                        <?php foreach ($field[1] as $option): ?>

                            <option value="<?= e($option) ?>"
                                <?= $values[$key] === $option
                                    ? 'selected' : '' ?>>

                                <?= e(insuranceLabel($option)) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

            <?php endforeach; ?>

            <?php

            $fields = [
                'plan_name' => ['Plan Name', 150, false],
                'member_id' => ['Member ID', 100, true],
                'group_number' => ['Group Number', 100, false]
            ];

            ?>

            <?php foreach ($fields as $key => $field): ?>

                <div class="module-field">

                    <label>
                        <?= e($field[0]) ?>
                        <?= $field[2] ? '*' : '' ?>
                    </label>

                    <input type="text"
                           name="<?= e($key) ?>"
                           maxlength="<?= (int) $field[1] ?>"
                           value="<?= e($values[$key]) ?>"
                           <?= $field[2] ? 'required' : '' ?>>

                </div>

            <?php endforeach; ?>

        </div>

    </section>

    <section class="panel insurance-section">

        <div class="insurance-heading">

            <div class="feature-icon purple">
                <i data-lucide="contact"></i>
            </div>

            <div>
                <h3>Subscriber Information</h3>
                <p>Insurance policyholder details</p>
            </div>

        </div>

        <div class="form-grid">

            <div class="module-field">

                <label>Relationship to Subscriber</label>

                <select name="relationship"
                        id="subscriberRelationship">

                    <?php foreach (
                        ['self', 'spouse', 'child', 'other']
                        as $relationship
                    ): ?>

                        <option value="<?= e($relationship) ?>"
                            <?= $values['relationship']
                                === $relationship
                                ? 'selected' : '' ?>>

                            <?= e(ucfirst($relationship)) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <?php

            $subscriberFields = [
                'subscriber_first_name' => [
                    'Subscriber First Name', 'text'
                ],
                'subscriber_last_name' => [
                    'Subscriber Last Name', 'text'
                ],
                'subscriber_dob' => [
                    'Subscriber Date of Birth', 'date'
                ]
            ];

            ?>

            <?php foreach (
                $subscriberFields as $key => $field
            ): ?>

                <div class="module-field subscriber-field">

                    <label><?= e($field[0]) ?> *</label>

                    <input type="<?= e($field[1]) ?>"
                           name="<?= e($key) ?>"
                           maxlength="100"
                           value="<?= e($values[$key]) ?>">

                </div>

            <?php endforeach; ?>

        </div>

        <p class="insurance-note">

            If relationship is Self, subscriber details
            are automatically copied from the patient record.

        </p>

    </section>

    <section class="panel insurance-section">

        <div class="insurance-heading">

            <div class="feature-icon green">
                <i data-lucide="calendar-check"></i>
            </div>

            <div>
                <h3>Coverage & Benefits</h3>
                <p>Policy dates and patient cost sharing</p>
            </div>

        </div>

        <div class="form-grid">

            <div class="module-field">

                <label>Effective Date *</label>

                <input type="date"
                       name="effective_date"
                       value="<?= e($values['effective_date']) ?>"
                       required>

            </div>

            <div class="module-field">

                <label>Termination Date</label>

                <input type="date"
                       name="termination_date"
                       value="<?= e($values['termination_date']) ?>">

            </div>

            <?php

            $benefits = [
                'copay' => ['Copay ($)', '99999999.99'],
                'deductible' => ['Deductible ($)', '99999999.99'],
                'coinsurance' => ['Coinsurance (%)', '100']
            ];

            ?>

            <?php foreach ($benefits as $key => $field): ?>

                <div class="module-field">

                    <label><?= e($field[0]) ?></label>

                    <input type="number"
                           name="<?= e($key) ?>"
                           min="0"
                           max="<?= e($field[1]) ?>"
                           step="0.01"
                           value="<?= e($values[$key]) ?>"
                           required>

                </div>

            <?php endforeach; ?>

        </div>

    </section>

    <div class="form-actions">

        <a href="index.php" class="secondary-btn">
            Cancel
        </a>

        <button type="submit" class="primary-btn">

            <i data-lucide="save"></i>
            Save Insurance

        </button>

    </div>

</form>

<script>

document.addEventListener('DOMContentLoaded', () => {

    const relationship =
        document.getElementById('subscriberRelationship');

    function updateSubscriber() {

        const self = relationship.value === 'self';

        document.querySelectorAll(
            '.subscriber-field input'
        ).forEach(input => {

            input.readOnly = self;
            input.required = !self;

        });
    }

    relationship.addEventListener(
        'change',
        updateSubscriber
    );

    updateSubscriber();

});

</script>

<?php require __DIR__ . '/footer.php'; ?>