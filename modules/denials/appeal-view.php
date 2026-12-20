<?php

require_once __DIR__ . '/../../config/denial-functions.php';

$id = (int)($_GET['id'] ?? 0);

[$scope, $params] = patientScope('d');

$params[] = $id;

$a = claimQuery("
    SELECT a.*, d.denial_number
    FROM denial_appeals a
    INNER JOIN denials d
        ON d.id = a.denial_id
        AND d.organization_id = a.organization_id
    WHERE $scope AND a.id = ?
", $params)->fetch();

if (!$a) {
    http_response_code(404);
    exit('Appeal not found.');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Invalid security token.');
        }

        denialTransaction(function () use ($a, $id) {

            $d = getDenial((int)$a['denial_id'], true);

            if (
                !$d ||
                !canAccessPractice((int)$d['practice_id'])
            ) {
                throw new RuntimeException('Access denied.');
            }

            $current = claimQuery("
                SELECT *
                FROM denial_appeals
                WHERE organization_id = ?
                  AND id = ?
                FOR UPDATE
            ", [$a['organization_id'], $id])->fetch();

            $action = (string)($_POST['action'] ?? '');

            $today = denialToday($d['timezone']);

            if (
                paymentCents($d['denial_amount']) -
                denialRecoveryAmount((int)$d['id']) -
                paymentCents($d['written_off_amount']) <= 0
            ) {
                throw new RuntimeException('Denial is financially resolved.');
            }

            if (
                $action === 'submit' &&
                $current['status'] === 'draft'
            ) {

                if (
                    !$d['appeal_deadline'] ||
                    $d['appeal_deadline'] < $today
                ) {
                    throw new RuntimeException(
                        'Verify a valid appeal deadline before simulation.'
                    );
                }

                if (
                    str_contains($current['appeal_letter'], '[Enter') ||
                    str_contains($current['appeal_letter'], '[List')
                ) {
                    throw new RuntimeException(
                        'Appeal contains unfinished template placeholders.'
                    );
                }

                claimQuery("
                    UPDATE denial_appeals
                    SET status = 'submitted',
                        submission_date = ?,
                        submission_method = 'other',
                        payer_reference = ?
                    WHERE organization_id = ?
                      AND id = ?
                ", [
                    $today,
                    denialNumber('SIM'),
                    $a['organization_id'],
                    $id
                ]);

                $newStatus = 'appeal_submitted';

            } elseif (
                in_array($action, [
                    'approved',
                    'partially_approved',
                    'rejected'
                ], true) &&
                in_array(
                    $current['status'],
                    ['submitted', 'under_review'],
                    true
                )
            ) {

                $message = denialText(
                    $_POST['response_message'] ?? '',
                    2000,
                    true
                );

                claimQuery("
                    UPDATE denial_appeals
                    SET status = ?,
                        response_date = ?,
                        response_message = ?
                    WHERE organization_id = ?
                      AND id = ?
                ", [
                    $action,
                    $today,
                    $message,
                    $a['organization_id'],
                    $id
                ]);

                $newStatus = $action === 'rejected'
                    ? 'in_review'
                    : 'payer_review';

            } else {

                throw new RuntimeException(
                    'Invalid appeal status transition.'
                );
            }

            claimQuery("
                UPDATE denials
                SET status = ?
                WHERE organization_id = ?
                  AND id = ?
            ", [
                $newStatus,
                $d['organization_id'],
                $d['id']
            ]);

            denialHistory(
                (int)$d['id'],
                $d['status'],
                $newStatus,
                'appeal_' . $action,
                'Simulated appeal workflow updated.'
            );
        });

        header('Location: appeal-view.php?id=' . $id);
        exit;

    } catch (Throwable $e) {

        $error = $e instanceof PDOException
            ? 'Appeal update failed.'
            : $e->getMessage();
    }
}

$pageTitle = 'Appeal Details';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/denials.css">

<div class="denial-hero">

    <div>
        <span class="denial-eyebrow">SIMULATED APPEAL TRACKING</span>
        <h1><?= e($a['appeal_number']) ?></h1>
        <p><?= e(denialLabel($a['status'])) ?></p>
    </div>

    <a href="appeals.php" class="secondary-btn">All Appeals</a>

</div>

<?php if ($error): ?>

    <div class="module-alert error-alert"><?= e($error) ?></div>

<?php endif; ?>

<div class="denial-notice">

    Simulation only. Appeal approval does not create a payment
    or automatically mark revenue as recovered.

</div>

<div class="denial-panel">

    <h2><?= e($a['appeal_subject']) ?></h2>

    <div class="denial-letter">
        <?= nl2br(e($a['appeal_letter'])) ?>
    </div>

</div>

<div class="denial-panel">

    <h2>Supporting Evidence</h2>

    <p><?= nl2br(e($a['supporting_evidence'] ?: 'None recorded.')) ?></p>

</div>

<div class="denial-panel">

    <h2>Appeal Actions</h2>

    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= e($_SESSION['csrf_token']) ?>">

        <?php if ($a['status'] === 'draft'): ?>

            <button type="submit"
                    name="action"
                    value="submit"
                    class="primary-btn">
                Simulate Appeal Submission
            </button>

        <?php elseif (in_array(
            $a['status'],
            ['submitted', 'under_review'],
            true
        )): ?>

            <div class="module-field">

                <label>Simulated Payer Response</label>

                <textarea name="response_message"
                          class="denial-input"
                          rows="4"
                          maxlength="2000"
                          required></textarea>

            </div>

            <div class="denial-actions">

                <button name="action"
                        value="approved"
                        class="primary-btn">
                    Approved
                </button>

                <button name="action"
                        value="partially_approved"
                        class="secondary-btn">
                    Partially Approved
                </button>

                <button name="action"
                        value="rejected"
                        class="secondary-btn">
                    Rejected
                </button>

            </div>

        <?php else: ?>

            <p><?= e(denialLabel($a['status'])) ?></p>

            <p><?= nl2br(e($a['response_message'])) ?></p>

        <?php endif; ?>

    </form>

    <div class="denial-actions">

        <a href="view.php?id=<?= (int)$a['denial_id'] ?>"
           class="secondary-btn">
            View Denial
        </a>

    </div>

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>