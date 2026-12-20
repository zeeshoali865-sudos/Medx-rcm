<?php

require_once __DIR__ . '/../../config/ar-functions.php';

$rows = array_values(array_filter(
    arRows(),
    fn($row) => paymentCents($row['patient_balance']) > 0
));

$total = 0;
$patients = [];

foreach ($rows as $row) {

    $total += paymentCents($row['patient_balance']);

    $patients[(int)$row['patient_id']] = true;
}

$pageTitle = 'Patient Balance Management';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/ar.css">

<div class="ar-hero">

    <div>
        <span class="ar-eyebrow">PATIENT FINANCIAL MANAGEMENT</span>
        <h1>Patient Balances</h1>
        <p>Monitor outstanding copay, deductible and coinsurance balances.</p>
    </div>

    <a href="index.php" class="secondary-btn">Back to AR</a>

</div>

<div class="ar-stats">

    <?php foreach ([
        'Total Patient AR' => arMoney($total),
        'Patients With Balances' => count($patients),
        'Outstanding Claims' => count($rows)
    ] as $label => $value): ?>

        <div class="ar-stat">

            <span><?= e($label) ?></span>

            <h2><?= e($value) ?></h2>

        </div>

    <?php endforeach; ?>

</div>

<div class="ar-panel">

    <div class="ar-panel-heading">

        <h2>Patient Receivable Register</h2>

        <input type="search"
               class="ar-input"
               id="arSearch"
               placeholder="Search patient">

    </div>

    <div class="table-responsive">

        <table class="data-table" id="arTable">

            <thead>
                <tr>
                    <th>Patient</th>
                    <th>Patient ID</th>
                    <th>Claim</th>
                    <th>Service Date</th>
                    <th>Patient Balance</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($rows as $row): ?>

                    <tr>

                        <td><?= e($row['patient_name']) ?></td>

                        <td><?= e($row['patient_number']) ?></td>

                        <td class="ar-code">
                            <?= e($row['claim_number']) ?>
                        </td>

                        <td><?= usDate($row['service_date']) ?></td>

                        <td><?= paymentMoney($row['patient_balance']) ?></td>

                        <td>

                            <a href="../claims/view.php?id=<?= (int)$row['claim_id'] ?>"
                               class="edit-btn">
                                View Claim
                            </a>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$rows): ?>

                    <tr>
                        <td colspan="6">No outstanding patient balances.</td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<script src="<?= BASE_URL ?>assets/js/ar.js"></script>

<?php require __DIR__ . '/../../includes/footer.php'; ?>