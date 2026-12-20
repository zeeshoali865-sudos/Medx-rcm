<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

function securityQuery(
    string $sql,
    array $params = []
): PDOStatement {
    global $pdo;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt;
}

function securityAudit(
    string $action,
    string $description,
    ?int $recordId = null
): void {
    $actor = requireLogin();

    securityQuery("
        INSERT INTO activity_logs (
            organization_id,
            user_id,
            action,
            module,
            record_id,
            description,
            ip_address
        )
        VALUES (?, ?, ?, 'settings', ?, ?, ?)
    ", [
        $actor['organization_id'],
        $actor['id'],
        $action,
        $recordId,
        $description,
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}

function securitySettings(): array
{
    $actor = requireLogin();

    $settings = securityQuery("
        SELECT *
        FROM organization_settings
        WHERE organization_id = ?
    ", [
        $actor['organization_id']
    ])->fetch();

    return $settings ?: [];
}

function securityProfile(): array
{
    $actor = requireLogin();

    return securityQuery("
        SELECT
            id,
            full_name,
            email,
            phone,
            status,
            last_login,
            created_at
        FROM users
        WHERE id = ?
    ", [
        $actor['id']
    ])->fetch() ?: [];
}

function securityStats(): array
{
    $actor = requireLogin();

    requirePermission('audit.view');

    $org = (int)$actor['organization_id'];

    $employees = securityQuery("
        SELECT COUNT(*)
        FROM organization_members om
        JOIN users u ON u.id = om.user_id
        WHERE om.organization_id = ?
          AND om.status = 'active'
          AND u.status = 'active'
    ", [$org])->fetchColumn();

    $events = securityQuery("
        SELECT COUNT(*)
        FROM activity_logs
        WHERE organization_id = ?
    ", [$org])->fetchColumn();

    $attempts = securityQuery("
        SELECT COUNT(*)
        FROM login_attempts la
        JOIN users u ON u.email = la.email
        JOIN organization_members om
            ON om.user_id = u.id
        WHERE om.organization_id = ?
          AND la.attempted_at >=
              UTC_TIMESTAMP() - INTERVAL 24 HOUR
    ", [$org])->fetchColumn();

    return [
        'employees' => (int)$employees,
        'events' => (int)$events,
        'attempts' => (int)$attempts
    ];
}

function securityLogs(
    array $filters = [],
    int $limit = 200
): array {
    requirePermission('audit.view');

    $actor = requireLogin();

    $where = [
        'a.organization_id = ?'
    ];

    $params = [
        $actor['organization_id']
    ];

    $module = trim(
        (string)($filters['module'] ?? '')
    );

    $search = trim(
        (string)($filters['search'] ?? '')
    );

    if ($module !== '') {
        $where[] = 'a.module = ?';
        $params[] = $module;
    }

    if ($search !== '') {
        $where[] = "(
            a.action LIKE ?
            OR a.description LIKE ?
            OR u.full_name LIKE ?
        )";

        $term = '%' . $search . '%';

        array_push(
            $params,
            $term,
            $term,
            $term
        );
    }

    $limit = max(1, min(5000, $limit));

    $condition = implode(' AND ', $where);

    return securityQuery("
        SELECT
            a.id,
            a.action,
            a.module,
            a.record_id,
            a.description,
            a.ip_address,
            a.created_at,
            u.full_name
        FROM activity_logs a
        LEFT JOIN users u
            ON u.id = a.user_id
        WHERE $condition
        ORDER BY a.created_at DESC, a.id DESC
        LIMIT $limit
    ", $params)->fetchAll();
}

function securityUpdateProfile(array $input): void
{
    global $pdo;

    $actor = requireLogin();
    if(isset($actor['provider_account']))throw new RuntimeException('Provider identity is managed in the Provider Directory. Ask your administrator to update your details.');

    $name = trim(
        (string)($input['full_name'] ?? '')
    );

    $phone = trim(
        (string)($input['phone'] ?? '')
    );

    if ($name === '' || mb_strlen($name) > 150) {
        throw new RuntimeException(
            'Enter a valid full name.'
        );
    }

    if (mb_strlen($phone) > 30) {
        throw new RuntimeException(
            'Phone number is too long.'
        );
    }

    $pdo->beginTransaction();

    try {
        securityQuery("
            UPDATE users
            SET full_name = ?, phone = ?
            WHERE id = ?
        ", [
            $name,
            $phone ?: null,
            $actor['id']
        ]);

        securityAudit(
            'profile_updated',
            'Employee updated personal profile.',
            (int)$actor['id']
        );

        $pdo->commit();

    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $error;
    }
}

function securityChangePassword(array $input): void
{
    global $pdo;

    $actor = requireLogin();

    $current = (string)(
        $input['current_password'] ?? ''
    );

    $new = (string)(
        $input['new_password'] ?? ''
    );

    $confirm = (string)(
        $input['confirm_password'] ?? ''
    );

    if (
        strlen($new) < 12 ||
        strlen($new) > 72 ||
        strpos($new, "\0") !== false
    ) {
        throw new RuntimeException(
            'Password must contain 12 to 72 bytes.'
        );
    }

    if ($new !== $confirm) {
        throw new RuntimeException(
            'New passwords do not match.'
        );
    }

    $pdo->beginTransaction();

    try {
        $account = securityQuery("
            SELECT password
            FROM users
            WHERE id = ?
              AND status = 'active'
            FOR UPDATE
        ", [
            $actor['id']
        ])->fetch();

        if (
            !$account ||
            !password_verify(
                $current,
                $account['password']
            )
        ) {
            throw new RuntimeException(
                'Current password is incorrect.'
            );
        }

        if (
            password_verify(
                $new,
                $account['password']
            )
        ) {
            throw new RuntimeException(
                'Choose a different password.'
            );
        }

        securityQuery("
            UPDATE users
            SET password = ?
            WHERE id = ?
        ", [
            password_hash(
                $new,
                PASSWORD_DEFAULT
            ),
            $actor['id']
        ]);

        securityQuery("
            INSERT INTO password_change_logs (
                organization_id,
                user_id,
                changed_by,
                change_type,
                ip_address
            )
            VALUES (?, ?, ?, 'self_service', ?)
        ", [
            $actor['organization_id'],
            $actor['id'],
            $actor['id'],
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);

        securityAudit(
            'password_changed',
            'Employee changed account password.',
            (int)$actor['id']
        );

        $providerVersion=null;
        if(isset($actor['provider_account'])){
            $providerVersion=(int)$actor['provider_account']['auth_version']+1;
            $changed=securityQuery("UPDATE medx_provider_accounts SET must_change=0,auth_version=auth_version+1 WHERE user_id=? AND organization_id=? AND auth_version=?",[$actor['id'],$actor['organization_id'],$actor['provider_account']['auth_version']]);
            if($changed->rowCount()!==1)throw new RuntimeException('Account changed. Sign in again.');
        }
        $pdo->commit();
        if($providerVersion!==null)$_SESSION['provider_auth_version']=$providerVersion;

        session_regenerate_id(true);

    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $error;
    }
}

