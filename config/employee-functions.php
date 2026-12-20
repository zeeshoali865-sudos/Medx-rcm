<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

requirePermission('users.manage');

function employeeQuery(
    string $sql,
    array $params = []
): PDOStatement {
    global $pdo;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt;
}

function employeeAdmin(): array
{
    $user = requireLogin();

    $roles = getUserRoles();

    if (!in_array(
        'admin',
        array_column($roles, 'role_slug'),
        true
    )) {
        http_response_code(403);
        exit('Administrator access required.');
    }

    return $user;
}

employeeAdmin();

function employeeRoles(): array
{
    return employeeQuery("
        SELECT *
        FROM roles
        ORDER BY id
    ")->fetchAll();
}

function employeePractices(): array
{
    $user = employeeAdmin();

    return employeeQuery("
        SELECT id, practice_name, practice_code
        FROM practices
        WHERE organization_id = ?
          AND status = 'active'
        ORDER BY practice_name
    ", [
        $user['organization_id']
    ])->fetchAll();
}

function employeeList(): array
{
    $user = employeeAdmin();

    return employeeQuery("
        SELECT
            u.id,
            u.full_name,
            u.email,
            u.phone,
            u.status,
            u.last_login,
            u.created_at,
            om.status AS membership_status,

            (
                SELECT GROUP_CONCAT(
                    r.role_name
                    ORDER BY r.id
                    SEPARATOR ', '
                )
                FROM user_roles ur
                INNER JOIN roles r
                    ON r.id = ur.role_id
                WHERE ur.user_id = u.id
                  AND ur.organization_id =
                      om.organization_id
            ) AS role_names,

            (
                SELECT COUNT(*)
                FROM practice_assignments pa
                WHERE pa.user_id = u.id
                  AND pa.organization_id =
                      om.organization_id
            ) AS practice_count

        FROM users u

        INNER JOIN organization_members om
            ON om.user_id = u.id

        WHERE om.organization_id = ?

        ORDER BY u.created_at DESC, u.id DESC
    ", [
        $user['organization_id']
    ])->fetchAll();
}

function getEmployee(int $id): ?array
{
    $user = employeeAdmin();

    $employee = employeeQuery("
        SELECT
            u.id,
            u.full_name,
            u.email,
            u.phone,
            u.status,
            u.last_login,
            om.status AS membership_status

        FROM users u

        INNER JOIN organization_members om
            ON om.user_id = u.id

        WHERE om.organization_id = ?
          AND u.id = ?
    ", [
        $user['organization_id'],
        $id
    ])->fetch();

    if (!$employee) {
        return null;
    }

    $employee['role_ids'] = array_map(
        'intval',
        employeeQuery("
            SELECT role_id
            FROM user_roles
            WHERE organization_id = ?
              AND user_id = ?
        ", [
            $user['organization_id'],
            $id
        ])->fetchAll(PDO::FETCH_COLUMN)
    );

    $employee['practice_ids'] = array_map(
        'intval',
        employeeQuery("
            SELECT practice_id
            FROM practice_assignments
            WHERE organization_id = ?
              AND user_id = ?
        ", [
            $user['organization_id'],
            $id
        ])->fetchAll(PDO::FETCH_COLUMN)
    );

    return $employee;
}

