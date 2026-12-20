<?php

declare(strict_types=1);

require_once __DIR__ . '/payment-functions.php';

requirePermission('dashboard.view');

function assistantMoney($amount): string
{
    return '$' . number_format((float)$amount, 2);
}

function assistantMetrics(): array
{
    [$scope, $params] = patientScope('c');

    $metrics = claimQuery("
        SELECT
            COUNT(*) AS total_claims,

            COALESCE(SUM(
                CASE WHEN c.submitted_at IS NOT NULL
                THEN 1 ELSE 0 END
            ), 0) AS submitted_claims,

            COALESCE(SUM(
                CASE WHEN c.status = 'paid'
                THEN 1 ELSE 0 END
            ), 0) AS paid_claims,

            COALESCE(SUM(
                CASE WHEN c.status = 'needs_review'
                THEN 1 ELSE 0 END
            ), 0) AS review_claims,

            COALESCE(SUM(
                CASE WHEN c.status = 'ready'
                THEN 1 ELSE 0 END
            ), 0) AS ready_claims,

            COALESCE(SUM(
                CASE WHEN c.status = 'draft'
                THEN 1 ELSE 0 END
            ), 0) AS draft_claims,

            COALESCE(SUM(
                CASE WHEN c.submitted_at IS NOT NULL
                THEN c.total_billed ELSE 0 END
            ), 0) AS total_billed,

            COALESCE(SUM(
                CASE WHEN c.submitted_at IS NOT NULL
                THEN c.total_paid ELSE 0 END
            ), 0) AS total_paid,

            COALESCE(SUM(
                CASE WHEN c.submitted_at IS NOT NULL
                THEN c.total_adjustment ELSE 0 END
            ), 0) AS total_adjustments,

            COALESCE(SUM(
                CASE WHEN c.submitted_at IS NOT NULL
                THEN c.outstanding_balance ELSE 0 END
            ), 0) AS outstanding,

            COALESCE(SUM(
                CASE WHEN c.submitted_at IS NOT NULL
                THEN c.patient_responsibility ELSE 0 END
            ), 0) AS patient_balance,

            COALESCE(SUM(
                CASE
                    WHEN c.submitted_at IS NOT NULL
                    AND c.outstanding_balance > 0
                    AND DATEDIFF(
                        UTC_DATE(),
                        DATE(c.submitted_at)
                    ) >= 90
                    THEN c.outstanding_balance
                    ELSE 0
                END
            ), 0) AS aged_balance

        FROM claims c

        WHERE $scope
          AND c.status <> 'void'

    ", $params)->fetch();

    $denials = claimQuery("
        SELECT
            COUNT(*) AS open_denials,

            COUNT(DISTINCT d.claim_id)
                AS open_denied_claims,

            COALESCE(SUM(d.outstanding_amount), 0)
                AS denial_balance,

            COALESCE(SUM(
                CASE
                    WHEN d.appeal_deadline IS NOT NULL
                    AND d.appeal_deadline <=
                        DATE_ADD(UTC_DATE(), INTERVAL 7 DAY)
                    THEN 1 ELSE 0
                END
            ), 0) AS urgent_appeals

        FROM denials d

        INNER JOIN claims c
            ON c.id = d.claim_id
            AND c.organization_id = d.organization_id
            AND c.practice_id = d.practice_id

        WHERE $scope
          AND c.status <> 'void'
          AND d.status NOT IN (
              'recovered',
              'written_off',
              'closed'
          )

    ", $params)->fetch();

    $followups = claimQuery("
        SELECT COUNT(*) AS due_followups

        FROM denial_followups f

        INNER JOIN denials d
            ON d.id = f.denial_id
            AND d.organization_id = f.organization_id

        INNER JOIN claims c
            ON c.id = d.claim_id
            AND c.organization_id = d.organization_id

        WHERE $scope
          AND c.status <> 'void'
          AND d.status NOT IN (
              'recovered',
              'written_off',
              'closed'
          )
          AND f.status IN ('pending', 'in_progress')
          AND f.due_date <= UTC_DATE()

    ", $params)->fetch();

    $metrics = array_merge(
        $metrics,
        $denials,
        $followups
    );

    $metrics['insurance_balance'] = max(
        0,
        (float)$metrics['outstanding'] -
        (float)$metrics['patient_balance']
    );

    return $metrics;
}

function assistantHealth(array $m): array
{
    $submitted = (int)$m['submitted_claims'];

    $total = (int)$m['total_claims'];

    if ($submitted === 0) {

        return [
            'score' => null,
            'label' => 'Insufficient Data',
            'color' => 'blue',
            'components' => []
        ];
    }

    $collectible = max(
        0,
        (float)$m['total_billed'] -
        (float)$m['total_adjustments']
    );

    $collectionRatio = $collectible > 0
        ? min(1, (float)$m['total_paid'] / $collectible)
        : 0;

    $denialRatio = min(
        1,
        (int)$m['open_denied_claims'] /
        max(1, $submitted)
    );

    $reviewRatio = min(
        1,
        (int)$m['review_claims'] /
        max(1, $total)
    );

    $agingRatio = (float)$m['outstanding'] > 0
        ? min(
            1,
            (float)$m['aged_balance'] /
            (float)$m['outstanding']
        )
        : 0;

    $components = [
        'Collection Performance' =>
            round($collectionRatio * 40, 1),

        'Denial Control' =>
            round((1 - $denialRatio) * 25, 1),

        'Claim Quality' =>
            round((1 - $reviewRatio) * 20, 1),

        'AR Aging Control' =>
            round((1 - $agingRatio) * 15, 1)
    ];

    $score = (int)round(array_sum($components));

    if ($score >= 85) {

        $label = 'Healthy';
        $color = 'teal';

    } elseif ($score >= 65) {

        $label = 'Needs Attention';
        $color = 'amber';

    } elseif ($score >= 40) {

        $label = 'High Risk';
        $color = 'orange';

    } else {

        $label = 'Critical';
        $color = 'red';
    }

    return [
        'score' => $score,
        'label' => $label,
        'color' => $color,
        'components' => $components
    ];
}

function assistantRecommendations(array $m): array
{
    $items = [];

    if (
        (int)$m['urgent_appeals'] > 0 &&
        hasPermission('denials.manage')
    ) {

        $items[] = [
            'code' => 'AI-001',
            'title' => 'Urgent Appeal Review',
            'description' =>
                $m['urgent_appeals'] .
                ' unresolved denial deadlines are overdue
                or due within seven days.',
            'action' =>
                'Review payer-specific appeal deadlines.',
            'priority' => 'critical',
            'icon' => 'calendar-clock',
            'url' => 'modules/denials/'
        ];
    }

    if (
        (int)$m['open_denials'] > 0 &&
        hasPermission('denials.manage')
    ) {

        $items[] = [
            'code' => 'AI-002',
            'title' => 'Unresolved Claim Denials',
            'description' =>
                $m['open_denials'] .
                ' denial records require attention.',
            'action' =>
                'Review denial causes and recovery options.',
            'priority' => 'high',
            'icon' => 'shield-alert',
            'url' => 'modules/denials/'
        ];
    }

    if (
        (int)$m['review_claims'] > 0 &&
        hasPermission('claims.manage')
    ) {

        $items[] = [
            'code' => 'AI-003',
            'title' => 'Claim Validation Required',
            'description' =>
                $m['review_claims'] .
                ' claims require correction or review.',
            'action' =>
                'Open claim scrub reports and resolve errors.',
            'priority' => 'high',
            'icon' => 'scan-search',
            'url' => 'modules/claims/'
        ];
    }

    if (
        (float)$m['aged_balance'] > 0 &&
        hasPermission('ar.manage')
    ) {

        $items[] = [
            'code' => 'AI-004',
            'title' => 'Aged Accounts Receivable',
            'description' =>
                assistantMoney($m['aged_balance']) .
                ' remains outstanding on claims submitted
                at least 90 days ago.',
            'action' =>
                'Prioritize payer follow-up and review balances.',
            'priority' => 'high',
            'icon' => 'clock',
            'url' => 'modules/ar/'
        ];
    }

    if (
        (int)$m['due_followups'] > 0 &&
        hasPermission('denials.manage')
    ) {

        $items[] = [
            'code' => 'AI-005',
            'title' => 'Pending Follow-up Tasks',
            'description' =>
                $m['due_followups'] .
                ' denial follow-ups are due or overdue.',
            'action' =>
                'Review pending follow-ups and record outcomes.',
            'priority' => 'high',
            'icon' => 'list-checks',
            'url' => 'modules/denials/'
        ];
    }

    if (
        (int)$m['ready_claims'] > 0 &&
        hasPermission('claims.submit')
    ) {

        $items[] = [
            'code' => 'AI-006',
            'title' => 'Claims Ready for Submission',
            'description' =>
                $m['ready_claims'] .
                ' claims are awaiting simulated submission.',
            'action' =>
                'Review and submit ready claims.',
            'priority' => 'medium',
            'icon' => 'send',
            'url' => 'modules/claims/'
        ];
    }

    if (
        (float)$m['insurance_balance'] > 0 &&
        hasPermission('ar.manage')
    ) {

        $items[] = [
            'code' => 'AI-007',
            'title' => 'Outstanding Insurance Revenue',
            'description' =>
                assistantMoney($m['insurance_balance']) .
                ' remains in insurance receivables.',
            'action' =>
                'Review claim balances and payer follow-ups.',
            'priority' => 'medium',
            'icon' => 'wallet',
            'url' => 'modules/ar/'
        ];
    }

    if (
        (float)$m['patient_balance'] > 0 &&
        hasPermission('payments.manage')
    ) {

        $items[] = [
            'code' => 'AI-008',
            'title' => 'Patient Balance Review',
            'description' =>
                assistantMoney($m['patient_balance']) .
                ' is recorded as patient responsibility.',
            'action' =>
                'Review patient balances before posting payments.',
            'priority' => 'medium',
            'icon' => 'credit-card',
            'url' => 'modules/payments/'
        ];
    }

    if (
        (int)$m['draft_claims'] > 0 &&
        hasPermission('claims.manage')
    ) {

        $items[] = [
            'code' => 'AI-009',
            'title' => 'Incomplete Draft Claims',
            'description' =>
                $m['draft_claims'] .
                ' draft claims are awaiting review.',
            'action' =>
                'Complete and validate draft claims.',
            'priority' => 'low',
            'icon' => 'file-pen',
            'url' => 'modules/claims/'
        ];
    }

    return $items;
}

function assistantKnowledge(): array
{
    return [
        [
            'title' => 'Medical Billing',
            'icon' => 'receipt',
            'description' =>
                'Medical billing converts documented healthcare
                services into claims for reimbursement.'
        ],
        [
            'title' => 'ICD-10-CM',
            'icon' => 'book-open',
            'description' =>
                'Diagnosis classification used to report
                patient conditions in US healthcare.'
        ],
        [
            'title' => 'CPT and HCPCS',
            'icon' => 'code',
            'description' =>
                'Procedure and service coding systems used
                in professional healthcare billing.'
        ],
        [
            'title' => 'Claim Scrubbing',
            'icon' => 'shield-check',
            'description' =>
                'Validation of claim information before
                submission to identify potential errors.'
        ],
        [
            'title' => 'ERA / 835',
            'icon' => 'file-check',
            'description' =>
                'Electronic Remittance Advice communicates
                payer adjudication and payment information.'
        ],
        [
            'title' => 'Accounts Receivable',
            'icon' => 'wallet',
            'description' =>
                'Outstanding amounts that remain collectible
                from payers or patients.'
        ],
        [
            'title' => 'Denial Management',
            'icon' => 'shield-alert',
            'description' =>
                'Investigation and resolution of claims or
                service lines denied by a payer.'
        ],
        [
            'title' => 'Eligibility Verification',
            'icon' => 'badge-check',
            'description' =>
                'Checking insurance coverage and benefits
                for a specific patient and service date.'
        ]
    ];
}