function securitySaveSettings(array $input): void
{
    global $pdo;

    requirePermission('settings.manage');

    $actor = requireLogin();

    $name = trim(
        (string)($input['display_name'] ?? '')
    );

    $email = trim(
        (string)($input['support_email'] ?? '')
    );

    $phone = trim(
        (string)($input['support_phone'] ?? '')
    );

    $timezone = (string)(
        $input['timezone'] ?? ''
    );

    $zones = [
        'America/New_York',
        'America/Chicago',
        'America/Denver',
        'America/Phoenix',
        'America/Los_Angeles',
        'America/Anchorage',
        'Pacific/Honolulu'
    ];

    if ($name === '' || mb_strlen($name) > 150) {
        throw new RuntimeException(
            'Enter a valid organization display name.'
        );
    }

    if (
        $email !== '' &&
        (
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($email) > 191
        )
    ) {
        throw new RuntimeException(
            'Enter a valid support email.'
        );
    }

    if (mb_strlen($phone) > 30) {
        throw new RuntimeException(
            'Support phone is too long.'
        );
    }

    if (!in_array($timezone, $zones, true)) {
        throw new RuntimeException(
            'Select a supported US timezone.'
        );
    }

    $enabled = isset(
        $input['notification_enabled']
    ) ? 1 : 0;

    $pdo->beginTransaction();

    try {
        securityQuery("
            INSERT INTO organization_settings (
                organization_id,
                display_name,
                support_email,
                support_phone,
                timezone,
                notification_enabled,
                updated_by
            )
            VALUES (?, ?, ?, ?, ?, ?, ?)

            ON DUPLICATE KEY UPDATE

                display_name = VALUES(display_name),
                support_email = VALUES(support_email),
                support_phone = VALUES(support_phone),
                timezone = VALUES(timezone),
                notification_enabled =
                    VALUES(notification_enabled),
                updated_by = VALUES(updated_by)
        ", [
            $actor['organization_id'],
            $name,
            $email ?: null,
            $phone ?: null,
            $timezone,
            $enabled,
            $actor['id']
        ]);

        securityAudit(
            'organization_settings_updated',
            'Organization configuration updated.'
        );

        $pdo->commit();

    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $error;
    }
}

function securityVerifyPost(): void
{
    if (
        $_SERVER['REQUEST_METHOD'] !== 'POST' ||
        !verifyCsrf($_POST['csrf_token'] ?? null)
    ) {
        http_response_code(403);
        exit('Invalid security request.');
    }
}

function securityError(Throwable $error): string
{
    if ($error instanceof PDOException) {
        error_log($error->getMessage());

        return 'Database operation could not be completed.';
    }

    if ($error instanceof RuntimeException) {
        return $error->getMessage();
    }

    error_log($error->getMessage());

    return 'Unable to complete the request.';
}