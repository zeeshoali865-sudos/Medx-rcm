<?php

require_once __DIR__ . '/../../config/denial-functions.php';

$id = (int)($_GET['id'] ?? 0);

$d = getDenial($id);

if (!$d) {
    http_response_code(404);
    exit('Denial not found.');
}

$error = '';

$template = "To: Payer Appeals Department\n\n"
    . "Subject: Request for Claim Reconsideration\n\n"
    . "Claim Number: " . $d['claim_number'] . "\n"
    . "Denial Reason: " . $d['group_code']
    . "-" . $d['reason_code'] . "\n"
    . "Denied Amount: " . paymentMoney($d['denial_amount']) . "\n\n"
    . "We request a review of the above claim.\n\n"
    . "Reason for reconsideration:\n"
    . "[Enter verified facts and applicable payer policy.]\n\n"
    . "Supporting documentation:\n"
    . "[List available supporting evidence.]\n\n"
    . "Please review the claim and provide a determination.\n\n"
    . "Sincerely,\n"
    . $d['practice_name'] . "\n"
    . "Billing Department\n\n"
    . "TEST SIMULATION - NOT FOR TRANSMISSION";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Invalid security token.');
        }

        $appealId = denialTransaction(function () use ($id) {

            global $pdo;

            $user = requireLogin();

            $d = getDenial($id, true);

            if (
                !$d ||
                !canAccessPractice((int)$d['practice_id']) ||
                paymentCents($d['denial_amount']) -
                    denialRecoveryAmount($id) -
                    paymentCents($d['written_off_amount']) <= 0
            ) {
                throw new RuntimeException('Denial is unavailable.');
            }

            $level = (string)($_POST['appeal_level'] ?? '');

            if (!in_array($level, [
                'first_level',
                'second_level',
                'external_review',
                'other'
            ], true)) {
                throw new RuntimeException('Invalid appeal level.');
            }

            $subject = denialText(
                $_POST['appeal_subject'] ?? '',
                200,
                true
            );

            $letter = denialText(
                $_POST['appeal_letter'] ?? '',
                12000,
                true
            );

            $evidence = denialText(
                $_POST['supporting_evidence'] ?? '',
                12000
            );

            claimQuery("
                INSERT INTO denial_appeals (
                    organization_id,
                    denial_id,
                    appeal_number,
                    appeal_level,
                    appeal_subject,
                    appeal_letter,
                    supporting_evidence,
                    created_by
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ", [
                $d['organization_id'],
                $id,
                denialNumber('APL'),
                $level,
                $subject,
                $letter,
                $evidence,
                $user['id']
            ]);

            $appealId = (int)$pdo->lastInsertId();

            claimQuery("
                UPDATE denials
                SET status = 'appeal_pending'
                WHERE organization_id = ?
                  AND id = ?
            ", [$d['organization_id'], $id]);

            denialHistory(
                $id,
                $d['status'],
                'appeal_pending',
                'appeal_created',
                'Test appeal draft prepared.'
            );

            return $appealId;
        });

        header('Location: appeal-view.php?id=' . $appealId);
        exit;

    } catch (Throwable $e) {

        $error = $e instanceof PDOException
            ? 'Appeal could not be saved.'
            : $e->getMessage();
    }
}

$pageTitle = 'Prepare Appeal';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/denials.css">

<div class="denial-hero">

    <div>
        <span class="denial-eyebrow">SMART APPEAL GENERATOR</span>
        <h1>Prepare Appeal Letter</h1>
        <p><?= e($d['denial_number']) ?></p>
    </div>

</div>

<?php if ($error): ?>

    <div class="module-alert error-alert"><?= e($error) ?></div>

<?php endif; ?>

<div class="denial-notice">

    Generated template does not establish medical necessity or payer eligibility.
    Replace placeholders with verified information.

</div>

<form method="POST" class="denial-panel">

    <input type="hidden"
           name="csrf_token"
           value="<?= e($_SESSION['csrf_token']) ?>">

    <div class="denial-form-grid">

        <div class="module-field">

            <label>Appeal Level</label>

            <select name="appeal_level">

                <option value="first_level">First Level</option>
                <option value="second_level">Second Level</option>
                <option value="external_review">External Review</option>
                <option value="other">Other</option>

            </select>

        </div>

        <div class="module-field">

            <label>Appeal Subject</label>

            <input type="text"
                   name="appeal_subject"
                   maxlength="200"
                   value="<?= e($_POST['appeal_subject'] ??
                       'Request for Claim Reconsideration') ?>"
                   required>

        </div>

    </div>

    <div class="module-field denial-space">

        <label>Appeal Letter</label>

        <textarea name="appeal_letter"
                  class="denial-input"
                  rows="22"
                  maxlength="12000"
                  required><?= e($_POST['appeal_letter'] ?? $template) ?></textarea>

    </div>

    <div class="module-field denial-space">

        <label>Supporting Evidence</label>

        <textarea name="supporting_evidence"
                  class="denial-input"
                  rows="5"
                  maxlength="12000"><?= e($_POST['supporting_evidence'] ?? '') ?></textarea>

    </div>

    <div class="denial-actions">

        <a href="view.php?id=<?= $id ?>" class="secondary-btn">
            Cancel
        </a>

        <button class="primary-btn" type="submit">
            Save Appeal Draft
        </button>

    </div>

</form>

<?php require __DIR__ . '/../../includes/footer.php'; ?>