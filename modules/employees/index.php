<?php

require_once __DIR__ .
    '/../../config/employee-functions.php';

$employees = employeeList();

$stats = [
    'total' => count($employees),
    'active' => 0,
    'pending' => 0,
    'suspended' => 0
];

foreach ($employees as $employee) {

    if (
        $employee['status'] === 'suspended' ||
        $employee['membership_status'] === 'inactive'
    ) {
        $stats['suspended']++;
    } elseif ($employee['status'] === 'pending') {
        $stats['pending']++;
    } else {
        $stats['active']++;
    }
}

$search = trim((string)($_GET['search'] ?? ''));

$status = (string)($_GET['status'] ?? '');

$filtered = array_filter(
    $employees,
    function ($employee) use ($search, $status) {

        $text = implode(' ', [
            $employee['full_name'],
            $employee['email'],
            $employee['role_names']
        ]);

        return (
            $search === '' ||
            stripos($text, $search) !== false
        ) && (
            $status === '' ||
            $employee['status'] === $status
        );
    }
);

$pageTitle = 'Employee Management';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/employees.css">

<div class="emp-hero">

    <div>
        <span class="emp-eyebrow">
            WORKFORCE ADMINISTRATION
        </span>

        <h1>Employee Management</h1>

        <p>
            Manage employees, professional roles
            and practice access.
        </p>
    </div>

    <a href="create.php" class="primary-btn">
        <i data-lucide="user-plus"></i>
        Add Employee
    </a>

</div>

<?php if (!empty($_SESSION['employee_success'])): ?>

    <div class="module-alert success-alert">
        <?= e($_SESSION['employee_success']) ?>
    </div>

    <?php unset($_SESSION['employee_success']); ?>

<?php endif; ?>

<div class="emp-stats">

    <?php foreach ([
        ['Total Employees', $stats['total'], 'users', 'blue'],
        ['Active Employees', $stats['active'], 'user-check', 'teal'],
        ['Pending Verification', $stats['pending'], 'clock', 'amber'],
        ['Suspended / Disabled', $stats['suspended'], 'user-x', 'red']
    ] as $card): ?>

        <div class="emp-stat">

            <div class="emp-icon <?= e($card[3]) ?>">
                <i data-lucide="<?= e($card[2]) ?>"></i>
            </div>

            <span><?= e($card[0]) ?></span>

            <h2><?= (int)$card[1] ?></h2>

        </div>

    <?php endforeach; ?>

</div>

<div class="emp-shortcuts">

    <a href="roles.php">

        <i data-lucide="shield-check"></i>

        <div>
            <strong>Roles & Permissions</strong>
            <span>Review access privileges</span>
        </div>

        <i data-lucide="arrow-right"></i>

    </a>

    <a href="activity.php">

        <i data-lucide="activity"></i>

        <div>
            <strong>Employee Activity</strong>
            <span>Monitor workforce actions</span>
        </div>

        <i data-lucide="arrow-right"></i>

    </a>

</div>

<section class="emp-panel">

    <h2>Employee Directory</h2>

    <form method="GET" class="emp-filters">

        <input type="search"
               name="search"
               value="<?= e($search) ?>"
               placeholder="Search employees...">

        <select name="status">

            <option value="">All Statuses</option>

            <?php foreach (
                ['active', 'pending', 'suspended'] as $s
            ): ?>

                <option value="<?= e($s) ?>"
                    <?= $status === $s ? 'selected' : '' ?>>

                    <?= e(ucfirst($s)) ?>

                </option>

            <?php endforeach; ?>

        </select>

        <button class="primary-btn" type="submit">
            Search
        </button>

    </form>

    <div class="table-responsive">

        <table class="data-table">

            <thead>
                <tr>
                    <th>Employee</th>
                    <th>Roles</th>
                    <th>Practices</th>
                    <th>Status</th>
                    <th>Last Login (UTC)</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($filtered as $employee): ?>

                    <?php
                    $displayStatus =
                        $employee['membership_status'] === 'inactive'
                        ? 'disabled'
                        : $employee['status'];
                    ?>

                    <tr>

                        <td>

                            <div class="emp-person">

                                <div class="emp-avatar">

                                    <?= e(mb_strtoupper(
                                        mb_substr(
                                            $employee['full_name'],
                                            0,
                                            2
                                        )
                                    )) ?>

                                </div>

                                <div>

                                    <strong>
                                        <?= e($employee['full_name']) ?>
                                    </strong>

                                    <small>
                                        <?= e($employee['email']) ?>
                                    </small>

                                </div>

                            </div>

                        </td>

                        <td>
                            <?= e($employee['role_names'] ?? 'Unassigned') ?>
                        </td>

                        <td>
                            <?= (int)$employee['practice_count'] ?>
                        </td>

                        <td>

                            <span class="emp-status <?= e($displayStatus) ?>">
                                <?= e(ucfirst($displayStatus)) ?>
                            </span>

                        </td>

                        <td>
                            <?= e($employee['last_login'] ?? 'Never') ?>
                        </td>

                        <td>

                            <a class="emp-edit"
                               href="edit.php?id=<?= (int)$employee['id'] ?>">

                                <i data-lucide="square-pen"></i>
                                Edit

                            </a>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$filtered): ?>

                    <tr>
                        <td colspan="6">
                            No matching employees found.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

<div class="emp-security">

    <i data-lucide="shield-check"></i>

    <div>

        <strong>Secure Workforce Management</strong>

        <p>
            Employee access is controlled through organization
            membership, assigned roles and practice permissions.
        </p>

    </div>

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>