<?php

require_once __DIR__ .
    '/../config/dashboard-functions.php';

requirePermission('dashboard.view');

$dashActor = requireLogin();
if(isset($dashActor['provider_account'])){header('Location: '.BASE_URL.'dashboards/provider.php');exit;}

$dashRoles = getUserRoles();

$dashMetrics = dashboardMetrics();

$dashRevenue = dashboardRevenue();

$dashDistribution = dashboardClaimDistribution();

$dashClaims = dashboardRecentClaims();

$dashActions = dashboardActions();

$dashNotifications = notificationList(5);

$dashUnread = notificationUnreadCount();

$dashFinancialAccess = dashboardFinancialAccess();

$dashSettings = securitySettings();

$dashTimezone = new DateTimeZone(
    $dashSettings['timezone'] ?? 'America/New_York'
);

$dashDate = new DateTimeImmutable(
    'now',
    $dashTimezone
);

$dashFirstName = explode(
    ' ',
    trim($dashActor['full_name'])
)[0];

$dashRoleSlugs = array_column(
    $dashRoles,
    'role_slug'
);

$dashHeading = 'Revenue Cycle Workspace';

if (
    in_array('admin', $dashRoleSlugs, true) ||
    in_array('rcm_manager', $dashRoleSlugs, true)
) {

    $dashHeading =
        'Executive Revenue Command Center';

} elseif (
    in_array('medical_biller', $dashRoleSlugs, true)
) {

    $dashHeading = 'Medical Billing Workspace';

} elseif (
    in_array('medical_coder', $dashRoleSlugs, true)
) {

    $dashHeading = 'Medical Coding Workspace';

} elseif (
    in_array('ar_specialist', $dashRoleSlugs, true)
) {

    $dashHeading = 'Accounts Receivable Workspace';

} elseif (
    in_array('payment_poster', $dashRoleSlugs, true)
) {

    $dashHeading = 'Payment Posting Workspace';
} elseif (in_array('front_desk',$dashRoleSlugs,true)) {
    $dashHeading = 'Front Desk Workspace';
} elseif (in_array('clinical_intake',$dashRoleSlugs,true)) {
    $dashHeading = 'Clinical Intake Workspace';
} elseif (in_array('clinical_provider',$dashRoleSlugs,true)) {
    $dashHeading = 'Clinical Provider Workspace';
} elseif (in_array('diagnostic_staff',$dashRoleSlugs,true)) {
    $dashHeading = 'Diagnostic Workspace';
}

$dashCards = [

    [
        'Total Billed',
        'billed',
        'receipt',
        'blue',
        'money',
        'Submitted and adjudicated claims'
    ],

    [
        'Total Collections',
        'collected',
        'wallet',
        'teal',
        'money',
        'Recorded claim payments'
    ],

    [
        'Outstanding AR',
        'outstanding',
        'clock',
        'amber',
        'money',
        'Remaining claim balances'
    ],

    [
        'Outstanding Denials',
        'denied_amount',
        'shield-alert',
        'red',
        'money',
        'Unresolved denial amounts'
    ],

    [
        'Claim Readiness',
        'readiness',
        'shield-check',
        'teal',
        'percent',
        'Average recorded scrub score'
    ],

    [
        'Active Patients',
        'patients',
        'users',
        'purple',
        'number',
        'Authorized patient records'
    ],

    [
        'Total Claims',
        'claims',
        'files',
        'blue',
        'number',
        'Non-void claims'
    ],

    [
        'Active Practices',
        'practices',
        'building-2',
        'green',
        'number',
        'Authorized practice locations'
    ]
];

$dashCards = array_values(array_filter(
    $dashCards,
    function ($card) use ($dashMetrics) {

        return $dashMetrics[$card[1]] !== null;
    }
));

$dashMaxRevenue = 1;

foreach ($dashRevenue as $dashMonth) {

    $dashMaxRevenue = max(
        $dashMaxRevenue,
        $dashMonth['billed'],
        $dashMonth['collected']
    );
}

$dashClaimTotal = array_sum(
    array_column(
        $dashDistribution,
        'total'
    )
);

$pageTitle = 'RCM Dashboard';

require __DIR__ . '/../includes/header.php';
?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/executive.css">

