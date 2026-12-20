<?php

require_once __DIR__ . '/../../config/ar-functions.php';

$payers = arPayerPerformance();

$pageTitle = 'Payer Performance Analytics';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/ar.css">

<div class="ar-hero">

    <div>
        <span class="ar-eyebrow">PAYER FINANCIAL ANALYTICS</span>
        <h1>Payer Performance</h1>
        <p>Analyze billed, collected and outstanding claim balances.</p>
    </div>

    <a href="index.php" class="secondary-btn">Back to AR</a>

</div>

<div class="ar-notice">

    Results group claim-level financial activity by insurance payer.
    Collected amounts include insurance and patient payments.
    Collection percentage is not a contractual reimbursement rate.

</div>

<div class="ar-panel">

    <h2>Payer Financial Overview</h2>

    <div class="table-responsive">

        <table class="data-table">

            <thead>
                <tr>
                    <th>Payer</th>
                    <th>Claims</th>
                    <th>Billed</th>
                    <th>Collected</th>
                    <th>Adjustments</th>
                    <th>Insurance AR</th>
                    <th>Patient AR</th>
                    <th>Gross Collection %</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($payers as $payer): ?>

                    <?php

                    $billed = paymentCents($payer['billed']);

                    $paid = paymentCents($payer['paid']);

                    $patient = paymentCents($payer['patient_balance']);

                    $insurance = max(
                        0,
                        paymentCents($payer['outstanding']) - $patient
                    );

                    $rate = $billed > 0
                        ? $paid / $billed * 100
                        : 0;
                    ?>

                    <tr>

                        <td>
                            <strong><?= e($payer['payer_name']) ?></strong>
                        </td>

                        <td><?= (int)$payer['total_claims'] ?></td>

                        <td><?= arMoney($billed) ?></td>

                        <td class="ar-green"><?= arMoney($paid) ?></td>

                        <td><?= paymentMoney($payer['adjustments']) ?></td>

                        <td><?= arMoney($insurance) ?></td>

                        <td><?= arMoney($patient) ?></td>

                        <td><?= number_format($rate, 1) ?>%</td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$payers): ?>

                    <tr>
                        <td colspan="8">No payer activity available.</td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<div class="ar-panel">

    <h2>Gross Collection Performance</h2>

    <?php foreach ($payers as $payer): ?>

        <?php
        $billed = paymentCents($payer['billed']);

        $rate = $billed > 0
            ? paymentCents($payer['paid']) / $billed * 100
            : 0;
        ?>

        <div class="ar-chart-label">

            <span><?= e($payer['payer_name']) ?></span>

            <strong><?= number_format($rate, 1) ?>%</strong>

        </div>

        <div class="ar-progress">

            <div style="width:<?= min(100, $rate) ?>%"></div>

        </div>

    <?php endforeach; ?>

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>