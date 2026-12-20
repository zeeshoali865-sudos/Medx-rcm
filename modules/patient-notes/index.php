<?php

declare(strict_types=1);

require_once __DIR__
    . '/../../config/patient-note-functions.php';

requirePermission('patient_notes.view');

$pnUser = requireLogin();

$pnManage = hasPermission('patient_notes.manage');

$pnPatientId = (int) ($_GET['patient_id'] ?? 0);

$pnPatient = $pnPatientId
    ? paPatient($pnPatientId)
    : null;

$pnError = '';

$pnSuccess = $_SESSION['patient_note_success'] ?? '';

unset($_SESSION['patient_note_success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    requirePermission('patient_notes.manage');

    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    if (!$pnPatient) {
        http_response_code(400);
        exit('Select a patient.');
    }

    try {

        pnSave($pnPatient, $_POST);

        $_SESSION['patient_note_success'] =
            'Patient note saved successfully.';

        header(
            'Location: index.php?patient_id='
            . $pnPatientId
        );

        exit;

    } catch (PDOException $ex) {

        error_log($ex->getMessage());

        $pnError = 'Database operation failed.';

    } catch (RuntimeException $ex) {

        $pnError = $ex->getMessage();

    } catch (Throwable $ex) {

        error_log($ex->getMessage());

        $pnError = 'Unable to save patient note.';
    }
}

$pnPatients = paQuery(
    "SELECT id, practice_id, first_name,
            last_name, patient_number
     FROM patients
     WHERE organization_id = ?
     AND status = 'active'
     ORDER BY first_name, last_name",
    [$pnUser['organization_id']]
)->fetchAll();

$pnPatients = array_filter(
    $pnPatients,
    fn($p) => canAccessPractice(
        (int) $p['practice_id']
    )
);

$pnRows = $pnPatient
    ? pnList($pnPatient)
    : [];

$pnTimezone = 'America/New_York';

if ($pnPatient) {

    $pnTimezone = paQuery(
        "SELECT timezone FROM practices
         WHERE organization_id = ?
         AND id = ?",
        [
            $pnUser['organization_id'],
            $pnPatient['practice_id']
        ]
    )->fetchColumn() ?: 'America/New_York';
}

try {
    $pnZone = new DateTimeZone($pnTimezone);
} catch (Throwable $ex) {
    $pnZone = new DateTimeZone('America/New_York');
}

header('Cache-Control: no-store, private');

$pageTitle = 'Patient Notes Center';

require __DIR__ . '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= e(BASE_URL) ?>assets/css/documents.css">

<link rel="stylesheet"
      href="<?= e(BASE_URL) ?>assets/css/document-management.css">

<link rel="stylesheet"
      href="<?= e(BASE_URL) ?>assets/css/patient-notes.css">

<div class="doc-workspace">

    <?php if ($pnPatient): ?>

        <a class="doc-back"
           href="../patients/view.php?id=<?= $pnPatientId ?>&tab=notes">

            <i data-lucide="arrow-left"></i>
            Back to Patient Account

        </a>

    <?php endif; ?>

    <section class="doc-hero">

        <div class="doc-icon">
            <i data-lucide="notebook-pen"></i>
        </div>

        <div class="dm-hero-info">

            <small>PATIENT ACCOUNT 360°</small>

            <h1>Patient Notes Center</h1>

            <p>
                Billing notes, follow-ups and account activity.
            </p>

        </div>

    </section>

    <?php if ($pnSuccess): ?>

        <div class="dm-success">
            <?= e($pnSuccess) ?>
        </div>

    <?php endif; ?>

    <?php if ($pnError): ?>

        <div class="doc-error">
            <?= e($pnError) ?>
        </div>

    <?php endif; ?>

    <section class="doc-panel">

        <h2>Select Patient</h2>

        <form method="GET" class="doc-form">

            <div class="doc-field">

                <label>Patient Account</label>

                <select name="patient_id" required>

                    <option value="">Select Patient</option>

                    <?php foreach ($pnPatients as $p): ?>

                        <option
                            value="<?= (int) $p['id'] ?>"
                            <?= $pnPatientId === (int) $p['id']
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

    <?php if ($pnPatient && $pnManage): ?>

        <section class="doc-panel">

            <div class="dm-heading">

                <div>

                    <h2>Add Patient Note</h2>

                    <p>
                        <?= e(
                            $pnPatient['first_name'] . ' ' .
                            $pnPatient['last_name']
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

                        <label>Note Type</label>

                        <select name="note_type" required>

                            <?php foreach (pnTypes() as $type): ?>

                                <option
                                    value="<?= e($type) ?>"
                                    <?= ($_POST['note_type'] ?? '')
                                        === $type ? 'selected' : '' ?>>

                                    <?= e(paLabel($type)) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="doc-field">

                        <label>Priority</label>

                        <select name="priority">

                            <?php foreach (pnPriorities() as $priority): ?>

                                <option
                                    value="<?= e($priority) ?>"
                                    <?= ($_POST['priority'] ?? 'normal')
                                        === $priority ? 'selected' : '' ?>>

                                    <?= e(paLabel($priority)) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                </div>

                <div class="doc-field">

                    <label>Note Title *</label>

                    <input type="text"
                           name="note_title"
                           maxlength="200"
                           value="<?= e($_POST['note_title'] ?? '') ?>"
                           placeholder="Enter note title"
                           required>

                </div>

                <div class="doc-field">

                    <label>Note Content *</label>

                    <textarea name="note_content"
                              rows="6"
                              maxlength="10000"
                              placeholder="Enter patient account notes..."
                              required><?= e($_POST['note_content'] ?? '') ?></textarea>

                </div>

                <label class="pn-pin-option">

                    <input type="checkbox"
                           name="is_pinned"
                           value="1"
                           <?= isset($_POST['is_pinned'])
                               ? 'checked' : '' ?>>

                    <i data-lucide="pin"></i>

                    Pin this note to the top

                </label>

                <div class="doc-actions">

                    <button type="submit"
                            class="doc-btn doc-primary">

                        <i data-lucide="save"></i>
                        Save Patient Note

                    </button>

                </div>

            </form>

        </section>

    <?php endif; ?>

    <?php if ($pnPatient): ?>

        <section class="doc-panel">

            <div class="dm-heading">

                <div>

                    <h2>Patient Notes History</h2>

                    <p><?= count($pnRows) ?> displayed notes</p>

                </div>

                <i data-lucide="history"></i>

            </div>

            <?php if (!$pnRows): ?>

                <div class="dm-empty">

                    <i data-lucide="notebook-pen"></i>

                    <h3>No Patient Notes</h3>

                    <p>Saved account notes will appear here.</p>

                </div>

            <?php endif; ?>

            <div class="pn-list">

                <?php foreach ($pnRows as $note): ?>

                    <?php

                    $pnDate = new DateTimeImmutable(
                        $note['created_at'],
                        new DateTimeZone('UTC')
                    );

                    $pnDate = $pnDate->setTimezone($pnZone);

                    ?>

                    <article class="pn-card pn-<?= e($note['priority']) ?>">

                        <div class="pn-card-header">

                            <div>

                                <span class="pn-type">
                                    <?= e(paLabel($note['note_type'])) ?>
                                </span>

                                <h3>

                                    <?php if ($note['is_pinned']): ?>

                                        <i data-lucide="pin"></i>

                                    <?php endif; ?>

                                    <?= e($note['note_title']) ?>

                                </h3>

                            </div>

                            <span class="pn-priority">

                                <?= e(paLabel($note['priority'])) ?>

                            </span>

                        </div>

                        <div class="pn-content">

                            <?= nl2br(e($note['note_content'])) ?>

                        </div>

                        <div class="pn-footer">

                            <span>

                                <i data-lucide="user"></i>

                                <?= e($note['full_name']) ?>

                            </span>

                            <span>

                                <i data-lucide="clock"></i>

                                <?= e(
                                    $pnDate->format(
                                        'm/d/Y h:i A T'
                                    )
                                ) ?>

                            </span>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        </section>

        <?php if (hasPermission('patient_timeline.view')): ?>

            <section class="doc-panel">

                <div class="dm-heading">

                    <div>

                        <h2>Patient Activity Timeline</h2>

                        <p>View recorded account activity</p>

                    </div>

                    <i data-lucide="activity"></i>

                </div>

                <a class="doc-btn doc-primary"
                   href="../patients/view.php?id=<?= $pnPatientId ?>&tab=timeline">

                    <i data-lucide="history"></i>

                    Open Activity Timeline

                </a>

            </section>

        <?php endif; ?>

    <?php endif; ?>

    <div class="doc-security">

        <i data-lucide="shield-check"></i>

        MEDX SOFT — Integration Test Mode

    </div>

</div>

<?php

require __DIR__ . '/../../includes/footer.php';