<?php

declare(strict_types=1);

require_once __DIR__ . '/security-functions.php';

function notificationScope(): array
{
    $actor = requireLogin();

    $org = (int)$actor['organization_id'];
    $uid = (int)$actor['id'];

    $isAdmin = in_array(
        'admin',
        array_column(getUserRoles(), 'role_slug'),
        true
    );

    $where = "
        n.organization_id = ?
        AND n.status = 'active'
        AND (
            n.expires_at IS NULL
            OR n.expires_at > UTC_TIMESTAMP()
        )
        AND (
            n.target_user_id IS NULL
            OR n.target_user_id = ?
        )
        AND (
            n.required_permission IS NULL
            OR EXISTS (
                SELECT 1
                FROM user_roles ur
                JOIN role_permissions rp
                    ON rp.role_id = ur.role_id
                JOIN permissions pm
                    ON pm.id = rp.permission_id
                WHERE ur.organization_id = n.organization_id
                  AND ur.user_id = ?
                  AND pm.permission_slug =
                      n.required_permission
            )
        )
    ";

    $params = [$org, $uid, $uid];

    if (!$isAdmin) {

        $where .= "
            AND (
                n.practice_id IS NULL
                OR EXISTS (
                    SELECT 1
                    FROM practice_assignments pa
                    WHERE pa.organization_id =
                        n.organization_id
                      AND pa.practice_id = n.practice_id
                      AND pa.user_id = ?
                )
            )
        ";

        $params[] = $uid;
    }

    $where .= "
        AND (
            n.practice_id IS NULL
            OR EXISTS (
                SELECT 1
                FROM practices pr
                WHERE pr.organization_id =
                    n.organization_id
                  AND pr.id = n.practice_id
                  AND pr.status = 'active'
            )
        )
    ";

    return [$where, $params];
}

function notificationList(
    int $limit = 100,
    bool $unreadOnly = false
): array {

    $actor = requireLogin();

    $settings = securitySettings();

    if (
        $settings &&
        empty($settings['notification_enabled'])
    ) {
        return [];
    }

    [$where, $params] = notificationScope();

    if ($unreadOnly) {
        $where .= ' AND nr.read_at IS NULL';
    }

    $limit = max(1, min(500, $limit));

    return securityQuery("
        SELECT
            n.*,
            nr.read_at
        FROM system_notifications n
        LEFT JOIN notification_reads nr
            ON nr.organization_id = n.organization_id
           AND nr.notification_id = n.id
           AND nr.user_id = ?
        WHERE $where
        ORDER BY n.created_at DESC, n.id DESC
        LIMIT $limit
    ", array_merge(
        [$actor['id']],
        $params
    ))->fetchAll();
}

function notificationUnreadCount(): int
{
    $actor = requireLogin();

    $settings = securitySettings();

    if (
        $settings &&
        empty($settings['notification_enabled'])
    ) {
        return 0;
    }

    [$where, $params] = notificationScope();

    return (int)securityQuery("
        SELECT COUNT(*)
        FROM system_notifications n
        LEFT JOIN notification_reads nr
            ON nr.organization_id = n.organization_id
           AND nr.notification_id = n.id
           AND nr.user_id = ?
        WHERE $where
          AND nr.read_at IS NULL
    ", array_merge(
        [$actor['id']],
        $params
    ))->fetchColumn();
}

function notificationMarkRead(int $id): void
{
    $actor = requireLogin();

    [$where, $params] = notificationScope();

    securityQuery("
        INSERT IGNORE INTO notification_reads (
            organization_id,
            notification_id,
            user_id
        )
        SELECT
            n.organization_id,
            n.id,
            ?
        FROM system_notifications n
        WHERE $where
          AND n.id = ?
    ", array_merge(
        [$actor['id']],
        $params,
        [$id]
    ));
}

function notificationMarkAllRead(): void
{
    $actor = requireLogin();

    [$where, $params] = notificationScope();

    securityQuery("
        INSERT IGNORE INTO notification_reads (
            organization_id,
            notification_id,
            user_id
        )
        SELECT
            n.organization_id,
            n.id,
            ?
        FROM system_notifications n
        WHERE $where
    ", array_merge(
        [$actor['id']],
        $params
    ));
}

