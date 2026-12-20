<?php

require_once __DIR__ . '/../../config/payment-functions.php';

requirePermission('payments.manage');

$id = (int)($_GET['id'] ?? 0);

$payment = getPayment($id);

if (!$payment) {
    http_response_code(404);
    exit('Payment not found.');
}

$lines = claimQuery("
    SELECT pl.*, cl.code_snapshot
    FROM payment_lines pl
    INNER JOIN claim_lines cl
        ON cl.id = pl.claim_line_id
        AND cl.organization_id = pl.organization_id
    WHERE pl.organization_id = ?
      AND pl.payment_id = ?
", [
    $payment['organization_id'],
    $id
])->fetchAll();

$reversal = claimQuery("
    SELECT *
    FROM payment_reversals
    WHERE organization_id = ?
      AND payment_id = ?
", [
    $payment['organization_id'],
    $id
])->fetch();

$era = claimQuery("
    SELECT era_number
    FROM era_records
    WHERE organization_id = ?
      AND batch_id = ?
", [
    $payment['organization_id'],
    $payment['batch_id']
])->fetchColumn();

$pageTitle = 'Payment Details';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/payments.css">

<div class="payment-hero">

    <div>
        <span class="payment-eyebrow">TRANSACTION DETAILS</span>
        <h1><?= e($payment['payment_number']) ?></h1>
        <p><?= e($payment['patient_name']) ?></p>
    </div>

    <a href="index.php" class="secondary-btn">
        Back to Payments
    </a>

</div>

<div class="payment-notice">

    <i data-lucide="info"></i>

    Transaction status:
    <?= e(ucfirst($payment['status'])) ?>.

    Balances below are historical posting values.

</div>

<div class="payment-stats">

    <?php foreach ([
        'Payment Amount' => $payment['payment_amount'],
        'Adjustments' => $payment['adjustment_amount'],
        'Assigned Patient Responsibility' => $payment['patient_responsibility'],
        'Balance After Posting' => $payment['balance_after']
    ] as $label => $amount): ?>

        <div class="payment-stat">
            <span><?= e($label) ?></span>
            <h2><?= paymentMoney($amount) ?></h2>
        </div>

    <?php endforeach; ?>

</div>

<div class="payment-section">

    <h2>Transaction Information</h2>

    <div class="payment-detail-grid">

        <?php foreach ([
            'Claim Number' => $payment['claim_number'],
            'Patient' => $payment['patient_name'],
            'Batch Number' => $payment['batch_number'],
            'Reference Number' => $payment['reference_number'],
            'Payment Source' => ucfirst($payment['payment_source']),
            'Payment Method' => strtoupper($payment['payment_method']),
            'Payment Date' => usDate($payment['payment_date']),
            'Status' => ucfirst($payment['status']),
            'ERA Number' => $era ?: 'Not applicable',
            'Balance Before' => paymentMoney($payment['balance_before'])
        ] as $label => $value): ?>

            <div>
                <span><?= e($label) ?></span>
                <strong><?= e($value) ?></strong>
            </div>

        <?php endforeach; ?>

    </div>

</div>

<div class="payment-section">

    <h2>Service Line Breakdown</h2>

    <div class="table-responsive">

        <table class="data-table">

            <thead>
                <tr>
                    <th>Procedure</th>
                    <th>Billed</th>
                    <th>Allowed</th>
                    <th>Paid</th>
                    <th>Adjustment</th>
                    <th>Copay</th>
                    <th>Deductible</th>
                    <th>Coinsurance</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($lines as $line): ?>

                    <tr>

                        <td><?= e($line['code_snapshot']) ?></td>

                        <td><?= paymentMoney($line['billed_amount']) ?></td>

                        <td>
                            <?= $line['allowed_amount'] === null
                                ? '—'
                                : paymentMoney($line['allowed_amount']) ?>
                        </td>

                        <td><?= paymentMoney($line['paid_amount']) ?></td>

                        <td><?= paymentMoney($line['adjustment_amount']) ?></td>

                        <td><?= paymentMoney($line['copay_amount']) ?></td>

                        <td><?= paymentMoney($line['deductible_amount']) ?></td>

                        <td><?= paymentMoney($line['coinsurance_amount']) ?></td>

                    </tr>

                <?php endforeach; ?>

            </tbody>

        </table>

    </div>

</div>

<?php if ($reversal): ?>

    <div class="payment-section">

        <h2>Reversal History</h2>

        <p><?= e($reversal['reversal_number']) ?></p>

        <p><?= e($reversal['reversal_reason']) ?></p>

        <p>Reversed at: <?= e($reversal['reversed_at']) ?> UTC</p>

    </div>

<?php endif; ?>

<div class="payment-section">

    <h2>Notes</h2>

    <p><?= nl2br(e($payment['notes'] ?: 'No notes recorded.')) ?></p>

    <div class="payment-actions">

        <a href="../claims/view.php?id=<?= (int)$payment['claim_id'] ?>"
           class="secondary-btn">
            View Claim
        </a>

        <?php if ($payment['status'] === 'posted' && !$era): ?>

            <a href="reverse.php?id=<?= $id ?>"
               class="payment-danger-btn">
                Reverse Payment
            </a>

        <?php endif; ?>

    </div>

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>