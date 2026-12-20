<?php

require_once __DIR__ .
    '/../../config/employee-functions.php';

/*
|--------------------------------------------------------------------------
| MEDX SOFT - Roles & Permissions
|--------------------------------------------------------------------------
*/

$employeeRoleList = employeeRoles();

$employeePermissionList = employeeQuery("
    SELECT *
    FROM permissions
    ORDER BY permission_slug
")->fetchAll();

$employeeRoleAssignments = employeeQuery("
    SELECT role_id, permission_id
    FROM role_permissions
")->fetchAll();

$employeePermissionMatrix = [];

foreach ($employeeRoleAssignments as $assignment) {

    $employeePermissionMatrix[
        (int)$assignment['role_id']
    ][
        (int)$assignment['permission_id']
    ] = true;
}

$pageTitle = 'Roles & Permissions';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/employees.css">

<div class="emp-hero">

    <div>

        <span class="emp-eyebrow">
            ROLE-BASED ACCESS CONTROL
        </span>

        <h1>Roles & Permissions</h1>

        <p>
            Review configured professional roles
            and system access privileges.
        </p>

    </div>

    <a href="index.php" class="secondary-btn">

        <i data-lucide="arrow-left"></i>

        Back to Employees

    </a>

</div>

<div class="emp-stats">

    <div class="emp-stat">

        <div class="emp-icon teal">
            <i data-lucide="shield-check"></i>
        </div>

        <span>Professional Roles</span>

        <h2><?= count($employeeRoleList) ?></h2>

    </div>

    <div class="emp-stat">

        <div class="emp-icon blue">
            <i data-lucide="key-round"></i>
        </div>

        <span>System Permissions</span>

        <h2><?= count($employeePermissionList) ?></h2>

    </div>

    <div class="emp-stat">

        <div class="emp-icon amber">
            <i data-lucide="network"></i>
        </div>

        <span>Permission Assignments</span>

        <h2><?= count($employeeRoleAssignments) ?></h2>

    </div>

    <div class="emp-stat">

        <div class="emp-icon teal">
            <i data-lucide="lock-keyhole"></i>
        </div>

        <span>Access Control</span>

        <h2>RBAC</h2>

    </div>

</div>

<div class="emp-role-grid emp-role-summary">

    <?php foreach ($employeeRoleList as $employeeRole): ?>

        <?php

        $employeeRoleId = (int)$employeeRole['id'];

        $roleIcon = match ($employeeRole['role_slug']) {

            'admin' => 'shield-check',

            'medical_biller' => 'receipt',

            'medical_coder' => 'code',

            'ar_specialist' => 'wallet',

            'payment_poster' => 'credit-card',

            'rcm_manager' => 'chart-no-axes-combined',

            default => 'user-round'
        };

        $roleColor = match ($employeeRole['role_slug']) {

            'admin' => 'teal',

            'medical_biller' => 'blue',

            'medical_coder' => 'teal',

            'ar_specialist' => 'amber',

            'payment_poster' => 'teal',

            'rcm_manager' => 'blue',

            default => 'blue'
        };

        $rolePermissionCount = count(
            $employeePermissionMatrix[$employeeRoleId] ?? []
        );

        ?>

        <article class="emp-panel">

            <div class="emp-icon <?= e($roleColor) ?>">

                <i data-lucide="<?= e($roleIcon) ?>"></i>

            </div>

            <h3>
                <?= e($employeeRole['role_name']) ?>
            </h3>

            <p class="emp-muted">

                <?= e($employeeRole['description'] ?? '') ?>

            </p>

            <strong class="emp-teal">

                <?= $rolePermissionCount ?>

                Permissions

            </strong>

            <div style="
                height: 6px;
                background: #26364a;
                border-radius: 10px;
                margin-top: 15px;
                overflow: hidden;
            ">

                <div style="
                    height: 100%;
                    background: #2dd4bf;
                    border-radius: 10px;
                    width: <?= min(
                        100,
                        ($rolePermissionCount /
                        max(1, count($employeePermissionList))) * 100
                    ) ?>%;
                "></div>

            </div>

        </article>

    <?php endforeach; ?>

</div>

<section class="emp-panel">

    <h2>

        <i data-lucide="shield-check"></i>

        System Permission Matrix

    </h2>

    <p class="emp-muted">

        Review the access privileges assigned to
        each professional role.

    </p>

    <div style="
        display: flex;
        gap: 20px;
        flex-wrap: wrap;
        margin: 20px 0;
    ">

        <span class="emp-teal">

            <i data-lucide="check-circle"></i>

            Allowed

        </span>

        <span class="emp-muted">

            <i data-lucide="minus"></i>

            Restricted

        </span>

    </div>

    <div class="table-responsive">

        <table class="data-table emp-matrix">

            <thead>

                <tr>

                    <th>Permission</th>

                    <?php foreach (
                        $employeeRoleList as $employeeRole
                    ): ?>

                        <th>

                            <?= e($employeeRole['role_name']) ?>

                        </th>

                    <?php endforeach; ?>

                </tr>

            </thead>

            <tbody>

                <?php foreach (
                    $employeePermissionList as $employeePermission
                ): ?>

                    <tr>

                        <td>

                            <strong>

                                <?= e(
                                    $employeePermission['permission_name']
                                ) ?>

                            </strong>

                            <small class="emp-muted">

                                <?= e(
                                    $employeePermission['permission_slug']
                                ) ?>

                            </small>

                        </td>

                        <?php foreach (
                            $employeeRoleList as $employeeRole
                        ): ?>

                            <?php

                            $matrixRoleId =
                                (int)$employeeRole['id'];

                            $matrixPermissionId =
                                (int)$employeePermission['id'];

                            $isAllowed = !empty(
                                $employeePermissionMatrix[
                                    $matrixRoleId
                                ][
                                    $matrixPermissionId
                                ]
                            );

                            ?>

                            <td>

                                <?php if ($isAllowed): ?>

                                    <span class="emp-allowed"
                                          title="Allowed">

                                        <i data-lucide="check-circle"></i>

                                    </span>

                                <?php else: ?>

                                    <span class="emp-denied"
                                          title="Restricted">

                                        <i data-lucide="minus"></i>

                                    </span>

                                <?php endif; ?>

                            </td>

                        <?php endforeach; ?>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$employeePermissionList): ?>

                    <tr>

                        <td colspan="<?= count($employeeRoleList) + 1 ?>">

                            No system permissions configured.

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

        <strong>Role-Based Access Control</strong>

        <p>

            Employees with multiple roles receive the
            combined permissions of their assigned roles.

            Practice assignments and organization membership
            provide additional access restrictions.

        </p>

    </div>

</div>

<div class="emp-notice">

    This permission matrix is read-only because the
    current role definitions are shared system-wide.

    Employee roles can be assigned or updated from
    the Employee Management module.

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>