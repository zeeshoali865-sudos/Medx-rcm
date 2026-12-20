<?php

require_once __DIR__ . '/../../config/denial-functions.php';

$rows = denialList();

$totalDenied = 0;
$totalRecovered = 0;
$totalOutstanding = 0;
$open = 0;
$urgent = 0;
$categories = [];

foreach ($rows as $row) {

    $totalDenied += paymentCents($row['denial_amount']);

    $totalRecovered += paymentCents($row['actual_recovered']);

    $totalOutstanding += paymentCents($row['live_balance']);

    if (paymentCents($row['live_balance']) > 0) {

        $open++;

        if (
            $row['deadline_days'] !== null &&
            $row['deadline_days'] <= 7
        ) {
            $urgent++;
        }
    }

    $category = $row['category_name'];

    $categories[$category] =
        ($categories[$category] ?? 0) + 1;
}

arsort($categories);

$pageTitle = 'Denial Intelligence Center';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/denials.css">

<div class="denial-hero">

    <div>
        <span class="denial-eyebrow">REVENUE RECOVERY INTELLIGENCE</span>

        <h1>Denial Intelligence Center</h1>

        <p>Identify root causes, prioritize denials and recover revenue.</p>
    </div>

    <a href="create.php" class="primary-btn">
        <i data-lucide="plus"></i>
        Record Denial
    </a>

</div>

<div class="denial-stats">

    <?php foreach ([
        ['Denied Revenue', paymentMoney($totalDenied / 100), 'circle-x', 'red'],
        ['Recovered Revenue', paymentMoney($totalRecovered / 100), 'trending-up', 'green'],
        ['Open Denials', $open, 'folder-open', 'blue'],
        ['Urgent / Overdue', $urgent, 'clock', 'amber']
    ] as $card): ?>

        <div class="denial-stat">

            <div class="denial-icon <?= e($card[3]) ?>">
                <i data-lucide="<?= e($card[2]) ?>"></i>
            </div>

            <span><?= e($card[0]) ?></span>

            <h2><?= e($card[1]) ?></h2>

        </div>

    <?php endforeach; ?>

</div>

<div class="denial-shortcuts">

    <a href="appeals.php">
        <i data-lucide="file-text"></i>
        <strong>Appeal Management</strong>
        <span>Prepare and track simulated appeals</span>
    </a>

    <a href="followups.php">
        <i data-lucide="calendar-clock"></i>
        <strong>Follow-up Worklist</strong>
        <span>Monitor pending recovery tasks</span>
    </a>

    <a href="intelligence.php">
        <i data-lucide="brain-circuit"></i>
        <strong>Denial Intelligence</strong>
        <span>Root causes and prevention rules</span>
    </a>

</div>

<div class="denial-panel">

    <h2>Denial Root Cause Distribution</h2>

    <?php if (!$categories): ?>

        <p class="denial-muted">No denial data available.</p>

    <?php endif; ?>

    <?php foreach ($categories as $name => $count): ?>

        <?php
        $percent = count($rows)
            ? $count / count($rows) * 100
            : 0;
        ?>

        <div class="denial-chart-label">

            <span><?= e($name) ?></span>

            <strong><?= number_format($percent, 1) ?>%</strong>

        </div>

        <div class="denial-progress">

            <div style="width:<?= $percent ?>%"></div>

        </div>

    <?php endforeach; ?>

</div>

<div class="denial-panel">

    <div class="denial-panel-heading">

        <div>

            <h2>Smart Recovery Worklist</h2>

            <p class="denial-muted">
                Outstanding denied revenue:
                <?= paymentMoney($totalOutstanding / 100) ?>
            </p>

        </div>

        <input
            type="search"
            class="denial-input"
            id="denialSearch"
            placeholder="Search denials..."
        >

    </div>

    <div class="table-responsive">

        <table class="data-table" id="denialTable">

            <thead>
                <tr>
                    <th>Denial ID</th>
                    <th>Patient / Claim</th>
                    <th>Reason</th>
                    <th>Outstanding</th>
                    <th>Priority</th>
                    <th>Deadline</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($rows as $row): ?>

                    <tr>

                        <td class="denial-code">
                            <?= e($row['denial_number']) ?>
                        </td>

                        <td>

                            <strong><?= e($row['patient_name']) ?></strong>

                            <div class="denial-muted">
                                <?= e($row['claim_number']) ?>
                            </div>

                        </td>

                        <td>

                            <?= e($row['group_code']) ?>-<?= e($row['reason_code']) ?>

                            <div class="denial-muted">
                                <?= e($row['category_name']) ?>
                            </div>

                        </td>

                        <td>
                            <?= paymentMoney($row['live_balance']) ?>
                        </td>

                        <td>

                            <span class="denial-badge <?= e($row['live_priority']) ?>">
                                <?= (int)$row['live_score'] ?>/100
                                <?= e(denialLabel($row['live_priority'])) ?>
                            </span>

                        </td>

                        <td>

                            <?= usDate($row['appeal_deadline']) ?>

                            <?php if (
                                $row['deadline_days'] !== null &&
                                $row['deadline_days'] < 0 &&
                                paymentCents($row['live_balance']) > 0
                            ): ?>

                                <div class="denial-red">Overdue</div>

                            <?php endif; ?>

                        </td>

                        <td>
                            <?= e(denialLabel($row['status'])) ?>
                        </td>

                        <td>

                            <a href="view.php?id=<?= (int)$row['id'] ?>"
                               class="edit-btn">
                                <i data-lucide="eye"></i>
                                View
                            </a>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$rows): ?>

                    <tr>
                        <td colspan="8">No denial records found.</td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<script src="<?= BASE_URL ?>assets/js/denials.js"></script>

<?php require __DIR__ . '/../../includes/footer.php'; ?>