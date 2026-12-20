<?php

require_once __DIR__ . '/../../config/payment-functions.php';

requirePermission('payments.manage');

[$scope, $params] = patientScope('c');

$stats = claimQuery("
    SELECT
        COALESCE(SUM(c.total_billed), 0) AS billed,
        COALESCE(SUM(c.total_paid), 0) AS collected,
        COALESCE(SUM(c.total_adjustment), 0) AS adjustments,
        COALESCE(SUM(c.outstanding_balance), 0) AS balance
    FROM claims c
    WHERE $scope
      AND c.status IN (
          'accepted', 'denied', 'partially_paid', 'paid'
      )
", $params)->fetch();

[$scope, $params] = patientScope('p');

$payments = claimQuery("
    SELECT p.*,
           c.claim_number,
           CONCAT(pt.first_name, ' ', pt.last_name)
               AS patient_name
    FROM payments p
    INNER JOIN claims c
        ON c.id = p.claim_id
        AND c.organization_id = p.organization_id
    INNER JOIN patients pt
        ON pt.id = c.patient_id
        AND pt.organization_id = c.organization_id
    WHERE $scope
    ORDER BY p.id DESC
    LIMIT 200
", $params)->fetchAll();

[$scope, $params] = patientScope('a');

$alerts = claimQuery("
    SELECT a.*, c.claim_number
    FROM financial_alerts a
    INNER JOIN claims c
        ON c.id = a.claim_id
        AND c.organization_id = a.organization_id
    WHERE $scope
      AND a.status IN ('open', 'in_review')
    ORDER BY a.id DESC
    LIMIT 30
", $params)->fetchAll();

$pageTitle = 'Payment Intelligence Center';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/payments.css">

<div class="payment-hero">

    <div>
        <span class="payment-eyebrow">
            FINANCIAL INTELLIGENCE
        </span>

        <h1>Payment Intelligence Center</h1>

        <p>Manage reimbursements, adjustments and revenue performance.</p>
    </div>

    <a href="create.php" class="primary-btn">
        <i data-lucide="plus"></i>
        Post Payment
    </a>

</div>

<div class="payment-stats">

    <?php
    $cards = [
        ['Total Billed', $stats['billed'], 'receipt', 'blue'],
        ['Total Collected', $stats['collected'], 'wallet', 'green'],
        ['Adjustments', $stats['adjustments'], 'calculator', 'purple'],
        ['Outstanding AR', $stats['balance'], 'clock', 'amber']
    ];
    ?>

    <?php foreach ($cards as $card): ?>

        <div class="payment-stat">
            <div class="payment-icon <?= e($card[3]) ?>">
                <i data-lucide="<?= e($card[2]) ?>"></i>
            </div>

            <span><?= e($card[0]) ?></span>

            <h2><?= paymentMoney($card[1]) ?></h2>
        </div>

    <?php endforeach; ?>

</div>

<div class="payment-shortcuts">

    <a href="create.php" class="payment-shortcut">
        <i data-lucide="credit-card"></i>
        <strong>Post Payment</strong>
        <span>Insurance and patient payments</span>
    </a>

    <a href="batches.php" class="payment-shortcut">
        <i data-lucide="layers"></i>
        <strong>Payment Batches</strong>
        <span>Review payment allocations</span>
    </a>

    <a href="era.php" class="payment-shortcut">
        <i data-lucide="file-check"></i>
        <strong>ERA Management</strong>
        <span>Simulated remittance records</span>
    </a>

</div>

<div class="payment-section">

    <h2>Revenue Distribution</h2>

    <?php
    $billed = (float)$stats['billed'];

    $collected = $billed > 0
        ? (float)$stats['collected'] / $billed * 100 : 0;

    $adjustments = $billed > 0
        ? (float)$stats['adjustments'] / $billed * 100 : 0;

    $balance = $billed > 0
        ? (float)$stats['balance'] / $billed * 100 : 0;
    ?>

    <div class="revenue-bar">
        <div class="revenue-collected"
             style="width:<?= $collected ?>%"></div>

        <div class="revenue-adjusted"
             style="width:<?= $adjustments ?>%"></div>

        <div class="revenue-balance"
             style="width:<?= $balance ?>%"></div>
    </div>

    <div class="revenue-legend">
        <span>Collected: <?= number_format($collected, 1) ?>%</span>
        <span>Adjusted: <?= number_format($adjustments, 1) ?>%</span>
        <span>Outstanding: <?= number_format($balance, 1) ?>%</span>
    </div>

</div>

<div class="payment-section">

    <h2>
        <i data-lucide="brain-circuit"></i>
        Financial Intelligence Alerts
    </h2>

    <?php if (!$alerts): ?>

        <div class="payment-empty">
            <i data-lucide="shield-check"></i>
            <p>No open financial alerts.</p>
        </div>

    <?php else: ?>

        <?php foreach ($alerts as $alert): ?>

            <div class="payment-alert">

                <i data-lucide="alert-triangle"></i>

                <div>
                    <strong><?= e($alert['title']) ?></strong>

                    <p>
                        <?= e($alert['claim_number']) ?> —
                        <?= e($alert['description']) ?>
                    </p>

                    <small><?= e($alert['recommendation']) ?></small>
                </div>

                <strong>
                    <?= paymentMoney($alert['variance_amount']) ?>
                </strong>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

<div class="payment-section">

    <div class="payment-section-heading">

        <h2>Recent Transactions</h2>

        <input
            type="search"
            id="paymentSearch"
            class="payment-input"
            placeholder="Search transactions..."
        >

    </div>

    <div class="table-responsive">

        <table class="data-table" id="paymentTable">

            <thead>
                <tr>
                    <th>Payment ID</th>
                    <th>Claim</th>
                    <th>Patient</th>
                    <th>Source</th>
                    <th>Payment</th>
                    <th>Adjustment</th>
                    <th>Date</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($payments as $payment): ?>

                    <tr>

                        <td class="payment-code">
                            <?= e($payment['payment_number']) ?>
                        </td>

                        <td><?= e($payment['claim_number']) ?></td>

                        <td><?= e($payment['patient_name']) ?></td>

                        <td><?= e(ucfirst($payment['payment_source'])) ?></td>

                        <td class="payment-positive">
                            <?= paymentMoney($payment['payment_amount']) ?>
                        </td>

                        <td>
                            <?= paymentMoney($payment['adjustment_amount']) ?>
                        </td>

                        <td><?= usDate($payment['payment_date']) ?></td>

                        <td>
                            <span class="payment-status <?= e($payment['status']) ?>">
                                <?= e(ucfirst($payment['status'])) ?>
                            </span>
                        </td>

                        <td>
                            <a class="edit-btn"
                               href="view.php?id=<?= (int)$payment['id'] ?>">
                                <i data-lucide="eye"></i>
                                View
                            </a>
                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$payments): ?>

                    <tr>
                        <td colspan="9">
                            No payment transactions found.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<script src="<?= BASE_URL ?>assets/js/payments.js"></script>

<?php require __DIR__ . '/../../includes/footer.php'; ?>