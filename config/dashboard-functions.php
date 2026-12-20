<?php

declare(strict_types=1);

require_once __DIR__ . '/notification-functions.php';

function dashboardMoney($amount): string
{
    return '$' . number_format((float)$amount, 2);
}

function dashboardScope(string $alias): array
{
    $actor = requireLogin();

    $where = "$alias.organization_id = ?";

    $params = [
        $actor['organization_id']
    ];

    $isAdmin = in_array(
        'admin',
        array_column(getUserRoles(), 'role_slug'),
        true
    );

    if (!$isAdmin) {

        $where .= "
            AND EXISTS (
                SELECT 1
                FROM practice_assignments pa
                WHERE pa.organization_id =
                    $alias.organization_id
                  AND pa.practice_id =
                    $alias.practice_id
                  AND pa.user_id = ?
            )
        ";

        $params[] = $actor['id'];
    }

    $where .= "
        AND EXISTS (
            SELECT 1
            FROM practices pr
            WHERE pr.organization_id =
                $alias.organization_id
              AND pr.id = $alias.practice_id
              AND pr.status = 'active'
        )
    ";

    return [$where, $params];
}

function dashboardFinancialAccess(): bool
{
    return hasPermission('reports.view')
        || hasPermission('payments.manage');
}

function dashboardMetrics(): array
{
    $actor = requireLogin();

    $metrics = [
        'patients' => null,
        'claims' => null,
        'billed' => null,
        'collected' => null,
        'adjustments' => null,
        'outstanding' => null,
        'readiness' => null,
        'denied_amount' => null,
        'denials' => null,
        'review_claims' => null,
        'employees' => null,
        'practices' => 0,
        'financial_alerts' => null,
        'collection_ratio' => null
    ];

    // Active practices.

    $practiceSql = "
        SELECT COUNT(*)
        FROM practices p
        WHERE p.organization_id = ?
          AND p.status = 'active'
    ";

    $practiceParams = [
        $actor['organization_id']
    ];

    $isAdmin = in_array(
        'admin',
        array_column(getUserRoles(), 'role_slug'),
        true
    );

    if (!$isAdmin) {

        $practiceSql .= "
            AND EXISTS (
                SELECT 1
                FROM practice_assignments pa
                WHERE pa.organization_id =
                    p.organization_id
                  AND pa.practice_id = p.id
                  AND pa.user_id = ?
            )
        ";

        $practiceParams[] = $actor['id'];
    }

    $metrics['practices'] = (int)securityQuery(
        $practiceSql,
        $practiceParams
    )->fetchColumn();

    // Patient statistics.

    if (hasPermission('patients.view')) {

        [$where, $params] = dashboardScope('p');

        $metrics['patients'] = (int)securityQuery("
            SELECT COUNT(*)
            FROM patients p
            WHERE $where
              AND p.status = 'active'
        ", $params)->fetchColumn();
    }

    // Claim statistics.

    if (hasPermission('claims.view')) {

        [$where, $params] = dashboardScope('c');

        $claims = securityQuery("
            SELECT
                COUNT(*) AS total_claims,

                COALESCE(SUM(
                    CASE
                        WHEN c.status = 'needs_review'
                        THEN 1 ELSE 0
                    END
                ), 0) AS review_claims,

                AVG(
                    CASE
                        WHEN c.scrubbed_at IS NOT NULL
                        THEN c.readiness_score
                        ELSE NULL
                    END
                ) AS readiness

            FROM claims c
            WHERE $where
              AND c.status <> 'void'
        ", $params)->fetch();

        $metrics['claims'] =
            (int)$claims['total_claims'];

        $metrics['review_claims'] =
            (int)$claims['review_claims'];

        $metrics['readiness'] =
            $claims['readiness'] !== null
            ? round((float)$claims['readiness'], 1)
            : null;
    }

    // Financial statistics.

    if (dashboardFinancialAccess()) {

        [$where, $params] = dashboardScope('c');

        $financial = securityQuery("
            SELECT
                COALESCE(SUM(c.total_billed), 0)
                    AS billed,

                COALESCE(SUM(c.total_paid), 0)
                    AS collected,

                COALESCE(SUM(c.total_adjustment), 0)
                    AS adjustments,

                COALESCE(SUM(c.outstanding_balance), 0)
                    AS outstanding

            FROM claims c

            WHERE $where

              AND c.status IN (
                  'submitted',
                  'accepted',
                  'rejected',
                  'denied',
                  'partially_paid',
                  'paid'
              )
        ", $params)->fetch();

        foreach ([
            'billed',
            'collected',
            'adjustments',
            'outstanding'
        ] as $key) {

            $metrics[$key] =
                (float)$financial[$key];
        }

        if ($metrics['billed'] > 0) {

            $metrics['collection_ratio'] = round(
                (
                    $metrics['collected'] /
                    $metrics['billed']
                ) * 100,
                1
            );
        }
    }

    // Denial statistics.

    if (hasPermission('denials.manage')) {

        [$where, $params] = dashboardScope('d');

        $denials = securityQuery("
            SELECT
                COUNT(*) AS total_denials,

                COALESCE(
                    SUM(d.outstanding_amount),
                    0
                ) AS denied_amount

            FROM denials d

            WHERE $where

              AND d.status NOT IN (
                  'recovered',
                  'written_off',
                  'closed'
              )
        ", $params)->fetch();

        $metrics['denials'] =
            (int)$denials['total_denials'];

        $metrics['denied_amount'] =
            (float)$denials['denied_amount'];
    }

    // Employee statistics.

    if (hasPermission('users.manage')) {

        $metrics['employees'] =
            (int)securityQuery("
                SELECT COUNT(*)

                FROM organization_members om

                JOIN users u
                    ON u.id = om.user_id

                WHERE om.organization_id = ?
                  AND om.status = 'active'
                  AND u.status = 'active'
            ", [
                $actor['organization_id']
            ])->fetchColumn();
    }

    // Financial alerts.

    if (hasPermission('payments.manage')) {

        [$where, $params] = dashboardScope('f');

        $metrics['financial_alerts'] =
            (int)securityQuery("
                SELECT COUNT(*)

                FROM financial_alerts f

                WHERE $where

                  AND f.status IN (
                      'open',
                      'in_review'
                  )
            ", $params)->fetchColumn();
    }

    return $metrics;
}

function dashboardRevenue(): array
{
    if (!dashboardFinancialAccess()) {
        return [];
    }

    [$where, $params] = dashboardScope('c');

    $months = [];

    $start = new DateTimeImmutable(
        'first day of this month',
        new DateTimeZone('UTC')
    );

    for ($i = 5; $i >= 0; $i--) {

        $month = $start->modify("-$i months");

        $months[$month->format('Y-m')] = [
            'label' => $month->format('M Y'),
            'billed' => 0,
            'collected' => 0
        ];
    }

    $firstDate = $start
        ->modify('-5 months')
        ->format('Y-m-d');

    $endDate = $start
        ->modify('+1 month')
        ->format('Y-m-d');

    // Charges grouped by claim service month.

    $billedRows = securityQuery("
        SELECT
            DATE_FORMAT(
                c.service_date,
                '%Y-%m'
            ) AS month_key,

            SUM(c.total_billed) AS amount

        FROM claims c

        WHERE $where

          AND c.service_date >= ?
          AND c.service_date < ?

          AND c.status IN (
              'submitted',
              'accepted',
              'rejected',
              'denied',
              'partially_paid',
              'paid'
          )

        GROUP BY month_key

    ", array_merge(
        $params,
        [$firstDate, $endDate]
    ))->fetchAll();

    foreach ($billedRows as $row) {

        if (isset($months[$row['month_key']])) {

            $months[$row['month_key']]['billed'] =
                (float)$row['amount'];
        }
    }

    // Collections grouped by payment date.

    [$paymentWhere, $paymentParams] =
        dashboardScope('p');

    $paymentRows = securityQuery("
        SELECT
            DATE_FORMAT(
                p.payment_date,
                '%Y-%m'
            ) AS month_key,

            SUM(p.payment_amount) AS amount

        FROM payments p

        WHERE $paymentWhere

          AND p.status = 'posted'
          AND p.payment_date >= ?
          AND p.payment_date < ?

        GROUP BY month_key

    ", array_merge(
        $paymentParams,
        [$firstDate, $endDate]
    ))->fetchAll();

    foreach ($paymentRows as $row) {

        if (isset($months[$row['month_key']])) {

            $months[$row['month_key']]['collected'] =
                (float)$row['amount'];
        }
    }

    return array_values($months);
}

function dashboardClaimDistribution(): array
{
    if (!hasPermission('claims.view')) {
        return [];
    }

    [$where, $params] = dashboardScope('c');

    return securityQuery("
        SELECT
            c.status,
            COUNT(*) AS total

        FROM claims c

        WHERE $where
          AND c.status <> 'void'

        GROUP BY c.status

        ORDER BY total DESC
    ", $params)->fetchAll();
}

function dashboardRecentClaims(): array
{
    if (!hasPermission('claims.view')) {
        return [];
    }

    [$where, $params] = dashboardScope('c');

    return securityQuery("
        SELECT
            c.id,
            c.claim_number,
            c.service_date,
            c.status,
            c.readiness_score,
            c.scrubbed_at,
            c.total_billed,
            c.outstanding_balance,

            CONCAT(
                p.first_name,
                ' ',
                p.last_name
            ) AS patient_name

        FROM claims c

        JOIN patients p
            ON p.organization_id =
                c.organization_id
           AND p.practice_id = c.practice_id
           AND p.id = c.patient_id

        WHERE $where

        ORDER BY c.created_at DESC, c.id DESC

        LIMIT 8

    ", $params)->fetchAll();
}

function dashboardActions(): array
{
    $actions = [

        [
            'patients.manage',
            'Register Patient',
            'Create patient demographics.',
            'user-plus',
            'modules/patients/create.php',
            'blue'
        ],

        [
            'eligibility.manage',
            'Verify Eligibility',
            'Run simulated coverage checks.',
            'badge-check',
            'modules/eligibility/index.php',
            'teal'
        ],

        [
            'coding.manage',
            'Medical Coding',
            'Manage diagnosis and procedure codes.',
            'code',
            'modules/coding/index.php',
            'purple'
        ],

        [
            'charges.manage',
            'Create Charge',
            'Enter professional service charges.',
            'receipt',
            'modules/charges/create.php',
            'blue'
        ],

        [
            'claims.manage',
            'Manage Claims',
            'Generate and scrub claims.',
            'file-check',
            'modules/claims/index.php',
            'teal'
        ],

        [
            'payments.manage',
            'Post Payment',
            'Record payments and adjustments.',
            'credit-card',
            'modules/payments/create.php',
            'green'
        ],

        [
            'denials.manage',
            'Denial Management',
            'Review and resolve denials.',
            'shield-alert',
            'modules/denials/index.php',
            'red'
        ],

        [
            'ar.manage',
            'AR Worklist',
            'Manage outstanding receivables.',
            'list-checks',
            'modules/ar/index.php',
            'amber'
        ],

        [
            'reports.view',
            'Revenue Analytics',
            'Review financial performance.',
            'chart-no-axes-combined',
            'modules/analytics/index.php',
            'purple'
        ],

        [
            'users.manage',
            'Manage Employees',
            'Configure employee access.',
            'users',
            'modules/employees/index.php',
            'blue'
        ],

        [
            'audit.view',
            'Audit Center',
            'Review system activity.',
            'shield-check',
            'modules/audit/index.php',
            'teal'
        ],

        [
            'settings.manage',
            'System Settings',
            'Configure your workspace.',
            'settings',
            'modules/settings/index.php',
            'blue'
        ]
    ];

    return array_values(array_filter(
        $actions,
        function ($action) {

            return hasPermission($action[0])
                && is_file(
                    dirname(__DIR__) . '/' . $action[4]
                );
        }
    ));
}

function dashboardLabel(string $value): string
{
    return ucwords(
        str_replace('_', ' ', $value)
    );
}

function dashboardStatusColor(string $status): string
{
    $colors = [
        'draft' => 'muted',
        'needs_review' => 'amber',
        'ready' => 'teal',
        'submitted' => 'blue',
        'accepted' => 'green',
        'rejected' => 'red',
        'denied' => 'red',
        'partially_paid' => 'amber',
        'paid' => 'green',
        'void' => 'muted'
    ];

    return $colors[$status] ?? 'muted';
}