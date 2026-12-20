<?php

require_once __DIR__ .
    '/../../config/security-functions.php';

requirePermission('audit.view');

$auditActor = requireLogin();

$auditStats = securityStats();

$auditFilters = [
    'search' => (string)($_GET['search'] ?? ''),
    'module' => (string)($_GET['module'] ?? '')
];

$auditRecords = securityLogs($auditFilters);

$auditModules = securityQuery("
    SELECT DISTINCT module
    FROM activity_logs
    WHERE organization_id = ?
    ORDER BY module
", [
    $auditActor['organization_id']
])->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'System Audit Center';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/security.css">

<div class="sec-hero">

    <div>
        <span class="sec-eyebrow">
            SECURITY & ACCOUNTABILITY
        </span>

        <h1>System Audit Center</h1>

        <p>
            Monitor recorded system actions and
            employee activity across your organization.
        </p>
    </div>

    <a href="security.php" class="primary-btn">
        <i data-lucide="shield-check"></i>
        Login Security
    </a>

</div>

<div class="sec-stats">

    <?php foreach ([
        ['Active Employees', $auditStats['employees'], 'users'],
        ['Total Audit Events', $auditStats['events'], 'activity'],
        ['Recorded Failed Logins (24h)', $auditStats['attempts'], 'shield-alert']
    ] as $auditCard): ?>

        <article class="sec-stat">

            <i data-lucide="<?= e($auditCard[2]) ?>"></i>

            <span><?= e($auditCard[0]) ?></span>

            <h2><?= (int)$auditCard[1] ?></h2>

        </article>

    <?php endforeach; ?>

</div>

<section class="sec-panel">

    <div class="sec-heading">

        <h2>Activity Register</h2>

        <form method="POST" action="export.php">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e($_SESSION['csrf_token']) ?>">

            <input type="hidden"
                   name="search"
                   value="<?= e($auditFilters['search']) ?>">

            <input type="hidden"
                   name="module"
                   value="<?= e($auditFilters['module']) ?>">

            <button class="secondary-btn" type="submit">

                <i data-lucide="download"></i>

                Export CSV

            </button>

        </form>

    </div>

    <form method="GET" class="sec-filters">

        <input type="search"
               name="search"
               value="<?= e($auditFilters['search']) ?>"
               placeholder="Search employee or activity...">

        <select name="module">

            <option value="">All Modules</option>

            <?php foreach ($auditModules as $auditModule): ?>

                <option value="<?= e($auditModule) ?>"
                    <?= $auditFilters['module'] === $auditModule
                        ? 'selected' : '' ?>>

                    <?= e(ucfirst($auditModule)) ?>

                </option>

            <?php endforeach; ?>

        </select>

        <button class="primary-btn">
            Search
        </button>

    </form>

    <p class="sec-muted">
        Showing up to 200 matching events.
        All timestamps are UTC.
    </p>

    <div class="table-responsive">

        <table class="data-table">

            <thead>
                <tr>
                    <th>Employee</th>
                    <th>Action</th>
                    <th>Module</th>
                    <th>Description</th>
                    <th>Record</th>
                    <th>Timestamp</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($auditRecords as $auditRecord): ?>

                    <tr>

                        <td>
                            <?= e($auditRecord['full_name'] ?? 'System') ?>
                        </td>

                        <td class="sec-teal">

                            <?= e(ucwords(str_replace(
                                '_',
                                ' ',
                                $auditRecord['action']
                            ))) ?>

                        </td>

                        <td><?= e($auditRecord['module']) ?></td>

                        <td><?= e($auditRecord['description'] ?? '') ?></td>

                        <td><?= e($auditRecord['record_id'] ?? '—') ?></td>

                        <td><?= e($auditRecord['created_at']) ?></td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$auditRecords): ?>

                    <tr>
                        <td colspan="6">
                            No matching audit events found.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

<div class="sec-notice">

    <i data-lucide="shield-check"></i>

    Audit records are read-only through this interface.
    Recorded events support operational accountability.

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>