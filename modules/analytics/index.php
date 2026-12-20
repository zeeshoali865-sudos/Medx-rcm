<?php

require_once __DIR__ . '/../../config/analytics-functions.php';

$filters = analyticsFilters();

$claims = analyticsClaims($filters);

$s = analyticsSummary($claims);

$practices = patientPractices();

$practiceReports = analyticsGroups($claims, 'practice_name');

$payerReports = analyticsGroups($claims, 'payer_name');

$denials = analyticsDenials($filters);

$trends = analyticsTrends($filters);

$productivity = analyticsProductivity($filters);

$report = (string)($_GET['report'] ?? 'overview');

$tabs = [
    'overview' => 'Executive Overview',
    'practices' => 'Practice Performance',
    'payers' => 'Payer Analytics',
    'denials' => 'Denial Analytics',
    'employees' => 'Employee Productivity',
    'trends' => 'Revenue Trends',
    'claims' => 'Claim Reports'
];

if (!isset($tabs[$report])) {
    $report = 'overview';
}

$query = http_build_query($filters);

$pageTitle = 'Executive Analytics Center';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/analytics.css">

<div class="an-hero">

    <div>

        <span class="an-eyebrow">
            BUSINESS INTELLIGENCE
        </span>

        <h1>Executive Analytics Center</h1>

        <p>
            Centralized revenue cycle performance
            and financial intelligence.
        </p>

    </div>

    <a href="export.php?<?= e($query) ?>"
       class="primary-btn">

        <i data-lucide="download"></i>
        Export CSV

    </a>

</div>

<form method="GET" class="an-panel an-filters">

    <input type="hidden"
           name="report"
           value="<?= e($report) ?>">

    <div class="module-field">

        <label>From Date</label>

        <input type="date"
               name="from"
               value="<?= e($filters['from']) ?>"
               required>

    </div>

    <div class="module-field">

        <label>To Date</label>

        <input type="date"
               name="to"
               value="<?= e($filters['to']) ?>"
               required>

    </div>

    <div class="module-field">

        <label>Practice</label>

        <select name="practice">

            <option value="0">All Practices</option>

            <?php foreach ($practices as $practice): ?>

                <option value="<?= (int)$practice['id'] ?>"
                    <?= $filters['practice'] ===
                        (int)$practice['id'] ? 'selected' : '' ?>>

                    <?= e($practice['practice_name']) ?>

                </option>

            <?php endforeach; ?>

        </select>

    </div>

    <button type="submit" class="primary-btn">
        Apply Filters
    </button>

</form>

<div class="an-tabs">

    <?php foreach ($tabs as $key => $label): ?>

        <a href="?<?= e($query) ?>&report=<?= e($key) ?>"
           class="<?= $report === $key ? 'active' : '' ?>">

            <?= e($label) ?>

        </a>

    <?php endforeach; ?>

</div>

<div class="an-notice">

    Test mode data. Claim reports use service dates
    and current financial balances. Revenue Trends uses
    actual recorded payment dates.

</div>

<?php if ($report === 'overview'): ?>

<div class="an-stats">

    <?php foreach ([
        ['Total Billed', analyticsMoney($s['billed']/100), 'receipt', 'blue'],
        ['Total Collections', analyticsMoney($s['paid']/100), 'wallet', 'teal'],
        ['Outstanding AR', analyticsMoney($s['outstanding']/100), 'clock', 'amber'],
        ['Total Adjustments', analyticsMoney($s['adjustments']/100), 'calculator', 'purple'],
        ['Claims Generated', $s['claims'], 'files', 'blue'],
        ['Gross Collection Rate', $s['collection_rate'].'%', 'trending-up', 'teal'],
        ['Denial Rate', $s['submitted'] ? $s['denial_rate'].'%' : 'N/A', 'shield-alert', 'red'],
        ['First Scrub Pass Rate', $s['scrubbed'] ? $s['clean_rate'].'%' : 'N/A', 'shield-check', 'teal']
    ] as $card): ?>

        <div class="an-stat">

            <div class="an-icon <?= e($card[3]) ?>">

                <i data-lucide="<?= e($card[2]) ?>"></i>

            </div>

            <span><?= e($card[0]) ?></span>

            <h2><?= e($card[1]) ?></h2>

        </div>

    <?php endforeach; ?>

</div>

