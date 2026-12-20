<?php

require_once __DIR__ .
    '/../../config/employee-functions.php';

$user = employeeAdmin();

$employees = employeeList();

$employeeId = max(0, (int)($_GET['employee'] ?? 0));

$module = trim((string)($_GET['module'] ?? ''));

$where = 'a.organization_id = ?';

$params = [$user['organization_id']];

if ($employeeId) {

    if (!getEmployee($employeeId)) {

        http_response_code(404);

        exit('Employee not found.');
    }

    $where .= ' AND a.user_id = ?';

    $params[] = $employeeId;
}

if ($module !== '') {

    $where .= ' AND a.module = ?';

    $params[] = $module;
}

$logs = employeeQuery("
    SELECT
        a.id,
        a.action,
        a.module,
        a.description,
        a.record_id,
        a.created_at,
        u.full_name

    FROM activity_logs a

    LEFT JOIN users u
        ON u.id = a.user_id

    WHERE $where

    ORDER BY a.created_at DESC, a.id DESC

    LIMIT 200
", $params)->fetchAll();

$modules = employeeQuery("
    SELECT DISTINCT module
    FROM activity_logs
    WHERE organization_id = ?
    ORDER BY module
", [
    $user['organization_id']
])->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Employee Activity';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/employees.css">

<div class="emp-hero">

    <div>

        <span class="emp-eyebrow">
            WORKFORCE MONITORING
        </span>

        <h1>Employee Activity</h1>

        <p>
            Review recorded employee actions
            across the revenue cycle.
        </p>

    </div>

    <a href="index.php" class="secondary-btn">
        Back to Employees
    </a>

</div>

<section class="emp-panel">

    <h2>Activity Filters</h2>

    <form method="GET" class="emp-filters">

        <select name="employee">

            <option value="0">All Employees</option>

            <?php foreach ($employees as $employee): ?>

                <option value="<?= (int)$employee['id'] ?>"
                    <?= $employeeId === (int)$employee['id']
                        ? 'selected' : '' ?>>

                    <?= e($employee['full_name']) ?>

                </option>

            <?php endforeach; ?>

        </select>

        <select name="module">

            <option value="">All Modules</option>

            <?php foreach ($modules as $item): ?>

                <option value="<?= e($item) ?>"
                    <?= $module === $item
                        ? 'selected' : '' ?>>

                    <?= e(ucwords(
                        str_replace('_', ' ', $item)
                    )) ?>

                </option>

            <?php endforeach; ?>

        </select>

        <button type="submit" class="primary-btn">
            Apply Filters
        </button>

    </form>

</section>

<section class="emp-panel">

    <h2>Recent Activity Timeline</h2>

    <p class="emp-muted">
        Showing up to 200 matching audit events.
        All timestamps are UTC.
    </p>

    <div class="emp-timeline">

        <?php foreach ($logs as $log): ?>

            <article class="emp-event">

                <div class="emp-event-icon">
                    <i data-lucide="activity"></i>
                </div>

                <div class="emp-event-content">

                    <div class="emp-event-heading">

                        <strong>

                            <?= e(ucwords(str_replace(
                                '_',
                                ' ',
                                $log['action']
                            ))) ?>

                        </strong>

                        <small>
                            <?= e($log['created_at']) ?> UTC
                        </small>

                    </div>

                    <span class="emp-teal">

                        <?= e($log['full_name'] ?? 'System') ?>

                        ·

                        <?= e(ucfirst($log['module'])) ?>

                    </span>

                    <p>
                        <?= e($log['description'] ?? '') ?>
                    </p>

                    <?php if ($log['record_id']): ?>

                        <small class="emp-muted">

                            Record #<?= e($log['record_id']) ?>

                        </small>

                    <?php endif; ?>

                </div>

            </article>

        <?php endforeach; ?>

        <?php if (!$logs): ?>

            <p class="emp-muted">
                No matching activity records found.
            </p>

        <?php endif; ?>

    </div>

</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>