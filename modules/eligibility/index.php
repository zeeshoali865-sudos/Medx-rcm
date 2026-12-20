<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/insurance-functions.php';

requirePermission('eligibility.manage');

$user = requireLogin();

$pageTitle = 'Smart Eligibility';

$errors = [];

$today = (new DateTimeImmutable(
    'today',
    new DateTimeZone('America/New_York')
))->format('Y-m-d');

$serviceDate = $today;
if (is_string($_GET['service_date'] ?? null) && validPatientDate($_GET['service_date'])) {
    $serviceDate = $_GET['service_date'];
}

$insuranceId = filter_var(
    $_POST['insurance_id']
        ?? $_GET['id']
        ?? 0,
    FILTER_VALIDATE_INT
) ?: 0;

$policy = $insuranceId > 0
    ? getInsurance($insuranceId)
    : null;

if ($insuranceId > 0 && !$policy) {

    http_response_code(404);
    exit('Insurance policy not found.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Invalid request.');
    }

    $serviceDate =
        is_string($_POST['service_date'] ?? null)
        ? $_POST['service_date']
        : '';

    if (!$policy) {
        $errors[] = 'Select an insurance policy.';
    }

    if (!validPatientDate($serviceDate)) {
        $errors[] = 'Enter a valid service date.';
    }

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
                $policy['patient_id'],
                $policy['organization_id'],
                $policy['practice_id']
            ]);

            if (!$stmt->fetchColumn()) {
                throw new RuntimeException(
                    'Patient unavailable.'
                );
            }

            $policy = getInsurance($insuranceId);

            if (
                !$policy ||
                !canAccessPractice(
                    (int) $policy['practice_id']
                )
            ) {
                throw new RuntimeException(
                    'Practice access denied.'
                );
            }

            $result = 'active';

            $message =
                'Local coverage rules passed for the ' .
                'selected service date.';

            if (
                $policy['patient_status'] !== 'active' ||
                $policy['practice_status'] !== 'active' ||
                $policy['payer_status'] !== 'active'
            ) {

                $result = 'unknown';

                $message =
                    'Patient, practice or payer record ' .
                    'is inactive. Manual review required.';

            } elseif ($policy['status'] !== 'active') {

                $result = 'inactive';

                $message =
                    'Insurance policy record is inactive.';

            } elseif (
                trim($policy['member_id']) === '' ||
                empty($policy['effective_date'])
            ) {

                $result = 'unknown';

                $message =
                    'Required insurance information is missing.';

            } elseif (
                $serviceDate < $policy['effective_date']
            ) {

                $result = 'inactive';

                $message =
                    'Service date is before the policy ' .
                    'effective date.';

            } elseif (
                $policy['termination_date'] &&
                $serviceDate > $policy['termination_date']
            ) {

                $result = 'inactive';

                $message =
                    'Policy has terminated before the ' .
                    'selected service date.';
            }

            $stmt = $pdo->prepare("
                INSERT INTO eligibility_checks (
                    organization_id,
                    practice_id,
                    insurance_id,
                    checked_by,
                    service_date,
                    verification_mode,
                    result,
                    response_message
                )
                VALUES (?, ?, ?, ?, ?, 'simulation', ?, ?)
            ");

            $stmt->execute([
                $policy['organization_id'],
                $policy['practice_id'],
                $policy['id'],
                $user['id'],
                $serviceDate,
                $result,
                $message
            ]);

            $checkId = (int) $pdo->lastInsertId();

            $stmt = $pdo->prepare("
                UPDATE patient_insurances
                SET
                    eligibility_status = ?,
                    eligibility_checked_at = UTC_TIMESTAMP()
                WHERE id = ?
                  AND organization_id = ?
                  AND practice_id = ?
            ");

            $stmt->execute([
                $result,
                $policy['id'],
                $policy['organization_id'],
                $policy['practice_id']
            ]);

            insuranceAudit(
                'eligibility_simulated',
                $checkId,
                'eligibility'
            );

            $pdo->commit();

            $_SESSION['eligibility_success'] =
                'Eligibility simulation completed.';

            header(
                'Location: index.php?id=' .
                $insuranceId
            );

            exit;

        } catch (Throwable $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($exception->getMessage());

            $errors[] =
                'Unable to complete eligibility check.';
        }
    }
}

