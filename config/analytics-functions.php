<?php

declare(strict_types=1);

require_once __DIR__ . '/payment-functions.php';

requirePermission('reports.view');

function analyticsMoney($value): string
{
    return '$' . number_format((float)$value, 2);
}

function analyticsRate($value, $total): float
{
    return (float)$total > 0
        ? round((float)$value / (float)$total * 100, 2)
        : 0;
}

function analyticsFilters(): array
{
    $today = gmdate('Y-m-d');

    $from = (string)($_GET['from'] ??
        gmdate('Y-m-d', strtotime('-29 days')));

    $to = (string)($_GET['to'] ?? $today);

    $practice = max(0, (int)($_GET['practice'] ?? 0));

    if (
        !validPatientDate($from) ||
        !validPatientDate($to) ||
        $from > $to
    ) {
        $from = gmdate('Y-m-d', strtotime('-29 days'));
        $to = $today;
    }

    if ($practice && !canAccessPractice($practice)) {
        http_response_code(403);
        exit('Practice access denied.');
    }

    return [
        'from' => $from,
        'to' => $to,
        'practice' => $practice
    ];
}

function analyticsScope(
    array $filters,
    string $alias = 'c'
): array
{
    [$scope, $params] = patientScope($alias);

    $scope .= " AND $alias.service_date BETWEEN ? AND ?";

    $params[] = $filters['from'];
    $params[] = $filters['to'];

    if ($filters['practice'] > 0) {

        $scope .= " AND $alias.practice_id = ?";

        $params[] = $filters['practice'];
    }

    return [$scope, $params];
}

