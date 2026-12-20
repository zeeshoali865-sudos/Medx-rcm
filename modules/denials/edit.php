<?php

require_once __DIR__ . '/../../config/denial-functions.php';

$id = (int)($_GET['id'] ?? 0);

$d = getDenial($id);

if (!$d) {
    http_response_code(404);
    exit('Denial not found.');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Invalid security token.');
        }

        updateDenial($id, $_POST);

        header('Location: view.php?id=' . $id);
        exit;

    } catch (Throwable $e) {

        $error = $e instanceof PDOException
            ? 'Database update failed.'
            : $e->getMessage();
    }
}

$pageTitle = 'Update Denial';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/denials.css">

<div class="denial-hero">

    <div>
        <span class="denial-eyebrow">WORKFLOW MANAGEMENT</span>
        <h1>Update Denial</h1>
        <p><?= e($d['denial_number']) ?></p>
    </div>

</div>

<?php if ($error): ?>

    <div class="module-alert error-alert"><?= e($error) ?></div>

<?php endif; ?>

<form method="POST" class="denial-panel">

    <input type="hidden"
           name="csrf_token"
           value="<?= e($_SESSION['csrf_token']) ?>">

    <div class="denial-form-grid">

        <div class="module-field">

            <label>Workflow Status</label>

            <select name="status" required>

                <?php foreach ([
                    'new',
                    'in_review',
                    'correction_required',
                    'appeal_pending',
                    'payer_review'
                ] as $status): ?>

                    <option value="<?= e($status) ?>"
                        <?= $d['status'] === $status ? 'selected' : '' ?>>

                        <?= e(denialLabel($status)) ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="module-field">

            <label>Appeal Deadline</label>

            <input type="date"
                   name="appeal_deadline"
                   value="<?= e($d['appeal_deadline']) ?>">

        </div>

        <div class="module-field">

            <label>Next Follow-up Date</label>

            <input type="date"
                   name="next_followup_date"
                   value="<?= e($d['next_followup_date']) ?>">

        </div>

    </div>

    <div class="module-field denial-space">

        <label>Resolution Notes</label>

        <textarea name="resolution_notes"
                  class="denial-input"
                  maxlength="2000"
                  rows="5"><?= e($d['resolution_notes']) ?></textarea>

    </div>

    <div class="denial-actions">

        <a href="view.php?id=<?= $id ?>" class="secondary-btn">
            Cancel
        </a>

        <button class="primary-btn" type="submit">
            Save Changes
        </button>

    </div>

</form>

<?php require __DIR__ . '/../../includes/footer.php'; ?>