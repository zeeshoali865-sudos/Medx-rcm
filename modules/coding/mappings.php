<?php

declare(strict_types=1);

// Enable detailed errors on localhost only.
$isLocal = in_array(
    $_SERVER['REMOTE_ADDR'] ?? '',
    ['127.0.0.1', '::1'],
    true
);

ini_set('display_errors', $isLocal ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

try {

    require_once __DIR__ .
        '/../../config/coding-functions.php';

    requirePermission('coding.manage');

    $user = requireLogin();

} catch (Throwable $exception) {

    error_log($exception->getMessage());

    http_response_code(500);

    exit(
        $isLocal
            ? htmlspecialchars(
                $exception->getMessage(),
                ENT_QUOTES,
                'UTF-8'
            )
            : 'Unable to initialize Coding Mapping.'
    );
}

$pageTitle = 'Diagnosis & Procedure Mapping';

$errors = [];
$diagnoses = [];
$procedures = [];
$mappings = [];

$databaseReady = true;

$diagnosisId = 0;
$procedureId = 0;
$notes = '';
$status = 'active';

$organizationId = (int) $user['organization_id'];

// ==========================================
// LOAD DATABASE RECORDS
// ==========================================

try {

    $stmt = $pdo->prepare("
        SELECT
            id,
            code_type,
            code,
            description
        FROM medical_codes
        WHERE organization_id = ?
          AND status = 'active'
          AND code_type IN ('icd10', 'cpt', 'hcpcs')
        ORDER BY code
    ");

    $stmt->execute([$organizationId]);

    foreach ($stmt->fetchAll() as $item) {

        if ($item['code_type'] === 'icd10') {

            $diagnoses[] = $item;

        } else {

            $procedures[] = $item;
        }
    }

    $stmt = $pdo->prepare("
        SELECT
            m.id,
            m.diagnosis_code_id,
            m.procedure_code_id,
            m.notes,
            m.status,
            d.code AS diagnosis_code,
            d.description AS diagnosis_description,
            p.code AS procedure_code,
            p.description AS procedure_description

        FROM coding_mappings m

        INNER JOIN medical_codes d
            ON d.id = m.diagnosis_code_id
            AND d.organization_id = m.organization_id

        INNER JOIN medical_codes p
            ON p.id = m.procedure_code_id
            AND p.organization_id = m.organization_id

        WHERE m.organization_id = ?

        ORDER BY m.id DESC
        LIMIT 200
    ");

    $stmt->execute([$organizationId]);

    $mappings = $stmt->fetchAll();

} catch (Throwable $exception) {

    $databaseReady = false;

    error_log(
        'Coding Mapping Database Error: ' .
        $exception->getMessage()
    );

    $errors[] = $isLocal
        ? 'Database Error: ' . $exception->getMessage()
        : 'Unable to load coding associations.';
}

// ==========================================
// SAVE CODING ASSOCIATION
// ==========================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && $databaseReady
) {

    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {

        http_response_code(403);
        exit('Invalid security token.');
    }

    $diagnosisId = filter_var(
        $_POST['diagnosis_id'] ?? 0,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    ) ?: 0;

    $procedureId = filter_var(
        $_POST['procedure_id'] ?? 0,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    ) ?: 0;

    $notes = is_string($_POST['notes'] ?? null)
        ? trim($_POST['notes'])
        : '';

    $status = is_string($_POST['status'] ?? null)
        ? $_POST['status']
        : '';

    if ($diagnosisId <= 0) {

        $errors[] = 'Please select a diagnosis code.';
    }

    if ($procedureId <= 0) {

        $errors[] = 'Please select a procedure code.';
    }

    if (mb_strlen($notes) > 500) {

        $errors[] =
            'Review notes cannot exceed 500 characters.';
    }

    if (!in_array(
        $status,
        ['active', 'inactive'],
        true
    )) {

        $errors[] = 'Invalid mapping status.';
    }

    if (!$errors) {

        try {

            $pdo->beginTransaction();

            // Validate diagnosis.

            $stmt = $pdo->prepare("
                SELECT id
                FROM medical_codes
                WHERE id = ?
                  AND organization_id = ?
                  AND code_type = 'icd10'
                  AND status = 'active'
                FOR UPDATE
            ");

            $stmt->execute([
                $diagnosisId,
                $organizationId
            ]);

            if (!$stmt->fetchColumn()) {

                throw new RuntimeException(
                    'Selected diagnosis is unavailable.'
                );
            }

            // Validate procedure.

            $stmt = $pdo->prepare("
                SELECT id
                FROM medical_codes
                WHERE id = ?
                  AND organization_id = ?
                  AND code_type IN ('cpt', 'hcpcs')
                  AND status = 'active'
                FOR UPDATE
            ");

            $stmt->execute([
                $procedureId,
                $organizationId
            ]);

            if (!$stmt->fetchColumn()) {

                throw new RuntimeException(
                    'Selected procedure is unavailable.'
                );
            }

            // Insert or update existing association.

            $stmt = $pdo->prepare("
                INSERT INTO coding_mappings (
                    organization_id,
                    diagnosis_code_id,
                    procedure_code_id,
                    notes,
                    status
                )
                VALUES (?, ?, ?, ?, ?)

                ON DUPLICATE KEY UPDATE
                    notes = VALUES(notes),
                    status = VALUES(status)
            ");

            $stmt->execute([
                $organizationId,
                $diagnosisId,
                $procedureId,
                $notes !== '' ? $notes : null,
                $status
            ]);

            // Retrieve mapping ID.

            $stmt = $pdo->prepare("
                SELECT id
                FROM coding_mappings
                WHERE organization_id = ?
                  AND diagnosis_code_id = ?
                  AND procedure_code_id = ?
                LIMIT 1
            ");

            $stmt->execute([
                $organizationId,
                $diagnosisId,
                $procedureId
            ]);

            $mappingId = (int) $stmt->fetchColumn();

            codingAudit(
                'coding_mapping_saved',
                $mappingId
            );

            $pdo->commit();

            $_SESSION['mapping_success'] =
                'Coding association saved successfully.';

            header('Location: mappings.php');
            exit;

        } catch (Throwable $exception) {

            if ($pdo->inTransaction()) {

                $pdo->rollBack();
            }

            error_log(
                'Coding Mapping Save Error: ' .
                $exception->getMessage()
            );

            $errors[] = $isLocal
                ? 'Save Error: ' . $exception->getMessage()
                : 'Unable to save coding association.';
        }
    }
}

// ==========================================
// SUCCESS MESSAGE
// ==========================================

$success = $_SESSION['mapping_success'] ?? '';

unset($_SESSION['mapping_success']);

$activeMappings = 0;
$inactiveMappings = 0;

foreach ($mappings as $mapping) {

    if ($mapping['status'] === 'active') {

        $activeMappings++;

    } else {

        $inactiveMappings++;
    }
}

require __DIR__ . '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/coding.css">

<style>

.mapping-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 24px;
}

.mapping-section {
    margin-bottom: 24px;
}

.mapping-heading {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 24px;
    padding-bottom: 20px;
    border-bottom: 1px solid #26364a;
}

.mapping-heading h3 {
    color: #f1f5f9;
    font-size: 17px;
}

.mapping-heading p {
    color: #94a3b8;
    font-size: 12px;
    margin-top: 6px;
}

.mapping-notes {
    width: 100%;
    min-height: 90px;
    resize: vertical;
    padding: 12px;
    background: #0b1220;
    color: #f1f5f9;
    border: 1px solid #26364a;
    border-radius: 8px;
    font: inherit;
    outline: none;
}

.mapping-notes:focus {
    border-color: #2dd4bf;
}

.mapping-full-width {
    grid-column: 1 / -1;
}

.mapping-flow {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 18px;
    padding: 22px;
    margin-bottom: 24px;
    border: 1px solid #26364a;
    border-radius: 12px;
    background: #0b1220;
}

.mapping-flow-item {
    text-align: center;
    flex: 1;
}

.mapping-flow-item svg {
    width: 28px;
    height: 28px;
    color: #2dd4bf;
    margin-bottom: 10px;
}

.mapping-flow-item h4 {
    font-size: 14px;
    color: #f1f5f9;
}

.mapping-flow-item p {
    font-size: 11px;
    color: #94a3b8;
    margin-top: 6px;
}

.mapping-arrow {
    color: #2dd4bf;
}

.mapping-warning {
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
    background: #f59e0b12;
    border: 1px solid #f59e0b35;
    color: #fbbf24;
    font-size: 13px;
    line-height: 1.7;
}

.mapping-error {
    overflow-wrap: anywhere;
    white-space: normal;
}

@media (max-width: 1000px) {

    .mapping-stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 600px) {

    .mapping-stats {
        grid-template-columns: 1fr;
    }

    .mapping-flow {
        flex-direction: column;
    }

    .mapping-arrow {
        transform: rotate(90deg);
    }
}

</style>

<section class="welcome-section">

    <div>

        <div class="eyebrow">
            MEDX CODING INTELLIGENCE
        </div>

        <h1>Diagnosis & Procedure Mapping</h1>

        <p>
            Manage diagnosis and procedure review
            associations.
        </p>

    </div>

    <a href="index.php" class="secondary-btn">

        <i data-lucide="arrow-left"></i>
        Coding Center

    </a>

</section>

<!-- STATISTICS -->

<div class="mapping-stats">

    <article class="metric-card">

        <div class="feature-icon blue">
            <i data-lucide="clipboard-list"></i>
        </div>

        <p>Available Diagnoses</p>

        <h2><?= count($diagnoses) ?></h2>

    </article>

    <article class="metric-card">

        <div class="feature-icon teal">
            <i data-lucide="stethoscope"></i>
        </div>

        <p>Available Procedures</p>

        <h2><?= count($procedures) ?></h2>

    </article>

    <article class="metric-card">

        <div class="feature-icon green">
            <i data-lucide="git-merge"></i>
        </div>

        <p>Active Mappings (Displayed)</p>

        <h2><?= $activeMappings ?></h2>

    </article>

    <article class="metric-card">

        <div class="feature-icon amber">
            <i data-lucide="alert-circle"></i>
        </div>

        <p>Inactive Mappings (Displayed)</p>

        <h2><?= $inactiveMappings ?></h2>

    </article>

</div>

<!-- INFORMATION -->

<div class="coding-notice">

    <i data-lucide="info"></i>

    <div>

        <strong>Local Coding Associations</strong>

        <p>
            These associations support manual coding
            review. They do not establish medical
            necessity or guarantee payer approval.
        </p>

    </div>

</div>

<!-- SUCCESS MESSAGE -->

<?php if ($success): ?>

    <div class="module-alert success-alert">

        <?= e($success) ?>

    </div>

<?php endif; ?>

<!-- ERROR MESSAGES -->

<?php if ($errors): ?>

    <div class="module-alert error-alert mapping-error">

        <strong>Unable to complete the operation</strong>

        <ul>

            <?php foreach ($errors as $error): ?>

                <li><?= e($error) ?></li>

            <?php endforeach; ?>

        </ul>

    </div>

<?php endif; ?>

<?php if ($databaseReady): ?>

    <!-- WORKFLOW -->

    <div class="mapping-flow">

        <div class="mapping-flow-item">

            <i data-lucide="clipboard-list"></i>

            <h4>Diagnosis</h4>

            <p>ICD-10-CM Code</p>

        </div>

        <i data-lucide="arrow-right"
           class="mapping-arrow"></i>

        <div class="mapping-flow-item">

            <i data-lucide="git-merge"></i>

            <h4>Code Association</h4>

            <p>Manual Review Mapping</p>

        </div>

        <i data-lucide="arrow-right"
           class="mapping-arrow"></i>

        <div class="mapping-flow-item">

            <i data-lucide="stethoscope"></i>

            <h4>Procedure</h4>

            <p>CPT / HCPCS Code</p>

        </div>

    </div>

    <!-- CREATE ASSOCIATION -->

    <section class="panel mapping-section">

        <div class="mapping-heading">

            <div class="feature-icon teal">

                <i data-lucide="git-merge"></i>

            </div>

            <div>

                <h3>Create or Update Association</h3>

                <p>
                    Connect diagnosis and procedure
                    codes for coding review.
                </p>

            </div>

        </div>

        <?php if (!$diagnoses || !$procedures): ?>

            <div class="mapping-warning">

                No active diagnosis or procedure
                codes are available.

                Please add ICD-10-CM and CPT/HCPCS
                codes from the Medical Coding Center.

            </div>

        <?php endif; ?>

        <form method="POST" action="mappings.php">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e($_SESSION['csrf_token']) ?>">

            <div class="form-grid">

                <div class="module-field">

                    <label>Diagnosis Code *</label>

                    <select name="diagnosis_id" required>

                        <option value="">
                            Select Diagnosis
                        </option>

                        <?php foreach ($diagnoses as $item): ?>

                            <option
                                value="<?= (int) $item['id'] ?>"
                                <?= $diagnosisId === (int) $item['id']
                                    ? 'selected' : '' ?>>

                                <?= e(
                                    $item['code'] . ' - ' .
                                    $item['description']
                                ) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="module-field">

                    <label>Procedure Code *</label>

                    <select name="procedure_id" required>

                        <option value="">
                            Select Procedure
                        </option>

                        <?php foreach ($procedures as $item): ?>

                            <option
                                value="<?= (int) $item['id'] ?>"
                                <?= $procedureId === (int) $item['id']
                                    ? 'selected' : '' ?>>

                                <?= e(
                                    $item['code'] . ' - ' .
                                    $item['description']
                                ) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="module-field">

                    <label>Mapping Status</label>

                    <select name="status">

                        <option value="active"
                            <?= $status === 'active'
                                ? 'selected' : '' ?>>

                            Active

                        </option>

                        <option value="inactive"
                            <?= $status === 'inactive'
                                ? 'selected' : '' ?>>

                            Inactive

                        </option>

                    </select>

                </div>

                <div class="module-field mapping-full-width">

                    <label>Review Notes</label>

                    <textarea
                        name="notes"
                        class="mapping-notes"
                        maxlength="500"
                        placeholder="Enter coding review notes..."><?= e($notes) ?></textarea>

                </div>

            </div>

            <div class="form-actions">

                <a href="mappings.php"
                   class="secondary-btn">

                    <i data-lucide="refresh-cw"></i>
                    Reset

                </a>

                <button type="submit"
                        class="primary-btn"
                        <?= (!$diagnoses || !$procedures)
                            ? 'disabled' : '' ?>>

                    <i data-lucide="save"></i>

                    Save Association

                </button>

            </div>

        </form>

    </section>

    <!-- REGISTERED ASSOCIATIONS -->

    <section class="panel">

        <div class="panel-heading">

            <div>

                <h3>Registered Associations</h3>

                <p>
                    Diagnosis and procedure mappings
                </p>

            </div>

            <span class="record-count">

                <?= count($mappings) ?> displayed

            </span>

        </div>

        <div class="table-responsive">

            <table class="data-table">

                <thead>

                    <tr>

                        <th>Diagnosis</th>
                        <th>Procedure</th>
                        <th>Review Notes</th>
                        <th>Status</th>
                        <th>Actions</th>

                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($mappings as $item): ?>

                        <tr>

                            <td>

                                <span class="medical-code">

                                    <?= e($item['diagnosis_code']) ?>

                                </span>

                                <small class="coding-subtext">

                                    <?= e(
                                        $item['diagnosis_description']
                                    ) ?>

                                </small>

                            </td>

                            <td>

                                <span class="medical-code">

                                    <?= e($item['procedure_code']) ?>

                                </span>

                                <small class="coding-subtext">

                                    <?= e(
                                        $item['procedure_description']
                                    ) ?>

                                </small>

                            </td>

                            <td>

                                <?= e($item['notes'] ?: '—') ?>

                            </td>

                            <td>

                                <span class="status-tag <?= e(
                                    $item['status']
                                ) ?>">

                                    <?= e(
                                        ucfirst($item['status'])
                                    ) ?>

                                </span>

                            </td>

                            <td>

                                <button
                                    type="button"
                                    class="edit-btn mapping-edit"
                                    data-diagnosis="<?= (int) $item['diagnosis_code_id'] ?>"
                                    data-procedure="<?= (int) $item['procedure_code_id'] ?>"
                                    data-notes="<?= e($item['notes'] ?? '') ?>"
                                    data-status="<?= e($item['status']) ?>">

                                    <i data-lucide="pencil"></i>

                                    Edit

                                </button>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <?php if (!$mappings): ?>

                        <tr>

                            <td colspan="5">

                                <div class="empty-state">

                                    <i data-lucide="git-merge"></i>

                                    <h4>No associations created</h4>

                                    <p>
                                        Create your first diagnosis
                                        and procedure association.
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

<script>

document.addEventListener('DOMContentLoaded', function () {

    const form = document.querySelector(
        'form[action="mappings.php"]'
    );

    if (!form) {
        return;
    }

    document.querySelectorAll('.mapping-edit')
        .forEach(function (button) {

            button.addEventListener('click', function () {

                const diagnosis = form.querySelector(
                    '[name="diagnosis_id"]'
                );

                const procedure = form.querySelector(
                    '[name="procedure_id"]'
                );

                const diagnosisAvailable =
                    Array.from(diagnosis.options).some(
                        option =>
                            option.value === button.dataset.diagnosis
                    );

                const procedureAvailable =
                    Array.from(procedure.options).some(
                        option =>
                            option.value === button.dataset.procedure
                    );

                if (
                    !diagnosisAvailable ||
                    !procedureAvailable
                ) {

                    alert(
                        'This mapping contains an inactive code. ' +
                        'Review the Medical Coding Center first.'
                    );

                    return;
                }

                diagnosis.value =
                    button.dataset.diagnosis;

                procedure.value =
                    button.dataset.procedure;

                form.querySelector(
                    '[name="notes"]'
                ).value = button.dataset.notes;

                form.querySelector(
                    '[name="status"]'
                ).value = button.dataset.status;

                form.scrollIntoView({
                    behavior: 'smooth',
                    block: 'center'
                });

            });

        });

});

</script>

<?php

require __DIR__ . '/../../includes/footer.php';

?>