<div class="exec-dashboard">

    <!-- Welcome Banner -->

    <section class="exec-hero">

        <div class="exec-hero-content">

            <div class="exec-eyebrow">

                <span class="exec-live-dot"></span>

                <?= e(strtoupper($dashHeading)) ?>

            </div>

            <h1>

                Welcome back,

                <span><?= e($dashFirstName) ?></span>

            </h1>

            <p>

                Monitor your revenue cycle, manage
                operational priorities and improve
                financial visibility.

            </p>

            <div class="exec-role-list">

                <?php foreach ($dashRoles as $dashRole): ?>

                    <span>

                        <i data-lucide="shield-check"></i>

                        <?= e($dashRole['role_name']) ?>

                    </span>

                <?php endforeach; ?>

            </div>

        </div>

        <div class="exec-hero-side">

            <div class="exec-hero-icon">

                <i data-lucide="chart-no-axes-combined"></i>

            </div>

            <strong>

                <?= e($dashDate->format('l')) ?>

            </strong>

            <span>

                <?= e($dashDate->format('m/d/Y')) ?>

            </span>

            <small>United States · USD</small>

        </div>

    </section>

    <!-- Simulation Notice -->

    <div class="exec-simulation">

        <i data-lucide="flask-conical"></i>

        <div>

            <strong>Integration Test Mode</strong>

            <span>

                Eligibility, clearinghouse responses and
                electronic remittance simulations are
                local tests; no payer connection is active.

            </span>

        </div>

        <a href="<?= BASE_URL ?>modules/settings/profile.php">

            My Profile

            <i data-lucide="arrow-right"></i>

        </a>

    </div>

    <!-- KPI Cards -->

    <div class="exec-metric-grid">

        <?php foreach ($dashCards as $dashCard): ?>

            <?php

            $dashValue = $dashMetrics[$dashCard[1]];

            if ($dashCard[4] === 'money') {

                $dashDisplay =
                    dashboardMoney($dashValue);

            } elseif ($dashCard[4] === 'percent') {

                $dashDisplay = $dashValue . '%';

            } else {

                $dashDisplay =
                    number_format((int)$dashValue);
            }

            ?>

            <article class="exec-metric">

                <div class="exec-metric-top">

                    <div class="exec-icon <?= e($dashCard[3]) ?>">

                        <i data-lucide="<?= e($dashCard[2]) ?>"></i>

                    </div>

                    <i class="exec-metric-arrow"
                       data-lucide="arrow-up-right"></i>

                </div>

                <span class="exec-metric-label">

                    <?= e($dashCard[0]) ?>

                </span>

                <h2><?= e($dashDisplay) ?></h2>

                <small><?= e($dashCard[5]) ?></small>

            </article>

        <?php endforeach; ?>

    </div>

    <!-- Financial Charts -->

    <?php if ($dashFinancialAccess): ?>

        <div class="exec-chart-layout">

            <section class="exec-panel">

                <div class="exec-panel-heading">

                    <div>

                        <h2>Revenue Performance</h2>

                        <p>Six-month financial overview</p>

                    </div>

                    <div class="exec-legend">

                        <span>
                            <b class="legend-teal"></b>
                            Billed
                        </span>

                        <span>
                            <b class="legend-blue"></b>
                            Collected
                        </span>

                    </div>

                </div>

                <div class="exec-chart">

                    <?php foreach ($dashRevenue as $dashMonth): ?>

                        <?php

                        $dashBilledHeight =
                            ($dashMonth['billed'] /
                            $dashMaxRevenue) * 100;

                        $dashCollectedHeight =
                            ($dashMonth['collected'] /
                            $dashMaxRevenue) * 100;

                        ?>

                        <div class="exec-chart-column">

                            <div class="exec-bars">

                                <div class="exec-bar billed"
                                     style="height: <?= $dashBilledHeight ?>%;"
                                     title="<?= e(
                                         dashboardMoney(
                                             $dashMonth['billed']
                                         )
                                     ) ?> billed">
                                </div>

                                <div class="exec-bar collected"
                                     style="height: <?= $dashCollectedHeight ?>%;"
                                     title="<?= e(
                                         dashboardMoney(
                                             $dashMonth['collected']
                                         )
                                     ) ?> collected">
                                </div>

                            </div>

                            <small>

                                <?= e($dashMonth['label']) ?>

                            </small>

                        </div>

                    <?php endforeach; ?>

                </div>

                <div class="exec-chart-note">

                    Billed amounts use claim service dates.
                    Collections use posted payment dates.

                </div>

            </section>

            <section class="exec-panel">

                <div class="exec-panel-heading">

                    <div>

                        <h2>Gross Collection Ratio</h2>

                        <p>Collections versus billed amount</p>

                    </div>

                    <div class="exec-icon teal">

                        <i data-lucide="chart-pie"></i>

                    </div>

                </div>

                <?php

                $dashRatio =
                    $dashMetrics['collection_ratio'];

                $dashRingValue = max(
                    0,
                    min(100, $dashRatio ?? 0)
                );

                ?>

                <div class="exec-ring"
                     style="--progress: <?= $dashRingValue ?>%;">

                    <div class="exec-ring-inner">

                        <strong>

                            <?= $dashRatio !== null
                                ? e($dashRatio . '%')
                                : 'N/A' ?>

                        </strong>

                        <span>Gross Ratio</span>

                    </div>

                </div>

                <div class="exec-financial-detail">

                    <span>Total Collections</span>

                    <strong class="exec-teal">

                        <?= dashboardMoney(
                            $dashMetrics['collected']
                        ) ?>

                    </strong>

                </div>

                <div class="exec-financial-detail">

                    <span>Total Adjustments</span>

                    <strong>

                        <?= dashboardMoney(
                            $dashMetrics['adjustments']
                        ) ?>

                    </strong>

                </div>

                <div class="exec-financial-detail">

                    <span>Outstanding Balance</span>

                    <strong class="exec-amber">

                        <?= dashboardMoney(
                            $dashMetrics['outstanding']
                        ) ?>

                    </strong>

                </div>

            </section>

        </div>

    <?php endif; ?>

    <!-- Claim Distribution -->

    <?php if (hasPermission('claims.view')): ?>

        <section class="exec-panel">

            <div class="exec-panel-heading">

                <div>

                    <h2>Claim Lifecycle Overview</h2>

                    <p>Current claim status distribution</p>

                </div>

                <a class="secondary-btn"
                   href="<?= BASE_URL ?>modules/claims/">

                    View Claims

                </a>

            </div>

            <?php foreach ($dashDistribution as $dashStatus): ?>

                <?php

                $dashPercentage = $dashClaimTotal > 0

                    ? (
                        $dashStatus['total'] /
                        $dashClaimTotal
                    ) * 100

                    : 0;

                ?>

                <div class="exec-distribution">

                    <div class="exec-distribution-label">

                        <span>

                            <?= e(dashboardLabel(
                                $dashStatus['status']
                            )) ?>

                        </span>

                        <strong>

                            <?= (int)$dashStatus['total'] ?>

                        </strong>

                    </div>

                    <div class="exec-progress">

                        <div class="<?= e(
                            dashboardStatusColor(
                                $dashStatus['status']
                            )
                        ) ?>"
                             style="width: <?= $dashPercentage ?>%;">

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

            <?php if (!$dashDistribution): ?>

                <div class="exec-empty">

                    <i data-lucide="files"></i>

                    <p>No claims available yet.</p>

                </div>

            <?php endif; ?>

        </section>

    <?php endif; ?>

    <!-- Operational Insights -->

    <div class="exec-insight-layout">

        <section class="exec-panel">

            <div class="exec-panel-heading">

                <div>

                    <h2>Intelligent Operational Insights</h2>

                    <p>Rule-based workflow priorities</p>

                </div>

                <div class="exec-icon purple">

                    <i data-lucide="brain-circuit"></i>

                </div>

            </div>

            <?php

            $dashInsights = [

                [
                    'claims.view',
                    'Claims Requiring Review',
                    'review_claims',
                    'file-warning',
                    'amber',
                    'modules/claims/'
                ],

                [
                    'denials.manage',
                    'Unresolved Denials',
                    'denials',
                    'shield-alert',
                    'red',
                    'modules/denials/'
                ],

                [
                    'payments.manage',
                    'Open Financial Alerts',
                    'financial_alerts',
                    'trending-down',
                    'red',
                    'modules/payments/'
                ],

                [
                    'users.manage',
                    'Active Employees',
                    'employees',
                    'users',
                    'blue',
                    'modules/employees/'
                ]
            ];

            $dashInsightCount = 0;

            ?>

            <?php foreach ($dashInsights as $dashInsight): ?>

                <?php

                if (
                    !hasPermission($dashInsight[0]) ||
                    $dashMetrics[$dashInsight[2]] === null
                ) {
                    continue;
                }

                $dashInsightCount++;

                ?>

                <a class="exec-insight-row"
                   href="<?= BASE_URL . e($dashInsight[5]) ?>">

                    <div class="exec-icon <?= e($dashInsight[4]) ?>">

                        <i data-lucide="<?= e($dashInsight[3]) ?>"></i>

                    </div>

                    <div class="exec-insight-name">

                        <strong>

                            <?= e($dashInsight[1]) ?>

                        </strong>

                        <small>Review workflow</small>

                    </div>

                    <strong class="exec-insight-count">

                        <?= (int)$dashMetrics[$dashInsight[2]] ?>

                    </strong>

                    <i data-lucide="chevron-right"></i>

                </a>

            <?php endforeach; ?>

            <?php if ($dashInsightCount === 0): ?>

                <div class="exec-empty">

                    <p>

                        Use your authorized workspace
                        actions to manage daily operations.

                    </p>

                </div>

            <?php endif; ?>

        </section>

        <!-- Notifications -->

        <section class="exec-panel">

            <div class="exec-panel-heading">

                <div>

                    <h2>Smart Notifications</h2>

                    <p><?= $dashUnread ?> unread alerts</p>

                </div>

                <a class="secondary-btn"
                   href="<?= BASE_URL ?>modules/notifications/">

                    View All

                </a>

            </div>

            <?php foreach ($dashNotifications as $dashNotice): ?>

                <div class="exec-notification">

                    <div class="exec-icon <?=

                        $dashNotice['severity'] === 'critical'
                            ? 'red'
                            : (
                                $dashNotice['severity'] === 'warning'
                                    ? 'amber'
                                    : 'teal'
                            )

                    ?>">

                        <i data-lucide="bell-ring"></i>

                    </div>

                    <div>

                        <strong>

                            <?= e($dashNotice['title']) ?>

                        </strong>

                        <p>

                            <?= e($dashNotice['message']) ?>

                        </p>

                        <small>

                            <?= e($dashNotice['created_at']) ?> UTC

                        </small>

                    </div>

                </div>

            <?php endforeach; ?>

            <?php if (!$dashNotifications): ?>

                <div class="exec-empty">

                    <i data-lucide="bell-off"></i>

                    <p>No notifications available.</p>

                </div>

            <?php endif; ?>

        </section>

    </div>

    <!-- Quick Actions -->

    <section class="exec-panel">

        <div class="exec-panel-heading">

            <div>

                <h2>Quick Workspace Actions</h2>

                <p>Access your authorized RCM modules</p>

            </div>

        </div>

        <div class="exec-action-grid">

            <?php foreach ($dashActions as $dashAction): ?>

                <a class="exec-action-card"
                   href="<?= BASE_URL . e($dashAction[4]) ?>">

                    <div class="exec-icon <?= e($dashAction[5]) ?>">

                        <i data-lucide="<?= e($dashAction[3]) ?>"></i>

                    </div>

                    <strong><?= e($dashAction[1]) ?></strong>

                    <p><?= e($dashAction[2]) ?></p>

                    <span>

                        Open Module

                        <i data-lucide="arrow-right"></i>

                    </span>

                </a>

            <?php endforeach; ?>

        </div>

    </section>

    <!-- Recent Claims -->

    <?php if (hasPermission('claims.view')): ?>

        <section class="exec-panel">

            <div class="exec-panel-heading">

                <div>

                    <h2>Recent Claims</h2>

                    <p>Latest authorized claim records</p>

                </div>

                <a class="secondary-btn"
                   href="<?= BASE_URL ?>modules/claims/">

                    All Claims

                </a>

            </div>

            <div class="table-responsive">

                <table class="data-table">

                    <thead>

                        <tr>

                            <th>Claim Number</th>
                            <th>Patient</th>
                            <th>Service Date</th>
                            <th>Readiness</th>

                            <?php if ($dashFinancialAccess): ?>

                                <th>Billed</th>
                                <th>Balance</th>

                            <?php endif; ?>

                            <th>Status</th>
                            <th>Action</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($dashClaims as $dashClaim): ?>

                            <tr>

                                <td class="exec-teal">

                                    <?= e($dashClaim['claim_number']) ?>

                                </td>

                                <td>

                                    <?= e($dashClaim['patient_name']) ?>

                                </td>

                                <td>

                                    <?= e(date(
                                        'm/d/Y',
                                        strtotime(
                                            $dashClaim['service_date']
                                        )
                                    )) ?>

                                </td>

                                <td>

                                    <?= $dashClaim['scrubbed_at']
                                        ? (int)$dashClaim['readiness_score'] . '%'
                                        : 'Not scrubbed' ?>

                                </td>

                                <?php if ($dashFinancialAccess): ?>

                                    <td>

                                        <?= dashboardMoney(
                                            $dashClaim['total_billed']
                                        ) ?>

                                    </td>

                                    <td>

                                        <?= dashboardMoney(
                                            $dashClaim['outstanding_balance']
                                        ) ?>

                                    </td>

                                <?php endif; ?>

                                <td>

                                    <span class="exec-status <?= e(
                                        dashboardStatusColor(
                                            $dashClaim['status']
                                        )
                                    ) ?>">

                                        <?= e(dashboardLabel(
                                            $dashClaim['status']
                                        )) ?>

                                    </span>

                                </td>

                                <td>

                                    <a class="exec-view"
                                       href="<?= BASE_URL ?>modules/claims/view.php?id=<?= (int)$dashClaim['id'] ?>">

                                        <i data-lucide="eye"></i>

                                    </a>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        <?php if (!$dashClaims): ?>

                            <tr>

                                <td colspan="<?= $dashFinancialAccess
                                    ? 8 : 6 ?>">

                                    No claim records available.

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    <?php endif; ?>

    <!-- Dashboard Footer -->

    <div class="exec-footer">

        <div>

            <i data-lucide="shield-check"></i>

            <span>

                Role-Based Access · Organization Isolation
                · Activity Logging

            </span>

        </div>

        <span>MEDX SOFT — Revenue Cycle Management</span>

    </div>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>