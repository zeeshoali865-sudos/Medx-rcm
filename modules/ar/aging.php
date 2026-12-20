<?php

require_once __DIR__ . '/../../config/ar-functions.php';

$rows = arRows();
$summary = arSummary($rows);

$bucket = (string)($_GET['bucket'] ?? '');

if (array_key_exists($bucket, $summary['buckets'])) {

    $rows = array_values(array_filter(
        $rows,
        fn($row) => $row['aging_bucket'] === $bucket
    ));
}

$pageTitle = 'AR Aging Analysis';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/ar.css">

<div class="ar-hero">

    <div>
        <span class="ar-eyebrow">AGING INTELLIGENCE</span>
        <h1>Accounts Receivable Aging</h1>
        <p>Monitor financial exposure across aging categories.</p>
    </div>

    <a href="index.php" class="secondary-btn">Back to AR</a>

</div>

<div class="ar-aging-cards">

    <?php foreach ($summary['buckets'] as $name => $amount): ?>

        <a class="ar-stat"
           href="?bucket=<?= urlencode($name) ?>">

            <span><?= e($name) ?> Days</span>

            <h2><?= arMoney($amount) ?></h2>

        </a>

    <?php endforeach; ?>

</div>

<div class="ar-panel">

    <div class="ar-panel-heading">

        <h2>
            <?= $bucket && isset($summary['buckets'][$bucket])
                ? e($bucket . ' Days')
                : 'All Aging Accounts' ?>
        </h2>

        <a href="aging.php" class="secondary-btn">Show All</a>

    </div>

    <div class="table-responsive">

        <table class="data-table">

            <thead>
                <tr>
                    <th>Claim</th>
                    <th>Patient</th>
                    <th>Payer</th>
                    <th>Service Date</th>
                    <th>Age</th>
                    <th>Bucket</th>
                    <th>Insurance AR</th>
                    <th>Patient AR</th>
                    <th>Total AR</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($rows as $row): ?>

                    <tr>

                        <td>
                            <a class="ar-code"
                               href="../claims/view.php?id=<?= (int)$row['claim_id'] ?>">
                                <?= e($row['claim_number']) ?>
                            </a>
                        </td>

                        <td><?= e($row['patient_name']) ?></td>

                        <td><?= e($row['payer_name'] ?? 'Unknown') ?></td>

                        <td><?= usDate($row['service_date']) ?></td>

                        <td><?= (int)$row['aging_days'] ?> days</td>

                        <td><?= e($row['aging_bucket']) ?></td>

                        <td><?= paymentMoney($row['insurance_balance']) ?></td>

                        <td><?= paymentMoney($row['patient_balance']) ?></td>

                        <td class="ar-code">
                            <?= paymentMoney($row['outstanding_balance']) ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$rows): ?>

                    <tr>
                        <td colspan="9">No accounts in this aging category.</td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>