function analyticsClaims(array $filters): array
{
    [$scope, $params] = analyticsScope($filters);

    return claimQuery("
        SELECT
            c.*,
            pr.practice_name,
            COALESCE(py.payer_name, 'Unknown Payer')
                AS payer_name,

            EXISTS (
                SELECT 1
                FROM denials d
                WHERE d.organization_id = c.organization_id
                  AND d.claim_id = c.id
            ) AS has_denial,

            (
                SELECT sr.blocking_errors
                FROM claim_scrub_runs sr
                WHERE sr.organization_id = c.organization_id
                  AND sr.claim_id = c.id
                ORDER BY sr.id ASC
                LIMIT 1
            ) AS first_scrub_errors

        FROM claims c

        INNER JOIN practices pr
            ON pr.id = c.practice_id
            AND pr.organization_id = c.organization_id

        LEFT JOIN patient_insurances pi
            ON pi.id = c.insurance_id
            AND pi.organization_id = c.organization_id

        LEFT JOIN payers py
            ON py.id = pi.payer_id
            AND py.organization_id = c.organization_id

        WHERE $scope
          AND c.status <> 'void'

        ORDER BY c.service_date DESC
    ", $params)->fetchAll();
}

function analyticsSummary(array $claims): array
{
    $s = [
        'claims' => count($claims),
        'submitted' => 0,
        'paid_claims' => 0,
        'denied_claims' => 0,
        'scrubbed' => 0,
        'clean' => 0,
        'billed' => 0,
        'paid' => 0,
        'adjustments' => 0,
        'outstanding' => 0,
        'patient_ar' => 0,
        'unsubmitted' => 0
    ];

    foreach ($claims as $c) {

        if ($c['first_scrub_errors'] !== null) {

            $s['scrubbed']++;

            if ((int)$c['first_scrub_errors'] === 0) {
                $s['clean']++;
            }
        }

        if (!$c['submitted_at']) {

            $s['unsubmitted'] += paymentCents(
                $c['total_billed']
            );

            continue;
        }

        $s['submitted']++;

        $s['billed'] += paymentCents($c['total_billed']);

        $s['paid'] += paymentCents($c['total_paid']);

        $s['adjustments'] += paymentCents(
            $c['total_adjustment']
        );

        $s['outstanding'] += paymentCents(
            $c['outstanding_balance']
        );

        $s['patient_ar'] += paymentCents(
            $c['patient_responsibility']
        );

        if ($c['status'] === 'paid') {
            $s['paid_claims']++;
        }

        if ($c['has_denial']) {
            $s['denied_claims']++;
        }
    }

    $s['collection_rate'] = analyticsRate(
        $s['paid'],
        $s['billed']
    );

    $s['denial_rate'] = analyticsRate(
        $s['denied_claims'],
        $s['submitted']
    );

    $s['clean_rate'] = analyticsRate(
        $s['clean'],
        $s['scrubbed']
    );

    $s['insurance_ar'] = max(
        0,
        $s['outstanding'] - $s['patient_ar']
    );

    return $s;
}

function analyticsGroups(
    array $claims,
    string $field
): array
{
    $groups = [];

    foreach ($claims as $c) {

        if (!$c['submitted_at']) {
            continue;
        }

        $name = $c[$field] ?? 'Unknown';

        if (!isset($groups[$name])) {

            $groups[$name] = [
                'name' => $name,
                'claims' => 0,
                'billed' => 0,
                'paid' => 0,
                'adjustments' => 0,
                'outstanding' => 0,
                'denials' => 0
            ];
        }

        $groups[$name]['claims']++;

        $groups[$name]['billed'] +=
            paymentCents($c['total_billed']);

        $groups[$name]['paid'] +=
            paymentCents($c['total_paid']);

        $groups[$name]['adjustments'] +=
            paymentCents($c['total_adjustment']);

        $groups[$name]['outstanding'] +=
            paymentCents($c['outstanding_balance']);

        $groups[$name]['denials'] +=
            (int)$c['has_denial'];
    }

    return array_values($groups);
}

function analyticsDenials(array $filters): array
{
    [$scope, $params] = analyticsScope($filters);

    return claimQuery("
        SELECT
            dc.category_name,
            COUNT(*) AS total_denials,
            SUM(d.denial_amount) AS denied_amount

        FROM denials d

        INNER JOIN claims c
            ON c.id = d.claim_id
            AND c.organization_id = d.organization_id

        INNER JOIN denial_categories dc
            ON dc.id = d.category_id

        WHERE $scope
          AND c.status <> 'void'

        GROUP BY dc.id, dc.category_name

        ORDER BY total_denials DESC
    ", $params)->fetchAll();
}

function analyticsTrends(array $filters): array
{
    [$scope, $params] = patientScope('p');

    $scope .= "
        AND p.payment_date BETWEEN ? AND ?
        AND p.status = 'posted'
    ";

    $params[] = $filters['from'];
    $params[] = $filters['to'];

    if ($filters['practice']) {

        $scope .= ' AND p.practice_id = ?';

        $params[] = $filters['practice'];
    }

    return claimQuery("
        SELECT
            DATE_FORMAT(p.payment_date, '%Y-%m') AS month,
            SUM(p.payment_amount) AS collections,
            SUM(p.adjustment_amount) AS adjustments

        FROM payments p

        WHERE $scope

        GROUP BY DATE_FORMAT(p.payment_date, '%Y-%m')

        ORDER BY month ASC
    ", $params)->fetchAll();
}

function analyticsProductivity(array $filters): array
{
    [$scope, $params] = analyticsScope($filters);

    return claimQuery("
        SELECT
            u.full_name,
            COUNT(*) AS generated_claims,

            SUM(
                CASE
                    WHEN c.submitted_at IS NOT NULL THEN 1
                    ELSE 0
                END
            ) AS submitted_claims,

            SUM(c.total_billed) AS billed_amount

        FROM claims c

        INNER JOIN users u
            ON u.id = c.created_by

        WHERE $scope
          AND c.status <> 'void'

        GROUP BY u.id, u.full_name

        ORDER BY generated_claims DESC
    ", $params)->fetchAll();
}