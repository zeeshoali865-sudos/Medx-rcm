<?php

require_once __DIR__ . '/../../config/ar-functions.php';

$rows = arRows();
$summary = arSummary($rows);

$pageTitle = 'AR Intelligence Center';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/ar.css">

<div class="ar-hero">

    <div>
        <span class="ar-eyebrow">FINANCIAL INTELLIGENCE</span>

        <h1>AR Intelligence Center</h1>

        <p>
            Monitor outstanding revenue, aging accounts
            and collection performance.
        </p>
    </div>

    <a href="worklist.php" class="primary-btn">
        <i data-lucide="list-checks"></i>
        Open AR Worklist
    </a>

</div>

<div class="ar-stats">

    <?php foreach ([
        ['Outstanding AR', arMoney($summary['total']), 'wallet', 'teal'],
        ['Insurance AR', arMoney($summary['insurance']), 'shield-check', 'blue'],
        ['Patient AR', arMoney($summary['patient']), 'users', 'purple'],
        ['AR Over 90 Days', arMoney($summary['over90']), 'clock', 'red']
    ] as $card): ?>

        <div class="ar-stat">

            <div class="ar-icon <?= e($card[3]) ?>">
                <i data-lucide="<?= e($card[2]) ?>"></i>
            </div>

            <span><?= e($card[0]) ?></span>

            <h2><?= e($card[1]) ?></h2>

        </div>

    <?php endforeach; ?>

</div>

<div class="ar-dashboard-grid">

    <div class="ar-panel">

        <h2>AR Aging Distribution</h2>

        <p class="ar-muted">
            Calculated from service date using practice timezone.
        </p>

        <?php
        $colors = [
            '#2dd4bf',
            '#60a5fa',
            '#fbbf24',
            '#fb923c',
            '#f87171'
        ];

        $i = 0;
        ?>

        <?php foreach ($summary['buckets'] as $bucket => $amount): ?>

            <?php
            $percent = $summary['total'] > 0
                ? $amount / $summary['total'] * 100
                : 0;
            ?>

            <div class="ar-chart-label">

                <span><?= e($bucket) ?> Days</span>

                <strong><?= arMoney($amount) ?></strong>

            </div>

            <div class="ar-progress">

                <div style="
                    width:<?= $percent ?>%;
                    background:<?= $colors[$i++] ?>
                "></div>

            </div>

        <?php endforeach; ?>

        <a href="aging.php" class="secondary-btn">
            View Aging Report
        </a>

    </div>

    <div class="ar-panel">

        <h2>Receivable Distribution</h2>

        <?php
        $insurancePercent = $summary['total'] > 0
            ? $summary['insurance'] / $summary['total'] * 100
            : 0;
        ?>

        <div class="ar-donut"
             style="--insurance:<?= $insurancePercent ?>;
                    --patient-color:<?= $summary['total'] > 0
                        ? '#a78bfa' : '#26364a' ?>">

            <div>
                <small>Total AR</small>
                <strong><?= arMoney($summary['total']) ?></strong>
            </div>

        </div>

        <div class="ar-legend">

            <span>
                <i style="background:#2dd4bf"></i>
                Insurance
            </span>

            <strong><?= arMoney($summary['insurance']) ?></strong>

        </div>

        <div class="ar-legend">

            <span>
                <i style="background:#a78bfa"></i>
                Patient
            </span>

            <strong><?= arMoney($summary['patient']) ?></strong>

        </div>

    </div>

</div>

<div class="ar-shortcuts">

    <?php foreach ([
        ['worklist.php', 'brain-circuit', 'Smart AR Worklist', 'Prioritized outstanding claims'],
        ['leakage.php', 'trending-down', 'Revenue Leakage', 'Detect potential revenue risks'],
        ['payer-performance.php', 'chart-pie', 'Payer Performance', 'Insurance financial analysis'],
        ['followups.php', 'calendar-clock', 'Collection Follow-ups', 'Manage recovery tasks'],
        ['patient-balances.php', 'users', 'Patient Balances', 'Outstanding patient responsibility'],
        ['collections.php', 'history', 'Collection History', 'Review collection activities']
    ] as $item): ?>

        <a href="<?= e($item[0]) ?>">

            <i data-lucide="<?= e($item[1]) ?>"></i>

            <strong><?= e($item[2]) ?></strong>

            <span><?= e($item[3]) ?></span>

        </a>

    <?php endforeach; ?>

</div>

<div class="ar-panel">

    <h2>Smart Collection Recommendations</h2>

    <?php foreach (array_slice($rows, 0, 5) as $row): ?>

        <div class="ar-recommendation">

            <div class="ar-score-small <?= e($row['live_priority']) ?>">
                <?= (int)$row['live_score'] ?>
            </div>

            <div class="ar-grow">

                <strong><?= e($row['claim_number']) ?></strong>

                <p><?= e($row['recommendation']) ?></p>

                <small>
                    <?= e($row['patient_name']) ?> |
                    <?= paymentMoney($row['outstanding_balance']) ?>
                </small>

            </div>

            <a href="worklist.php" class="edit-btn">Review</a>

        </div>

    <?php endforeach; ?>

    <?php if (!$rows): ?>

        <div class="ar-empty">

            <i data-lucide="check-circle"></i>

            <h3>No outstanding receivables</h3>

            <p>Eligible unpaid claims will appear here automatically.</p>

        </div>

    <?php endif; ?>

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>