function employeeAudit(
    string $action,
    int $employeeId,
    string $description
): void {
    $user = employeeAdmin();

    employeeQuery("
        INSERT INTO activity_logs (
            organization_id,
            user_id,
            action,
            module,
            record_id,
            description,
            ip_address
        )
        VALUES (?, ?, ?, 'employees', ?, ?, ?)
    ", [
        $user['organization_id'],
        $user['id'],
        $action,
        $employeeId,
        $description,
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}

function employeeDefaults(): array
{
    return [
        'full_name' => '',
        'email' => '',
        'phone' => '',
        'status' => 'pending',
        'membership_status' => 'active',
        'role_ids' => [],
        'practice_ids' => []
    ];
}

function employeeIds($values): array
{
    if (!is_array($values)) {
        return [];
    }

    return array_values(array_unique(
        array_filter(
            array_map(
                static fn($v) =>
                    is_scalar($v) ? (int)$v : 0,
                $values
            ),
            static fn($v) => $v > 0
        )
    ));
}

function saveEmployee(
    array $input,
    int $id = 0
): int {
    global $pdo;

    $actor = employeeAdmin();

    $org = (int)$actor['organization_id'];

    $name = trim((string)($input['full_name'] ?? ''));

    $email = strtolower(trim(
        (string)($input['email'] ?? '')
    ));

    $phone = trim((string)($input['phone'] ?? ''));

    $password = (string)($input['password'] ?? '');

    $status = (string)($input['status'] ?? 'pending');

    $membership = (string)(
        $input['membership_status'] ?? 'active'
    );

    $roles = employeeIds($input['role_ids'] ?? []);

    $practices = employeeIds(
        $input['practice_ids'] ?? []
    );

    if ($name === '' || mb_strlen($name) > 150) {
        throw new RuntimeException(
            'Enter a valid employee name.'
        );
    }

    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 191
    ) {
        throw new RuntimeException(
            'Enter a valid email address.'
        );
    }

    if (mb_strlen($phone) > 30) {
        throw new RuntimeException(
            'Phone number is too long.'
        );
    }

    if (!in_array(
        $status,
        ['pending', 'active', 'suspended'],
        true
    )) {
        throw new RuntimeException(
            'Invalid account status.'
        );
    }

    if (!in_array(
        $membership,
        ['active', 'inactive'],
        true
    )) {
        throw new RuntimeException(
            'Invalid membership status.'
        );
    }

    if (!$roles) {
        throw new RuntimeException(
            'Assign at least one employee role.'
        );
    }

    if (!$id || $password !== '') {

        if (
            strlen($password) < 12 ||
            strlen($password) > 72
        ) {
            throw new RuntimeException(
                'Password must contain 12 to 72 bytes.'
            );
        }
    }

    $pdo->beginTransaction();

    try {

        employeeQuery("
            SELECT id
            FROM organizations
            WHERE id = ?
            FOR UPDATE
        ", [$org]);

        $roleRows = employeeRoles();

        $validRoles = array_map(
            'intval',
            array_column($roleRows, 'id')
        );

        if(providerAccountsInstalled()){
            $clinicalRoleId=0;foreach($roleRows as $role)if($role['role_slug']==='clinical_provider')$clinicalRoleId=(int)$role['id'];
            if($id&&providerAccountState($id,$org))throw new RuntimeException('Manage this linked clinical account from the Provider Directory.');
            if($clinicalRoleId&&in_array($clinicalRoleId,$roles,true)&&(!$id||!employeeQuery("SELECT 1 FROM user_roles WHERE organization_id=? AND user_id=? AND role_id=?",[$org,$id,$clinicalRoleId])->fetchColumn()))throw new RuntimeException('Create or link clinical provider accounts from the Provider Directory.');
        }
        if (array_diff($roles, $validRoles)) {
            throw new RuntimeException(
                'Invalid role assignment.'
            );
        }

        $adminRoleId = 0;

        foreach ($roleRows as $role) {
            if ($role['role_slug'] === 'admin') {
                $adminRoleId = (int)$role['id'];
            }
        }

        if (!$adminRoleId) {
            throw new RuntimeException(
                'Administrator role is missing.'
            );
        }

        $validPractices = array_map(
            'intval',
            array_column(employeePractices(), 'id')
        );

        if (array_diff($practices, $validPractices)) {
            throw new RuntimeException(
                'Invalid practice assignment.'
            );
        }

        if (
            $status === 'active' &&
            $membership === 'active' &&
            !in_array($adminRoleId, $roles, true) &&
            !$practices
        ) {
            throw new RuntimeException(
                'Active employees require at least one practice.'
            );
        }

        $existing = null;

        if ($id) {

            $existing = getEmployee($id);

            if (!$existing) {
                throw new RuntimeException(
                    'Employee not found.'
                );
            }

            employeeQuery("
                SELECT id
                FROM users
                WHERE id = ?
                FOR UPDATE
            ", [$id]);

            $memberships = (int)employeeQuery("
                SELECT COUNT(*)
                FROM organization_members
                WHERE user_id = ?
            ", [$id])->fetchColumn();

            if ($memberships > 1) {
                throw new RuntimeException(
                    'Shared organization accounts cannot be edited here.'
                );
            }

            if ($id === (int)$actor['id']) {

                if (
                    $status !== 'active' ||
                    $membership !== 'active' ||
                    !in_array(
                        $adminRoleId,
                        $roles,
                        true
                    )
                ) {
                    throw new RuntimeException(
                        'You cannot remove your own administrator access.'
                    );
                }
            }
        }

        $duplicate = employeeQuery("
            SELECT id
            FROM users
            WHERE email = ?
              AND id <> ?
        ", [
            $email,
            $id
        ])->fetchColumn();

        if ($duplicate) {
            throw new RuntimeException(
                'This email address is already registered.'
            );
        }

        if ($id) {

            employeeQuery("
                UPDATE users
                SET full_name = ?,
                    email = ?,
                    phone = ?,
                    status = ?
                WHERE id = ?
            ", [
                $name,
                $email,
                $phone ?: null,
                $status,
                $id
            ]);

            if ($password !== '') {

                employeeQuery("
                    UPDATE users
                    SET password = ?
                    WHERE id = ?
                ", [
                    password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    ),
                    $id
                ]);
            }

            employeeQuery("
                UPDATE organization_members
                SET status = ?
                WHERE organization_id = ?
                  AND user_id = ?
            ", [
                $membership,
                $org,
                $id
            ]);

        } else {

            employeeQuery("
                INSERT INTO users (
                    full_name,
                    email,
                    phone,
                    password,
                    status
                )
                VALUES (?, ?, ?, ?, ?)
            ", [
                $name,
                $email,
                $phone ?: null,
                password_hash(
                    $password,
                    PASSWORD_DEFAULT
                ),
                $status
            ]);

            $id = (int)$pdo->lastInsertId();

            employeeQuery("
                INSERT INTO organization_members (
                    organization_id,
                    user_id,
                    status
                )
                VALUES (?, ?, ?)
            ", [
                $org,
                $id,
                $membership
            ]);
        }

        employeeQuery("
            DELETE FROM user_roles
            WHERE organization_id = ?
              AND user_id = ?
        ", [$org, $id]);

        foreach ($roles as $roleId) {

            employeeQuery("
                INSERT INTO user_roles (
                    organization_id,
                    user_id,
                    role_id
                )
                VALUES (?, ?, ?)
            ", [$org, $id, $roleId]);
        }

        employeeQuery("
            DELETE FROM practice_assignments
            WHERE organization_id = ?
              AND user_id = ?
        ", [$org, $id]);

        foreach ($practices as $practiceId) {

            employeeQuery("
                INSERT INTO practice_assignments (
                    organization_id,
                    practice_id,
                    user_id
                )
                VALUES (?, ?, ?)
            ", [$org, $practiceId, $id]);
        }

        employeeAudit(
            $existing ? 'employee_updated' : 'employee_created',
            $id,
            'Employee account, status and access assignments saved.'
        );

        if ($password !== '' && $existing) {

            employeeAudit(
                'password_reset',
                $id,
                'Employee password reset by administrator.'
            );
        }

        $pdo->commit();

        return $id;

    } catch (Throwable $error) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $error;
    }
}