[$scope, $params] = patientScope('i');

$stmt = $pdo->prepare("
    SELECT
        i.id,
        i.member_id,
        i.insurance_priority,
        p.first_name,
        p.last_name,
        py.payer_name

    FROM patient_insurances i

    INNER JOIN patients p
        ON p.id = i.patient_id
        AND p.organization_id = i.organization_id
        AND p.practice_id = i.practice_id

    INNER JOIN payers py
        ON py.id = i.payer_id
        AND py.organization_id = i.organization_id

    WHERE $scope

    ORDER BY p.last_name, p.first_name, i.id
");

$stmt->execute($params);

$policies = $stmt->fetchAll();

$history = [];

if ($policy) {

    $stmt = $pdo->prepare("
        SELECT
            ec.*,
            u.full_name

        FROM eligibility_checks ec

        INNER JOIN users u
            ON u.id = ec.checked_by

        WHERE ec.organization_id = ?
          AND ec.practice_id = ?
          AND ec.insurance_id = ?

        ORDER BY ec.id DESC
        LIMIT 50
    ");

    $stmt->execute([
        $policy['organization_id'],
        $policy['practice_id'],
        $policy['id']
    ]);

    $history = $stmt->fetchAll();
}

$latest = $history[0] ?? null;

$success = $_SESSION['eligibility_success'] ?? '';

unset($_SESSION['eligibility_success']);

require __DIR__ . '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/insurance.css">

<section class="welcome-section">

    <div>

        <div class="eyebrow">
            MEDX COVERAGE INTELLIGENCE
        </div>

        <h1>Smart Eligibility</h1>

        <p>
            Analyze insurance coverage before billing.
        </p>

    </div>

    <span class="simulation-badge">

        <i data-lucide="flask-conical"></i>
        Simulation Mode

    </span>

</section>

<div class="simulation-notice">

    <i data-lucide="info"></i>

    <div>

        <strong>Eligibility Test Mode</strong>

        <p>

            Results are based on local policy records.
            No live payer, clearinghouse or insurance
            network is connected.

        </p>

    </div>

</div>

<?php if ($success): ?>

    <div class="module-alert success-alert">
        <?= e($success) ?>
    </div>

<?php endif; ?>

<?php if ($errors): ?>

    <div class="module-alert error-alert">

        <ul>

            <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>

        </ul>

    </div>

<?php endif; ?>

<section class="panel insurance-section">

    <div class="insurance-heading">

        <div class="feature-icon teal">
            <i data-lucide="scan-line"></i>
        </div>

        <div>

            <h3>Coverage Verification Engine</h3>

            <p>
                Select insurance and date of service.
            </p>

        </div>

    </div>

    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= e($_SESSION['csrf_token']) ?>">

        <div class="form-grid">

            <div class="module-field">

                <label>Patient Insurance *</label>

                <select name="insurance_id" required>

                    <option value="">
                        Select Insurance Policy
                    </option>

                    <?php foreach ($policies as $item): ?>

                        <option value="<?= (int) $item['id'] ?>"
                            <?= $insuranceId === (int) $item['id']
                                ? 'selected' : '' ?>>

                            <?= e(
                                $item['first_name'] . ' ' .
                                $item['last_name'] . ' — ' .
                                $item['payer_name'] . ' — ' .
                                ucfirst(
                                    $item['insurance_priority']
                                )
                            ) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="module-field">

                <label>Date of Service *</label>

                <input type="date"
                       name="service_date"
                       value="<?= e($serviceDate) ?>"
                       required>

            </div>

        </div>

        <div class="form-actions">

            <button type="submit"
                    class="primary-btn"
                    <?= !$policies ? 'disabled' : '' ?>>

                <i data-lucide="scan-line"></i>

                Run Eligibility Check

            </button>

        </div>

    </form>

</section>

<?php if ($policy): ?>

    <section class="panel insurance-section">

        <div class="panel-heading">

            <div>

                <h3>Patient Coverage Summary</h3>

                <p>

                    <?= e(
                        $policy['first_name'] . ' ' .
                        $policy['last_name']
                    ) ?>

                    —

                    <?= e($policy['payer_name']) ?>

                </p>

            </div>

        </div>

        <div class="benefit-grid">

            <?php

            $benefits = [
                [
                    'Copay',
                    '$' . number_format(
                        (float) $policy['copay'], 2
                    ),
                    'wallet'
                ],
                [
                    'Deductible',
                    '$' . number_format(
                        (float) $policy['deductible'], 2
                    ),
                    'banknote'
                ],
                [
                    'Coinsurance',
                    number_format(
                        (float) $policy['coinsurance'], 2
                    ) . '%',
                    'percent'
                ]
            ];

            ?>

            <?php foreach ($benefits as $benefit): ?>

                <div class="benefit-card">

                    <i data-lucide="<?= e($benefit[2]) ?>"></i>

                    <p><?= e($benefit[0]) ?></p>

                    <h2><?= e($benefit[1]) ?></h2>

                </div>

            <?php endforeach; ?>

        </div>

        <p class="insurance-note">

            Benefits shown are manually entered demo values,
            not payer-confirmed benefits.

        </p>

    </section>

    <?php if (
        $latest &&
        $policy['eligibility_status'] !== 'not_verified'
    ): ?>

        <section class="eligibility-result <?= e(
            $latest['result']
        ) ?>">

            <div class="result-icon">

                <i data-lucide="<?= $latest['result'] === 'active'
                    ? 'shield-check'
                    : 'alert-circle' ?>"></i>

            </div>

            <div>

                <div class="eyebrow">
                    LATEST SIMULATION RESULT
                </div>

                <h2>

                    <?= e(insuranceLabel(
                        $latest['result']
                    )) ?>

                    Coverage

                </h2>

                <p>
                    <?= e($latest['response_message']) ?>
                </p>

                <small>

                    Service Date:

                    <?= e(usDate(
                        $latest['service_date']
                    )) ?>

                    | Simulation only

                </small>

            </div>

        </section>

    <?php endif; ?>

    <section class="panel insurance-section">

        <div class="panel-heading">

            <div>

                <h3>Verification History</h3>

                <p>Previous simulated eligibility checks</p>

            </div>

        </div>

        <div class="table-responsive">

            <table class="data-table">

                <thead>

                    <tr>
                        <th>Service Date</th>
                        <th>Result</th>
                        <th>Response</th>
                        <th>Checked By</th>
                        <th>Checked At (UTC)</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($history as $check): ?>

                        <tr>

                            <td>

                                <?= e(usDate(
                                    $check['service_date']
                                )) ?>

                            </td>

                            <td>

                                <span class="eligibility-tag <?= e(
                                    $check['result']
                                ) ?>">

                                    <?= e(ucfirst(
                                        $check['result']
                                    )) ?>

                                </span>

                            </td>

                            <td>
                                <?= e($check['response_message']) ?>
                            </td>

                            <td>
                                <?= e($check['full_name']) ?>
                            </td>

                            <td>
                                <?= e(date(
                                    'm/d/Y H:i',
                                    strtotime($check['checked_at'])
                                )) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <?php if (!$history): ?>

                        <tr>

                            <td colspan="5">

                                <div class="empty-state">

                                    <h4>No verification history</h4>

                                    <p>
                                        Run your first eligibility check.
                                    </p>

                                </div>

                            </td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>