<div class="an-grid">

    <div class="an-panel">

        <h2>Revenue Distribution</h2>

        <?php foreach ([
            ['Collections', $s['paid'], '#2dd4bf'],
            ['Adjustments', $s['adjustments'], '#a78bfa'],
            ['Outstanding AR', $s['outstanding'], '#fbbf24']
        ] as $item): ?>

            <div class="an-chart-label">

                <span><?= e($item[0]) ?></span>

                <strong>
                    <?= analyticsMoney($item[1]/100) ?>
                </strong>

            </div>

            <div class="an-progress">

                <div style="
                    width:<?= min(100, analyticsRate(
                        $item[1], $s['billed']
                    )) ?>%;
                    background:<?= $item[2] ?>
                "></div>

            </div>

        <?php endforeach; ?>

    </div>

    <div class="an-panel">

        <h2>Claim Lifecycle</h2>

        <?php foreach ([
            ['Generated', $s['claims'], '#60a5fa'],
            ['Submitted', $s['submitted'], '#2dd4bf'],
            ['Ever Denied', $s['denied_claims'], '#f87171'],
            ['Paid', $s['paid_claims'], '#4ade80']
        ] as $item): ?>

            <div class="an-chart-label">

                <span><?= e($item[0]) ?></span>

                <strong><?= (int)$item[1] ?></strong>

            </div>

            <div class="an-progress">

                <div style="
                    width:<?= min(100, analyticsRate(
                        $item[1], $s['claims']
                    )) ?>%;
                    background:<?= $item[2] ?>
                "></div>

            </div>

        <?php endforeach; ?>

        <small>
            Lifecycle categories may overlap.
        </small>

    </div>

</div>

<div class="an-grid">

    <div class="an-panel">

        <h2>Receivable Intelligence</h2>

        <div class="an-detail">

            <span>Insurance Receivables</span>

            <strong>
                <?= analyticsMoney($s['insurance_ar']/100) ?>
            </strong>

        </div>

        <div class="an-detail">

            <span>Patient Receivables</span>

            <strong>
                <?= analyticsMoney($s['patient_ar']/100) ?>
            </strong>

        </div>

        <div class="an-detail">

            <span>Unsubmitted Claim Value</span>

            <strong>
                <?= analyticsMoney($s['unsubmitted']/100) ?>
            </strong>

        </div>

    </div>

    <div class="an-panel">

        <h2>Smart Management Recommendations</h2>

        <?php if ($s['denial_rate'] > 5): ?>

            <div class="an-alert red">

                <i data-lucide="shield-alert"></i>

                <div>

                    <strong>Denial Review Recommended</strong>

                    <p>
                        Recorded denial rate exceeds
                        the configured 5% demo threshold.
                    </p>

                </div>

            </div>

        <?php endif; ?>

        <?php if ($s['outstanding'] > 0): ?>

            <div class="an-alert amber">

                <i data-lucide="clock"></i>

                <div>

                    <strong>Outstanding Revenue</strong>

                    <p>
                        Review outstanding balances
                        through the AR Intelligence Center.
                    </p>

                </div>

            </div>

        <?php endif; ?>

        <?php if ($s['unsubmitted'] > 0): ?>

            <div class="an-alert blue">

                <i data-lucide="files"></i>

                <div>

                    <strong>Unsubmitted Claims</strong>

                    <p>
                        Review claim readiness and
                        pending submission activity.
                    </p>

                </div>

            </div>

        <?php endif; ?>

        <?php if (
            $s['denial_rate'] <= 5 &&
            $s['outstanding'] === 0 &&
            $s['unsubmitted'] === 0
        ): ?>

            <div class="an-alert teal">

                <i data-lucide="check-circle"></i>

                <div>

                    <strong>No Current Alerts</strong>

                    <p>
                        No risk conditions detected
                        by the configured rules.
                    </p>

                </div>

            </div>

        <?php endif; ?>

    </div>

</div>

<?php elseif (
    $report === 'practices' ||
    $report === 'payers'
): ?>

<?php
$groups = $report === 'practices'
    ? $practiceReports
    : $payerReports;
?>

<div class="an-panel">

    <h2><?= e($tabs[$report]) ?></h2>

    <div class="table-responsive">

        <table class="data-table">

            <thead>

                <tr>
                    <th>Name</th>
                    <th>Claims</th>
                    <th>Billed</th>
                    <th>Collected</th>
                    <th>Adjustments</th>
                    <th>Outstanding</th>
                    <th>Collection %</th>
                    <th>Denial %</th>
                </tr>

            </thead>

            <tbody>

                <?php foreach ($groups as $g): ?>

                    <tr>

                        <td><?= e($g['name']) ?></td>

                        <td><?= (int)$g['claims'] ?></td>

                        <td><?= analyticsMoney($g['billed']/100) ?></td>

                        <td class="an-teal">
                            <?= analyticsMoney($g['paid']/100) ?>
                        </td>

                        <td>
                            <?= analyticsMoney($g['adjustments']/100) ?>
                        </td>

                        <td>
                            <?= analyticsMoney($g['outstanding']/100) ?>
                        </td>

                        <td>
                            <?= analyticsRate(
                                $g['paid'], $g['billed']
                            ) ?>%
                        </td>

                        <td>
                            <?= analyticsRate(
                                $g['denials'], $g['claims']
                            ) ?>%
                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$groups): ?>

                    <tr>
                        <td colspan="8">No records available.</td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php elseif ($report === 'denials'): ?>

