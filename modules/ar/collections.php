<?php

require_once __DIR__ . '/../../config/ar-functions.php';

[$scope, $params] = patientScope('a');

$accounts = claimQuery("
    SELECT a.*,
           c.claim_number,
           c.outstanding_balance,
           c.total_paid,
           CONCAT(p.first_name, ' ', p.last_name)
               AS patient_name,
           u.full_name AS assigned_name

    FROM ar_accounts a

    INNER JOIN claims c
        ON c.id = a.claim_id
        AND c.organization_id = a.organization_id

    INNER JOIN patients p
        ON p.id = c.patient_id
        AND p.organization_id = a.organization_id

    LEFT JOIN users u
        ON u.id = a.assigned_to

    WHERE $scope

    ORDER BY a.id DESC
", $params)->fetchAll();

$stats = claimQuery("
    SELECT
        COUNT(*) AS total_tasks,
        COALESCE(SUM(f.status = 'completed'), 0)
            AS completed_tasks
    FROM ar_followups f
    INNER JOIN ar_accounts a
        ON a.id = f.ar_account_id
        AND a.organization_id = f.organization_id
    WHERE $scope
", $params)->fetch();

$resolved = 0;
$collected = 0;

foreach ($accounts as $account) {

    if (paymentCents($account['outstanding_balance']) === 0) {
        $resolved++;
    }

    $collected += paymentCents($account['total_paid']);
}

$completionRate = (int)$stats['total_tasks'] > 0
    ? $stats['completed_tasks'] / $stats['total_tasks'] * 100
    : 0;

$pageTitle = 'Collection Performance';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/ar.css">

<div class="ar-hero">

    <div>
        <span class="ar-eyebrow">COLLECTION PERFORMANCE</span>
        <h1>Collection History</h1>
        <p>Monitor account resolution and collection activities.</p>
    </div>

    <a href="index.php" class="secondary-btn">Back to AR</a>

</div>

<div class="ar-stats">

    <?php foreach ([
        'Managed Accounts' => count($accounts),
        'Zero Balance Accounts' => $resolved,
        'Managed Claims Payments' => arMoney($collected),
        'Task Completion Rate' => number_format($completionRate, 1) . '%'
    ] as $label => $value): ?>

        <div class="ar-stat">

            <span><?= e($label) ?></span>

            <h2><?= e($value) ?></h2>

        </div>

    <?php endforeach; ?>

</div>

<div class="ar-notice">

    Managed claims payments include all posted payments on managed
    claims, including payments received before AR account creation.
    They are not attributed exclusively to collection staff.

</div>

<div class="ar-panel">

    <h2>Collection Account Register</h2>

    <div class="table-responsive">

        <table class="data-table">

            <thead>
                <tr>
                    <th>AR Number</th>
                    <th>Patient</th>
                    <th>Claim</th>
                    <th>Assigned Employee</th>
                    <th>Payments</th>
                    <th>Outstanding</th>
                    <th>Financial Status</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($accounts as $a): ?>

                    <tr>

                        <td class="ar-code">
                            <?= e($a['ar_number']) ?>
                        </td>

                        <td><?= e($a['patient_name']) ?></td>

                        <td><?= e($a['claim_number']) ?></td>

                        <td><?= e($a['assigned_name'] ?? 'Unassigned') ?></td>

                        <td><?= paymentMoney($a['total_paid']) ?></td>

                        <td><?= paymentMoney($a['outstanding_balance']) ?></td>

                        <td>

                            <?php if (
                                paymentCents($a['outstanding_balance']) === 0
                            ): ?>

                                <span class="ar-badge low">
                                    Zero Balance
                                </span>

                            <?php else: ?>

                                <span class="ar-badge high">
                                    Outstanding
                                </span>

                            <?php endif; ?>

                        </td>

                        <td>

                            <a href="view.php?id=<?= (int)$a['id'] ?>"
                               class="edit-btn">
                                View
                            </a>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$accounts): ?>

                    <tr>
                        <td colspan="8">No managed AR accounts.</td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>