function notificationRefresh(): void
{
    global $pdo;

    requirePermission('settings.manage');

    $actor = requireLogin();

    if (!in_array(
        'admin',
        array_column(getUserRoles(), 'role_slug'),
        true
    )) {
        throw new RuntimeException(
            'Administrator access required.'
        );
    }

    $org = (int)$actor['organization_id'];

    $pdo->beginTransaction();

    try {

        securityQuery("
            SELECT id
            FROM organizations
            WHERE id = ?
            FOR UPDATE
        ", [$org]);

        securityQuery("
            UPDATE system_notifications
            SET status = 'archived'
            WHERE organization_id = ?
              AND deduplication_key LIKE 'AUTO-%'
        ", [$org]);

        // Claim readiness alerts.

        securityQuery("
            INSERT INTO system_notifications (
                organization_id,
                practice_id,
                required_permission,
                notification_type,
                severity,
                title,
                message,
                source_module,
                source_record_id,
                deduplication_key
            )
            SELECT
                organization_id,
                practice_id,
                'claims.manage',
                'claim',
                'warning',
                'Claim Requires Review',
                CONCAT(
                    'Claim ', claim_number,
                    ' contains unresolved readiness issues.'
                ),
                'claims',
                id,
                CONCAT('AUTO-CLAIM-', id)
            FROM claims
            WHERE organization_id = ?
              AND status = 'needs_review'

            ON DUPLICATE KEY UPDATE
                status = 'active',
                message = VALUES(message),
                severity = VALUES(severity)
        ", [$org]);

        // Denial appeal deadline alerts.

        securityQuery("
            INSERT INTO system_notifications (
                organization_id,
                practice_id,
                required_permission,
                notification_type,
                severity,
                title,
                message,
                source_module,
                source_record_id,
                deduplication_key
            )
            SELECT
                organization_id,
                practice_id,
                'denials.manage',
                'denial',
                CASE
                    WHEN appeal_deadline <= UTC_DATE()
                        THEN 'critical'
                    ELSE 'warning'
                END,
                'Denial Appeal Deadline',
                CONCAT(
                    'Denial ', denial_number,
                    ' has an appeal deadline of ',
                    DATE_FORMAT(appeal_deadline, '%m/%d/%Y'),
                    '. Review payer requirements.'
                ),
                'denials',
                id,
                CONCAT(
                    'AUTO-DENIAL-', id, '-',
                    appeal_deadline
                )
            FROM denials
            WHERE organization_id = ?
              AND appeal_deadline IS NOT NULL
              AND appeal_deadline <=
                  UTC_DATE() + INTERVAL 7 DAY
              AND status NOT IN (
                  'recovered',
                  'written_off',
                  'closed'
              )

            ON DUPLICATE KEY UPDATE
                status = 'active',
                message = VALUES(message),
                severity = VALUES(severity)
        ", [$org]);

        // AR aging alerts.

        securityQuery("
            INSERT INTO system_notifications (
                organization_id,
                practice_id,
                required_permission,
                notification_type,
                severity,
                title,
                message,
                source_module,
                source_record_id,
                deduplication_key
            )
            SELECT
                organization_id,
                practice_id,
                'ar.manage',
                'ar',
                'warning',
                'Aged Accounts Receivable',
                CONCAT(
                    'Claim ', claim_number,
                    ' has an outstanding balance of $',
                    FORMAT(outstanding_balance, 2),
                    ' and was submitted over 90 days ago.'
                ),
                'claims',
                id,
                CONCAT('AUTO-AR-', id)
            FROM claims
            WHERE organization_id = ?
              AND outstanding_balance > 0
              AND submitted_at <
                  UTC_TIMESTAMP() - INTERVAL 90 DAY
              AND status IN (
                  'submitted',
                  'accepted',
                  'denied',
                  'partially_paid'
              )

            ON DUPLICATE KEY UPDATE
                status = 'active',
                message = VALUES(message)
        ", [$org]);

        // Financial alerts.

        securityQuery("
            INSERT INTO system_notifications (
                organization_id,
                practice_id,
                required_permission,
                notification_type,
                severity,
                title,
                message,
                source_module,
                source_record_id,
                deduplication_key
            )
            SELECT
                organization_id,
                practice_id,
                'payments.manage',
                'financial',
                CASE
                    WHEN severity = 'critical'
                        THEN 'critical'
                    ELSE 'warning'
                END,
                'Financial Review Required',
                CONCAT(
                    'An unresolved financial alert requires review. ',
                    title
                ),
                'payments',
                payment_id,
                CONCAT('AUTO-FINANCIAL-', id)
            FROM financial_alerts
            WHERE organization_id = ?
              AND status IN ('open', 'in_review')

            ON DUPLICATE KEY UPDATE
                status = 'active',
                message = VALUES(message),
                severity = VALUES(severity)
        ", [$org]);

        // Pending employee verification.

        securityQuery("
            INSERT INTO system_notifications (
                organization_id,
                required_permission,
                notification_type,
                severity,
                title,
                message,
                source_module,
                source_record_id,
                deduplication_key
            )
            SELECT
                om.organization_id,
                'users.manage',
                'employee',
                'info',
                'Employee Verification Required',
                CONCAT(
                    u.full_name,
                    ' is awaiting account approval.'
                ),
                'employees',
                u.id,
                CONCAT('AUTO-EMPLOYEE-', u.id)
            FROM organization_members om
            JOIN users u ON u.id = om.user_id
            WHERE om.organization_id = ?
              AND om.status = 'active'
              AND u.status = 'pending'

            ON DUPLICATE KEY UPDATE
                status = 'active',
                message = VALUES(message)
        ", [$org]);

        securityAudit(
            'notifications_refreshed',
            'Administrator refreshed operational notifications.'
        );

        $pdo->commit();

    } catch (Throwable $error) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $error;
    }
}

function notificationLink(array $item): string
{
    $id = (int)($item['source_record_id'] ?? 0);

    switch ($item['source_module']) {

        case 'claims':
            return BASE_URL . 'modules/claims/view.php?id=' . $id;

        case 'denials':
            return BASE_URL . 'modules/denials/view.php?id=' . $id;

        case 'payments':
            return $id > 0
                ? BASE_URL . 'modules/payments/view.php?id=' . $id
                : BASE_URL . 'modules/payments/';

        case 'employees':
            return BASE_URL . 'modules/employees/edit.php?id=' . $id;

        default:
            return '';
    }
}