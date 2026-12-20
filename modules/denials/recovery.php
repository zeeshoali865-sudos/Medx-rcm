<?php

require_once __DIR__ . '/../../config/denial-functions.php';

$id = (int)($_GET['id'] ?? 0);

$d = getDenial($id);

if (!$d) {
    http_response_code(404);
    exit('Denial unavailable.');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Invalid security token.');
        }

        recordDenialRecovery($id, $_POST);

        header('Location: view.php?id=' . $id);
        exit;

    } catch (Throwable $e) {

        $error = $e instanceof PDOException
            ? 'Recovery allocation failed or already exists.'
            : $e->getMessage();
    }
}

$payments = claimQuery("
    SELECT p.*,

        p.payment_amount - COALESCE((
            SELECT SUM(r.recovered_amount)
            FROM denial_recoveries r
            WHERE r.organization_id = p.organization_id
              AND r.payment_id = p.id
        ), 0) AS available_amount

    FROM payments p
    WHERE p.organization_id = ?
      AND p.claim_id = ?
      AND p.payment_source = 'insurance'
      AND p.status = 'posted'
      AND p.payment_date >= ?
    ORDER BY p.id DESC
", [
    $d['organization_id'],
    $d['claim_id'],
    $d['denial_date']
])->fetchAll();

$recovered = denialRecoveryAmount($id);

$remaining = max(
    0,
    paymentCents($d['denial_amount']) -
    $recovered -
    paymentCents($d['written_off_amount'])
);

$pageTitle = 'Denial Recovery';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/denials.css">

<div class="denial-hero">

    <div>
        <span class="denial-eyebrow">REVENUE RECOVERY</span>
        <h1>Allocate Recovered Revenue</h1>
        <p><?= e($d['denial_number']) ?></p>
    </div>

</div>

<?php if ($error): ?>

    <div class="module-alert error-alert"><?= e($error) ?></div>

<?php endif; ?>

<div class="denial-stats">

    <div class="denial-stat">
        <span>Original Denied Amount</span>
        <h2><?= paymentMoney($d['denial_amount']) ?></h2>
    </div>

    <div class="denial-stat">
        <span>Recovered Amount</span>
        <h2><?= paymentMoney($recovered / 100) ?></h2>
    </div>

    <div class="denial-stat">
        <span>Remaining Denial Balance</span>
        <h2><?= paymentMoney($remaining / 100) ?></h2>
    </div>

</div>

<div class="denial-notice">

    Recovery allocation links an existing insurance payment.
    It does not post a second payment or reduce the claim balance twice.

</div>

<form method="POST" class="denial-panel">

    <input type="hidden"
           name="csrf_token"
           value="<?= e($_SESSION['csrf_token']) ?>">

    <div class="denial-form-grid">

        <div class="module-field">

            <label>Existing Insurance Payment</label>

            <select name="payment_id" required>

                <option value="">Select Payment</option>

                <?php foreach ($payments as $payment): ?>

                    <?php if ((float)$payment['available_amount'] > 0): ?>

                        <option value="<?= (int)$payment['id'] ?>">

                            <?= e($payment['payment_number']) ?> |
                            Available:
                            <?= paymentMoney($payment['available_amount']) ?>

                        </option>

                    <?php endif; ?>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="module-field">

            <label>Recovered Amount ($)</label>

            <input type="number"
                   name="amount"
                   min="0.01"
                   max="<?= paymentDecimal($remaining) ?>"
                   step="0.01"
                   required>

        </div>

        <div class="module-field">

            <label>Recovery Method</label>

            <select name="recovery_method">

                <option value="corrected_claim">Corrected Claim</option>
                <option value="appeal">Appeal</option>
                <option value="payer_reprocessing">Payer Reprocessing</option>
                <option value="other">Other</option>

            </select>

        </div>

    </div>

    <div class="module-field denial-space">

        <label>Recovery Notes</label>

        <textarea name="notes"
                  class="denial-input"
                  maxlength="1000"
                  rows="4"></textarea>

    </div>

    <div class="denial-actions">

        <a href="view.php?id=<?= $id ?>" class="secondary-btn">
            Cancel
        </a>

        <button type="submit" class="primary-btn"
            <?= $remaining === 0 ? 'disabled' : '' ?>>
            Allocate Recovery
        </button>

    </div>

</form>

<?php require __DIR__ . '/../../includes/footer.php'; ?>