<div class="an-panel">

    <h2>Denial Category Analysis</h2>

    <p class="an-muted">
        Historical denial amounts, not remaining denial balances.
        Multiple denial records can relate to one claim.
    </p>

    <?php
    $totalDenials = array_sum(
        array_column($denials, 'total_denials')
    );
    ?>

    <?php foreach ($denials as $d): ?>

        <div class="an-chart-label">

            <span><?= e($d['category_name']) ?></span>

            <strong>
                <?= (int)$d['total_denials'] ?> |
                <?= analyticsMoney($d['denied_amount']) ?>
            </strong>

        </div>

        <div class="an-progress">

            <div style="
                width:<?= analyticsRate(
                    $d['total_denials'], $totalDenials
                ) ?>%;
                background:#f87171
            "></div>

        </div>

    <?php endforeach; ?>

    <?php if (!$denials): ?>

        <p class="an-muted">No denial records found.</p>

    <?php endif; ?>

</div>

<?php elseif ($report === 'employees'): ?>

<div class="an-panel">

    <h2>Employee Claim Productivity</h2>

    <p class="an-muted">
        Claims attributed to their original creator.
        Submission counts do not identify the actual submitter.
    </p>

    <div class="table-responsive">

        <table class="data-table">

            <thead>

                <tr>
                    <th>Employee</th>
                    <th>Claims Created</th>
                    <th>Created Claims Submitted</th>
                    <th>Generated Claim Value</th>
                </tr>

            </thead>

            <tbody>

                <?php foreach ($productivity as $u): ?>

                    <tr>

                        <td><?= e($u['full_name']) ?></td>

                        <td><?= (int)$u['generated_claims'] ?></td>

                        <td><?= (int)$u['submitted_claims'] ?></td>

                        <td>
                            <?= analyticsMoney($u['billed_amount']) ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$productivity): ?>

                    <tr>
                        <td colspan="4">No employee activity.</td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php elseif ($report === 'trends'): ?>

<div class="an-panel">

    <h2>Monthly Revenue Trends</h2>

    <p class="an-muted">
        Posted payments grouped by payment month.
        Reversed payments are excluded.
    </p>

    <?php
    $maximum = max(
        1,
        ...array_map(
            fn($t) => (float)$t['collections'],
            $trends
        )
    );
    ?>

    <div class="an-trend-chart">

        <?php foreach ($trends as $t): ?>

            <div class="an-trend-column">

                <strong>
                    <?= analyticsMoney($t['collections']) ?>
                </strong>

                <div class="an-bar-track">

                    <div class="an-bar"
                         style="height:<?= analyticsRate(
                            $t['collections'], $maximum
                         ) ?>%">
                    </div>

                </div>

                <span><?= e($t['month']) ?></span>

            </div>

        <?php endforeach; ?>

    </div>

    <?php if (!$trends): ?>

        <p class="an-muted">
            No posted payments in this date range.
        </p>

    <?php endif; ?>

</div>

<?php elseif ($report === 'claims'): ?>

<div class="an-panel">

    <h2>Claim Financial Register</h2>

    <div class="table-responsive">

        <table class="data-table">

            <thead>

                <tr>
                    <th>Claim Number</th>
                    <th>Practice</th>
                    <th>Service Date</th>
                    <th>Status</th>
                    <th>Billed</th>
                    <th>Paid</th>
                    <th>Adjustments</th>
                    <th>Balance</th>
                </tr>

            </thead>

            <tbody>

                <?php foreach ($claims as $c): ?>

                    <tr>

                        <td>

                            <a class="an-teal"
                               href="../claims/view.php?id=<?= (int)$c['id'] ?>">

                                <?= e($c['claim_number']) ?>

                            </a>

                        </td>

                        <td><?= e($c['practice_name']) ?></td>

                        <td><?= usDate($c['service_date']) ?></td>

                        <td>
                            <?= e(ucwords(str_replace(
                                '_', ' ', $c['status']
                            ))) ?>
                        </td>

                        <td><?= analyticsMoney($c['total_billed']) ?></td>

                        <td><?= analyticsMoney($c['total_paid']) ?></td>

                        <td><?= analyticsMoney($c['total_adjustment']) ?></td>

                        <td><?= analyticsMoney($c['outstanding_balance']) ?></td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$claims): ?>

                    <tr>
                        <td colspan="8">No claims found.</td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>