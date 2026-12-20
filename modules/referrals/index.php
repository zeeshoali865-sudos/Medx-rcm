<?php

declare(strict_types=1);

require_once __DIR__
    . '/../../config/referral-functions.php';

requirePermission('referrals.view');

$rfUser = requireLogin();

$rfManage = hasPermission('referrals.manage');

$rfPatientId = (int) ($_GET['patient_id'] ?? 0);

$rfPatient = $rfPatientId
    ? paPatient($rfPatientId)
    : null;

$rfError = '';

$rfSuccess = $_SESSION['referral_success'] ?? '';

unset($_SESSION['referral_success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    requirePermission('referrals.manage');

    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    if (!$rfPatient) {
        http_response_code(400);
        exit('Select a patient.');
    }

    try {

        rfSave($rfPatient, $_POST);

        $_SESSION['referral_success'] =
            'Referral saved successfully.';

        header(
            'Location: index.php?patient_id='
            . $rfPatientId
        );

        exit;

    } catch (PDOException $ex) {

        error_log($ex->getMessage());

        $rfError = 'Database operation failed.';

    } catch (RuntimeException $ex) {

        $rfError = $ex->getMessage();

    } catch (Throwable $ex) {

        error_log($ex->getMessage());

        $rfError = 'Unable to save referral.';
    }
}

$rfPatients = paQuery(
    "SELECT id, practice_id, first_name,
            last_name, patient_number
     FROM patients
     WHERE organization_id = ?
     AND status = 'active'
     ORDER BY first_name, last_name",
    [$rfUser['organization_id']]
)->fetchAll();

$rfPatients = array_filter(
    $rfPatients,
    fn($p) => canAccessPractice(
        (int) $p['practice_id']
    )
);

$rfPolicies = $rfPatient
    ? paQuery(
        "SELECT i.id, i.member_id, p.payer_name
         FROM patient_insurances i
         INNER JOIN payers p
             ON p.id = i.payer_id
             AND p.organization_id = i.organization_id
         WHERE i.organization_id = ?
         AND i.practice_id = ?
         AND i.patient_id = ?
         AND i.status = 'active'",
        paParams($rfPatient)
    )->fetchAll()
    : [];

$rfRows = $rfPatient
    ? paQuery(
        "SELECT *
         FROM patient_referrals
         WHERE organization_id = ?
         AND practice_id = ?
         AND patient_id = ?
         ORDER BY id DESC LIMIT 300",
        paParams($rfPatient)
    )->fetchAll()
    : [];

header('Cache-Control: no-store, private');

$pageTitle = 'Referral Management Center';

require __DIR__ . '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= e(BASE_URL) ?>assets/css/documents.css">

<link rel="stylesheet"
      href="<?= e(BASE_URL) ?>assets/css/document-management.css">

<div class="doc-workspace">

    <?php if ($rfPatient): ?>

        <a class="doc-back"
           href="../patients/view.php?id=<?= $rfPatientId ?>&tab=referrals">

            <i data-lucide="arrow-left"></i>
            Back to Patient Account

        </a>

    <?php endif; ?>

    <section class="doc-hero">

        <div class="doc-icon">
            <i data-lucide="file-check"></i>
        </div>

        <div class="dm-hero-info">

            <small>PATIENT ACCOUNT 360°</small>

            <h1>Referral Management Center</h1>

            <p>
                Manage provider referrals and validity.
            </p>

        </div>

        <span class="dm-badge dm-blue">
            Simulation
        </span>

    </section>

    <?php if ($rfSuccess): ?>

        <div class="dm-success">
            <?= e($rfSuccess) ?>
        </div>

    <?php endif; ?>

    <?php if ($rfError): ?>

        <div class="doc-error">
            <?= e($rfError) ?>
        </div>

    <?php endif; ?>

    <section class="doc-panel">

        <h2>Select Patient</h2>

        <form method="GET" class="doc-form">

            <div class="doc-field">

                <label>Patient Account</label>

                <select name="patient_id" required>

                    <option value="">Select Patient</option>

                    <?php foreach ($rfPatients as $p): ?>

                        <option
                            value="<?= (int) $p['id'] ?>"
                            <?= $rfPatientId === (int) $p['id']
                                ? 'selected' : '' ?>>

                            <?= e(
                                $p['first_name'] . ' ' .
                                $p['last_name'] . ' — ' .
                                $p['patient_number']
                            ) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="doc-actions">

                <button type="submit"
                        class="doc-btn doc-primary">

                    Load Patient

                </button>

            </div>

        </form>

    </section>

    <?php if ($rfPatient && $rfManage): ?>

        <section class="doc-panel">

            <div class="dm-heading">

                <div>
                    <h2>Add New Referral</h2>
                    <p>
                        <?= e(
                            $rfPatient['first_name'] . ' ' .
                            $rfPatient['last_name']
                        ) ?>
                    </p>
                </div>

                <i data-lucide="file-plus"></i>

            </div>

            <form method="POST" class="doc-form">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e($_SESSION['csrf_token']) ?>">

                <div class="doc-grid">

                    <div class="doc-field">

                        <label>Insurance Policy</label>

                        <select name="insurance_id">

                            <option value="">
                                No Insurance Selected
                            </option>

                            <?php foreach ($rfPolicies as $policy): ?>

                                <option
                                    value="<?= (int) $policy['id'] ?>"
                                    <?= (int) ($_POST['insurance_id'] ?? 0)
                                        === (int) $policy['id']
                                        ? 'selected' : '' ?>>

                                    <?= e(
                                        $policy['payer_name'] . ' — ' .
                                        $policy['member_id']
                                    ) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <?php foreach (rfFields() as $field => $limit): ?>

                        <?php if ($limit > 200) continue; ?>

                        <div class="doc-field">

                            <label><?= e(paLabel($field)) ?></label>

                            <input type="text"
                                   name="<?= e($field) ?>"
                                   maxlength="<?= $limit ?>"
                                   value="<?= e($_POST[$field] ?? '') ?>"
                                   <?= in_array($field, [
                                       'referring_provider_name',
                                       'receiving_provider_name'
                                   ], true) ? 'required' : '' ?>>

                        </div>

                    <?php endforeach; ?>

                    <?php foreach ([
                        'referral_date',
                        'effective_date',
                        'expiration_date'
                    ] as $field): ?>

                        <div class="doc-field">

                            <label><?= e(paLabel($field)) ?></label>

                            <input type="date"
                                   name="<?= e($field) ?>"
                                   value="<?= e(
                                       $_POST[$field] ??
                                       ($field === 'referral_date'
                                           ? date('Y-m-d') : '')
                                   ) ?>"
                                   <?= $field === 'referral_date'
                                       ? 'required' : '' ?>>

                        </div>

                    <?php endforeach; ?>

                    <div class="doc-field">

                        <label>Authorized Visits</label>

                        <input type="number"
                               name="authorized_visits"
                               min="1"
                               max="100000"
                               value="<?= e($_POST['authorized_visits'] ?? '') ?>">

                    </div>

                    <div class="doc-field">

                        <label>Status</label>

                        <select name="status">

                            <?php foreach (rfStatuses() as $status): ?>

                                <option
                                    value="<?= e($status) ?>"
                                    <?= ($_POST['status'] ?? 'pending')
                                        === $status ? 'selected' : '' ?>>

                                    <?= e(paLabel($status)) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                </div>

                <?php foreach (['referral_reason', 'notes'] as $field): ?>

                    <div class="doc-field">

                        <label><?= e(paLabel($field)) ?></label>

                        <textarea name="<?= e($field) ?>"
                                  rows="3"
                                  maxlength="5000"><?= e($_POST[$field] ?? '') ?></textarea>

                    </div>

                <?php endforeach; ?>

                <div class="doc-actions">

                    <button type="submit"
                            class="doc-btn doc-primary">

                        <i data-lucide="save"></i>
                        Save Referral

                    </button>

                </div>

            </form>

        </section>

    <?php endif; ?>

    <?php if ($rfPatient): ?>

        <section class="doc-panel">

            <div class="dm-heading">

                <div>

                    <h2>Referral Records</h2>

                    <p><?= count($rfRows) ?> displayed records</p>

                </div>

                <i data-lucide="clipboard-list"></i>

            </div>

            <?php if (!$rfRows): ?>

                <div class="dm-empty">

                    <i data-lucide="file-check"></i>

                    <h3>No Referrals Found</h3>

                </div>

            <?php else: ?>

                <div class="dm-table-wrap">

                    <table class="dm-table">

                        <thead>

                            <tr>
                                <th>Referral No.</th>
                                <th>Referring Provider</th>
                                <th>Receiving Provider</th>
                                <th>Specialty</th>
                                <th>Effective</th>
                                <th>Expiration</th>
                                <th>Visits</th>
                                <th>Status</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($rfRows as $row): ?>

                                <tr>

                                    <td>
                                        <?= e(
                                            $row['referral_number']
                                            ?: $row['referral_reference']
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= e($row['referring_provider_name']) ?>
                                    </td>

                                    <td>
                                        <?= e($row['receiving_provider_name']) ?>
                                    </td>

                                    <td>
                                        <?= e($row['specialty'] ?? '—') ?>
                                    </td>

                                    <td>
                                        <?= e(usDate($row['effective_date'])) ?>
                                    </td>

                                    <td>
                                        <?= e(usDate($row['expiration_date'])) ?>
                                    </td>

                                    <td>
                                        <?= e($row['authorized_visits'] ?? '—') ?>
                                    </td>

                                    <td>

                                        <span class="dm-badge dm-<?= $row['status'] === 'active' ? 'green' : 'amber' ?>">

                                            <?= e(paLabel($row['status'])) ?>

                                        </span>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>

    <?php endif; ?>

    <div class="doc-security">

        <i data-lucide="shield-check"></i>

        MEDX SOFT — Integration Test Mode

    </div>

</div>

<?php

require __DIR__ . '/../../includes/footer.php';