<?php

require_once __DIR__ . '/../../config/payment-functions.php';

requirePermission('payments.manage');

[$scope, $params] = patientScope('r');

$records = claimQuery("
    SELECT r.*, p.payer_name, pr.practice_name
    FROM era_records r
    INNER JOIN payers p
        ON p.id = r.payer_id
        AND p.organization_id = r.organization_id
    INNER JOIN practices pr
        ON pr.id = r.practice_id
        AND pr.organization_id = r.organization_id
    WHERE $scope
    ORDER BY r.id DESC
    LIMIT 200
", $params)->fetchAll();

$pageTitle = 'ERA Management';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/payments.css">

<div class="payment-hero">

    <div>
        <span class="payment-eyebrow">REMITTANCE MANAGEMENT</span>
        <h1>Electronic Remittance Advice</h1>
        <p>Review and post simulated insurance remittances.</p>
    </div>

    <a href="create.php?mode=era" class="primary-btn">
        <i data-lucide="plus"></i>
        Create Simulated ERA
    </a>

</div>

<div class="payment-notice">

    <i data-lucide="flask-conical"></i>

    Simulation mode — manually entered test remittance data.
    Real X12 835 file processing is not connected.

</div>

<div class="payment-section">

    <div class="payment-section-heading">

        <h2>Remittance Register</h2>

        <a href="index.php" class="secondary-btn">
            Back to Payments
        </a>

    </div>

    <div class="table-responsive">

        <table class="data-table">

            <thead>
                <tr>
                    <th>ERA Number</th>
                    <th>Payer</th>
                    <th>Trace Number</th>
                    <th>Remittance Date</th>
                    <th>Paid</th>
                    <th>Adjustments</th>
                    <th>Patient Responsibility</th>
                    <th>Status</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($records as $record): ?>

                    <tr>

                        <td class="payment-code">
                            <?= e($record['era_number']) ?>
                        </td>

                        <td><?= e($record['payer_name']) ?></td>

                        <td><?= e($record['trace_number']) ?></td>

                        <td><?= usDate($record['remittance_date']) ?></td>

                        <td><?= paymentMoney($record['total_paid']) ?></td>

                        <td><?= paymentMoney($record['total_adjustment']) ?></td>

                        <td>
                            <?= paymentMoney(
                                $record['total_patient_responsibility']
                            ) ?>
                        </td>

                        <td>
                            <span class="payment-status <?= e($record['status']) ?>">
                                <?= e(ucfirst($record['status'])) ?>
                            </span>
                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$records): ?>

                    <tr>
                        <td colspan="8">
                            No simulated remittance records found.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>