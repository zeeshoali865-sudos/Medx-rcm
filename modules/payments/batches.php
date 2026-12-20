<?php

require_once __DIR__ . '/../../config/payment-functions.php';

requirePermission('payments.manage');

[$scope, $params] = patientScope('b');

$batches = claimQuery("
    SELECT b.*,
           pr.practice_name,
           py.payer_name
    FROM payment_batches b
    INNER JOIN practices pr
        ON pr.id = b.practice_id
        AND pr.organization_id = b.organization_id
    LEFT JOIN payers py
        ON py.id = b.payer_id
        AND py.organization_id = b.organization_id
    WHERE $scope
    ORDER BY b.id DESC
    LIMIT 200
", $params)->fetchAll();

$pageTitle = 'Payment Batches';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/payments.css">

<div class="payment-hero">

    <div>
        <span class="payment-eyebrow">PAYMENT OPERATIONS</span>
        <h1>Payment Batches</h1>
        <p>Monitor received and allocated payments.</p>
    </div>

    <a href="index.php" class="secondary-btn">
        Back to Payments
    </a>

</div>

<div class="payment-section">

    <h2>Batch Register</h2>

    <div class="table-responsive">

        <table class="data-table">

            <thead>
                <tr>
                    <th>Batch Number</th>
                    <th>Practice</th>
                    <th>Payer / Source</th>
                    <th>Reference</th>
                    <th>Received</th>
                    <th>Posted</th>
                    <th>Date</th>
                    <th>Status</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($batches as $batch): ?>

                    <tr>

                        <td class="payment-code">
                            <?= e($batch['batch_number']) ?>
                        </td>

                        <td><?= e($batch['practice_name']) ?></td>

                        <td>
                            <?= e($batch['payer_name'] ??
                                ucfirst($batch['payment_source'])) ?>
                        </td>

                        <td><?= e($batch['reference_number']) ?></td>

                        <td><?= paymentMoney($batch['total_received']) ?></td>

                        <td><?= paymentMoney($batch['total_posted']) ?></td>

                        <td><?= usDate($batch['payment_date']) ?></td>

                        <td>
                            <span class="payment-status <?= e($batch['status']) ?>">
                                <?= e(ucfirst($batch['status'])) ?>
                            </span>
                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$batches): ?>

                    <tr>
                        <td colspan="8">No payment batches available.</td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>