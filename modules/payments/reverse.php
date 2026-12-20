<?php

require_once __DIR__ . '/../../config/payment-functions.php';

requirePermission('payments.manage');

$id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);

$payment = getPayment($id);

if (!$payment || !canAccessPractice((int)$payment['practice_id'])) {
    http_response_code(404);
    exit('Payment unavailable.');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Invalid security token.');
        }

        reverseClaimPayment(
            $id,
            (string)($_POST['reason'] ?? '')
        );

        header('Location: view.php?id=' . $id);
        exit;

    } catch (Throwable $e) {

        if ($e instanceof PDOException) {
            error_log($e->getMessage());
            $error = 'Database error. Reversal was not completed.';
        } else {
            $error = $e->getMessage();
        }
    }
}

$pageTitle = 'Reverse Payment';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/payments.css">

<div class="payment-hero">

    <div>
        <span class="payment-eyebrow">FINANCIAL CORRECTION</span>
        <h1>Reverse Payment</h1>
        <p><?= e($payment['payment_number']) ?></p>
    </div>

</div>

<?php if ($error): ?>

    <div class="module-alert error-alert">
        <?= e($error) ?>
    </div>

<?php endif; ?>

<div class="payment-section">

    <div class="payment-alert">

        <i data-lucide="alert-triangle"></i>

        <div>
            <strong>Financial Reversal</strong>

            <p>
                This action reverses the recorded payment and associated
                adjustments. Original transaction history will be preserved.
                It does not issue a real refund.
            </p>
        </div>

    </div>

    <div class="payment-detail-grid">

        <div>
            <span>Payment Amount</span>
            <strong><?= paymentMoney($payment['payment_amount']) ?></strong>
        </div>

        <div>
            <span>Adjustment Amount</span>
            <strong><?= paymentMoney($payment['adjustment_amount']) ?></strong>
        </div>

    </div>

    <form method="POST">

        <input type="hidden" name="id" value="<?= $id ?>">

        <input type="hidden"
               name="csrf_token"
               value="<?= e($_SESSION['csrf_token']) ?>">

        <div class="module-field">

            <label>Reversal Reason *</label>

            <textarea name="reason"
                      class="payment-input"
                      minlength="5"
                      maxlength="1000"
                      rows="5"
                      required
                      placeholder="Explain why this transaction is being reversed..."></textarea>

        </div>

        <div class="payment-actions">

            <a href="view.php?id=<?= $id ?>" class="secondary-btn">
                Cancel
            </a>

            <?php if ($payment['status'] === 'posted'): ?>

                <button type="submit" class="payment-danger-btn">
                    Confirm Reversal
                </button>

            <?php endif; ?>

        </div>

    </form>

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>