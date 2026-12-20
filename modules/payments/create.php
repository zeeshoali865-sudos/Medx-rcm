<?php

require_once __DIR__ . '/../../config/payment-functions.php';

requirePermission('payments.manage');

$claims = paymentClaims();

$claimId = (int)($_POST['claim_id'] ?? $_GET['claim_id'] ?? 0);

$mode = ($_POST['mode'] ?? $_GET['mode'] ?? '') === 'era'
    ? 'era'
    : 'manual';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Invalid security token.');
        }

        $id = postClaimPayment($_POST);

        header('Location: view.php?id=' . $id);
        exit;

    } catch (Throwable $e) {

        if ($e instanceof PDOException) {
            error_log($e->getMessage());
            $error = 'Database error. Payment was not posted.';
        } else {
            $error = $e->getMessage();
        }
    }
}

$pageTitle = $mode === 'era'
    ? 'Simulated ERA Posting'
    : 'Post Payment';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/payments.css">

<div class="payment-hero">

    <div>
        <span class="payment-eyebrow">REVENUE MANAGEMENT</span>

        <h1><?= e($pageTitle) ?></h1>

        <p>Allocate payments and reconcile service line balances.</p>
    </div>

    <a href="index.php" class="secondary-btn">
        Back to Payments
    </a>

</div>

<?php if ($error): ?>

    <div class="module-alert error-alert">
        <?= e($error) ?>
    </div>

<?php endif; ?>

<?php if ($mode === 'era'): ?>

    <div class="payment-notice">
        <i data-lucide="info"></i>
        Test ERA simulation. No actual payer or clearinghouse connection.
    </div>

<?php endif; ?>

<form method="POST" id="paymentForm">

    <input type="hidden"
           name="csrf_token"
           value="<?= e($_SESSION['csrf_token']) ?>">

    <input type="hidden" name="mode" value="<?= e($mode) ?>">

    <div class="payment-section">

        <h2>Payment Information</h2>

        <div class="payment-form-grid">

            <div class="module-field">

                <label>Select Claim *</label>

                <select name="claim_id" id="paymentClaim" required>

                    <option value="">Select eligible claim</option>

                    <?php foreach ($claims as $claim): ?>

                        <option
                            value="<?= (int)$claim['id'] ?>"
                            <?= $claimId === (int)$claim['id']
                                ? 'selected' : '' ?>
                        >
                            <?= e($claim['claim_number']) ?> |
                            <?= e($claim['patient_name']) ?> |
                            <?= paymentMoney($claim['outstanding_balance']) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="module-field">

                <label>Payment Source *</label>

                <select name="payment_source"
                        id="paymentSource" required>

                    <option value="insurance">Insurance</option>

                    <?php if ($mode !== 'era'): ?>

                        <option value="patient"
                            <?= ($_POST['payment_source'] ?? '') === 'patient'
                                ? 'selected' : '' ?>>
                            Patient
                        </option>

                    <?php endif; ?>

                </select>

            </div>

            <div class="module-field">

                <label>Payment Method *</label>

                <select name="payment_method" required>

                    <?php foreach ([
                        'eft' => 'EFT',
                        'check' => 'Check',
                        'cash' => 'Cash',
                        'card' => 'Card',
                        'other' => 'Other'
                    ] as $key => $label): ?>

                        <option value="<?= e($key) ?>"
                            <?= ($_POST['payment_method'] ?? 'eft') === $key
                                ? 'selected' : '' ?>>
                            <?= e($label) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="module-field">

                <label>Reference / Trace Number *</label>

                <input type="text"
                       name="reference_number"
                       maxlength="100"
                       value="<?= e($_POST['reference_number'] ?? '') ?>"
                       placeholder="DEMO-EFT-10001"
                       required>

            </div>

            <div class="module-field">

                <label>Payment Date *</label>

                <input type="date"
                       name="payment_date"
                       value="<?= e(
                           $_POST['payment_date'] ??
                           (new DateTimeImmutable(
                               'now',
                               new DateTimeZone('America/New_York')
                           ))->format('Y-m-d')
                       ) ?>"
                       required>

            </div>

        </div>

    </div>

    <div class="payment-section">

        <h2>Service Line Allocation</h2>

        <div id="paymentClaimSummary" class="payment-notice">
            Select a claim to load its service lines.
        </div>

        <div class="table-responsive">

            <table class="data-table allocation-table">

                <thead>
                    <tr>
                        <th>Procedure</th>
                        <th>Remaining</th>
                        <th>Patient Balance</th>
                        <th>Allowed</th>
                        <th>Paid</th>
                        <th>CO-45</th>
                        <th>Copay</th>
                        <th>Deductible</th>
                        <th>Coinsurance</th>
                        <th>Expected Payer Payment</th>
                    </tr>
                </thead>

                <tbody id="paymentLines"></tbody>

            </table>

        </div>

        <p class="payment-muted">
            Expected payer payment is optional. Enter the expected amount
            for this remittance only when known from a contract or fee agreement.
        </p>

    </div>

    <div class="payment-stats">

        <div class="payment-stat">
            <span>Total Payment</span>
            <h2 id="totalPayment">$0.00</h2>
        </div>

        <div class="payment-stat">
            <span>Total Adjustment</span>
            <h2 id="totalAdjustment">$0.00</h2>
        </div>

        <div class="payment-stat">
            <span>New Patient Responsibility</span>
            <h2 id="totalResponsibility">$0.00</h2>
        </div>

        <div class="payment-stat">
            <span>Estimated Remaining Balance</span>
            <h2 id="remainingBalance">$0.00</h2>
        </div>

    </div>

    <div class="payment-section">

        <div class="module-field">

            <label>Payment Notes</label>

            <textarea name="notes"
                      class="payment-input"
                      rows="4"
                      maxlength="1000"
                      placeholder="Enter payment notes..."><?= e($_POST['notes'] ?? '') ?></textarea>

        </div>

        <div class="payment-actions">

            <a href="index.php" class="secondary-btn">
                Cancel
            </a>

            <button type="submit"
                    id="postPaymentButton"
                    class="primary-btn"
                    disabled>

                <i data-lucide="check-circle"></i>

                <?= $mode === 'era'
                    ? 'Post Simulated ERA'
                    : 'Confirm Payment' ?>

            </button>

        </div>

    </div>

</form>

<script src="<?= BASE_URL ?>assets/js/payments.js"></script>

<?php require __DIR__ . '/../../includes/footer.php'; ?>