<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/coding-functions.php';

requirePermission('coding.manage');

$user = requireLogin();

$pageTitle = 'Smart Coding Validator';

$types = codingTypes();

$errors = [];

$type = 'icd10';
$code = '';

$serviceDate = (new DateTimeImmutable(
    'today',
    new DateTimeZone('America/New_York')
))->format('Y-m-d');

$result = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf(
        $_POST['csrf_token'] ?? null
    )) {
        http_response_code(403);
        exit('Invalid request.');
    }

    $type = is_string($_POST['code_type'] ?? null)
        ? $_POST['code_type'] : '';

    $code = is_string($_POST['code'] ?? null)
        ? strtoupper(trim($_POST['code'])) : '';

    $serviceDate =
        is_string($_POST['service_date'] ?? null)
        ? $_POST['service_date'] : '';

    if (!isset($types[$type])) {
        $errors[] = 'Select a valid code system.';
    }

    if ($code === '' || strlen($code) > 15) {
        $errors[] = 'Enter a medical code.';
    }

    if (!validPatientDate($serviceDate)) {
        $errors[] = 'Enter a valid service date.';
    }

    if (!$errors) {

        try {

            $pdo->beginTransaction();

            $result = validateMedicalCode(
                $type,
                $code,
                $serviceDate
            );

            $stmt = $pdo->prepare("
                INSERT INTO coding_validations (
                    organization_id,
                    user_id,
                    code_type,
                    code,
                    service_date,
                    result,
                    message
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $user['organization_id'],
                $user['id'],
                $type,
                $code,
                $serviceDate,
                $result['result'],
                $result['message']
            ]);

            $validationId =
                (int) $pdo->lastInsertId();

            codingAudit(
                'code_validated',
                $validationId
            );

            $pdo->commit();

            $_SESSION['coding_result'] = [
                'type' => $type,
                'code' => $code,
                'service_date' => $serviceDate,
                'result' => $result
            ];

            header('Location: validator.php');
            exit;

        } catch (Throwable $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($exception->getMessage());

            $result = null;

            $errors[] =
                'Unable to complete validation.';
        }
    }
}

if (isset($_SESSION['coding_result'])) {

    $saved = $_SESSION['coding_result'];

    $type = $saved['type'];
    $code = $saved['code'];
    $serviceDate = $saved['service_date'];
    $result = $saved['result'];

    unset($_SESSION['coding_result']);
}

$stmt = $pdo->prepare("
    SELECT
        cv.*,
        u.full_name

    FROM coding_validations cv

    INNER JOIN users u
        ON u.id = cv.user_id

    WHERE cv.organization_id = ?

    ORDER BY cv.id DESC
    LIMIT 50
");

$stmt->execute([
    $user['organization_id']
]);

$history = $stmt->fetchAll();

require __DIR__ . '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/coding.css">

<section class="welcome-section">

    <div>

        <div class="eyebrow">
            INTELLIGENT CODING ENGINE
        </div>

        <h1>Smart Coding Validator</h1>

        <p>
            Detect local coding errors before charge entry.
        </p>

    </div>

    <a href="index.php" class="secondary-btn">

        <i data-lucide="arrow-left"></i>
        Coding Center

    </a>

</section>

<div class="coding-notice">

    <i data-lucide="info"></i>

    <div>

        <strong>Rule-Based Local Validation</strong>

        <p>
            This engine checks local code format,
            availability, status and dates.
            It does not establish medical necessity
            or payer acceptance.
        </p>

    </div>

</div>

<?php if ($errors): ?>

    <div class="module-alert error-alert">

        <ul>

            <?php foreach ($errors as $error): ?>

                <li><?= e($error) ?></li>

            <?php endforeach; ?>

        </ul>

    </div>

<?php endif; ?>

<section class="panel coding-section">

    <div class="panel-heading">

        <div>

            <h3>Code Validation Engine</h3>

            <p>Enter code information to analyze</p>

        </div>

    </div>

    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= e($_SESSION['csrf_token']) ?>">

        <div class="form-grid">

            <div class="module-field">

                <label>Code System</label>

                <select name="code_type" required>

                    <?php foreach ($types as $key => $label): ?>

                        <option value="<?= e($key) ?>"
                            <?= $type === $key
                                ? 'selected' : '' ?>>

                            <?= e($label) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="module-field">

                <label>Medical Code</label>

                <input type="text"
                       name="code"
                       maxlength="15"
                       value="<?= e($code) ?>"
                       placeholder="Example: I10"
                       required>

            </div>

            <div class="module-field">

                <label>Date of Service</label>

                <input type="date"
                       name="service_date"
                       value="<?= e($serviceDate) ?>"
                       required>

            </div>

        </div>

        <div class="form-actions">

            <button type="submit" class="primary-btn">

                <i data-lucide="scan-line"></i>
                Validate Medical Code

            </button>

        </div>

    </form>

</section>

<?php if ($result): ?>

    <section class="coding-result <?= e(
        $result['result']
    ) ?>">

        <div class="coding-result-icon">

            <i data-lucide="<?= $result['result'] === 'valid'
                ? 'shield-check'
                : 'alert-triangle' ?>"></i>

        </div>

        <div>

            <div class="eyebrow">
                LOCAL VALIDATION RESULT
            </div>

            <h2>

                <?= $result['result'] === 'valid'
                    ? 'Local Checks Passed'
                    : (
                        $result['result'] === 'warning'
                        ? 'Manual Review Required'
                        : 'Validation Failed'
                    ) ?>

            </h2>

            <p>

                <?= e($code) ?> —

                <?= e($result['message']) ?>

            </p>

            <small>

                Service Date:

                <?= e(usDate($serviceDate)) ?>

            </small>

        </div>

    </section>

<?php endif; ?>

<section class="panel">

    <div class="panel-heading">

        <div>

            <h3>Validation History</h3>

            <p>Recent coding validation activities</p>

        </div>

    </div>

    <div class="table-responsive">

        <table class="data-table">

            <thead>

                <tr>
                    <th>Code</th>
                    <th>System</th>
                    <th>Service Date</th>
                    <th>Result</th>
                    <th>Validated By</th>
                    <th>Timestamp (UTC)</th>
                </tr>

            </thead>

            <tbody>

                <?php foreach ($history as $item): ?>

                    <tr>

                        <td>

                            <span class="medical-code">
                                <?= e($item['code']) ?>
                            </span>

                        </td>

                        <td>
                            <?= e($types[$item['code_type']]) ?>
                        </td>

                        <td>
                            <?= e(usDate($item['service_date'])) ?>
                        </td>

                        <td>

                            <span class="validation-tag <?= e(
                                $item['result']
                            ) ?>">

                                <?= e(ucfirst($item['result'])) ?>

                            </span>

                        </td>

                        <td><?= e($item['full_name']) ?></td>

                        <td><?= e($item['created_at']) ?></td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$history): ?>

                    <tr>

                        <td colspan="6">

                            <div class="empty-state">

                                <h4>No validation history</h4>

                                <p>
                                    Validate your first medical code.
                                </p>

                            </div>

                        </td>

                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>