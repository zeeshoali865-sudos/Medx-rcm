<?php

declare(strict_types=1);

require_once __DIR__ . '/payment-functions.php';

requirePermission('ar.manage');

function arNumber(string $prefix = 'AR'): string
{
    return $prefix . '-' .
        strtoupper(bin2hex(random_bytes(8)));
}

function arLabel(string $value): string
{
    return ucwords(str_replace('_', ' ', $value));
}

function arToday(string $timezone = 'America/New_York'): string
{
    return (new DateTimeImmutable(
        'now',
        new DateTimeZone($timezone)
    ))->format('Y-m-d');
}

function arAge(string $date, string $timezone): int
{
    $start = new DateTimeImmutable($date);

    $today = new DateTimeImmutable(
        arToday($timezone)
    );

    return max(
        0,
        (int)$start->diff($today)->format('%r%a')
    );
}

function arBucket(int $days): string
{
    return match (true) {
        $days <= 30 => '0-30',
        $days <= 60 => '31-60',
        $days <= 90 => '61-90',
        $days <= 120 => '91-120',
        default => '121+'
    };
}

function arPriority(
    int $days,
    int $amount,
    bool $denied,
    bool $overdue
): array
{
    $aging = match (true) {
        $days > 120 => 35,
        $days > 90 => 30,
        $days > 60 => 22,
        $days > 30 => 12,
        default => 5
    };

    $financial = match (true) {
        $amount >= 200000 => 30,
        $amount >= 100000 => 25,
        $amount >= 50000 => 20,
        $amount >= 25000 => 12,
        default => 5
    };

    $denial = $denied ? 20 : 0;
    $followup = $overdue ? 15 : 0;

    if ($amount <= 0) {
        $aging = $financial = $denial = $followup = 0;
    }

    $score = $aging + $financial + $denial + $followup;

    $priority = match (true) {
        $score >= 80 => 'critical',
        $score >= 60 => 'high',
        $score >= 35 => 'medium',
        default => 'low'
    };

    $recommendation = match (true) {
        $amount <= 0 =>
            'No outstanding financial balance.',

        $denied =>
            'Review unresolved denial and payer correction options.',

        $overdue =>
            'Complete overdue collection follow-up.',

        $days > 120 =>
            'Escalate aging account and verify recovery options.',

        $days > 60 =>
            'Review payer claim status and payment history.',

        default =>
            'Continue routine collection monitoring.'
    };

    return [
        'aging' => $aging,
        'financial' => $financial,
        'denial' => $denial,
        'followup' => $followup,
        'score' => $score,
        'priority' => $priority,
        'recommendation' => $recommendation
    ];
}

function arRows(): array
{
    [$scope, $params] = patientScope('v');

    $rows = claimQuery("
        SELECT v.*,

            EXISTS (
                SELECT 1
                FROM denials d
                WHERE d.organization_id = v.organization_id
                  AND d.claim_id = v.claim_id
                  AND d.denial_amount >
                      d.written_off_amount + COALESCE((
                          SELECT SUM(dr.recovered_amount)
                          FROM denial_recoveries dr
                          INNER JOIN payments py
                              ON py.id = dr.payment_id
                              AND py.organization_id = dr.organization_id
                          WHERE dr.organization_id = d.organization_id
                            AND dr.denial_id = d.id
                            AND py.status = 'posted'
                      ), 0)
            ) AS unresolved_denial,

            (
                SELECT MIN(f.due_date)
                FROM ar_followups f
                WHERE f.organization_id = v.organization_id
                  AND f.ar_account_id = v.ar_account_id
                  AND f.status IN ('pending', 'in_progress')
            ) AS task_due

        FROM vw_ar_balances v

        WHERE $scope

        ORDER BY v.service_date ASC
    ", $params)->fetchAll();

    foreach ($rows as &$row) {

        $today = arToday($row['timezone']);

        $days = arAge(
            $row['service_date'],
            $row['timezone']
        );

        $overdue =
            (
                !empty($row['next_followup_date']) &&
                $row['next_followup_date'] < $today
            ) ||
            (
                !empty($row['task_due']) &&
                $row['task_due'] < $today
            );

        $priority = arPriority(
            $days,
            paymentCents($row['outstanding_balance']),
            (bool)$row['unresolved_denial'] ||
                $row['claim_status'] === 'denied',
            $overdue
        );

        $row['aging_days'] = $days;
        $row['aging_bucket'] = arBucket($days);
        $row['live_score'] = $priority['score'];
        $row['live_priority'] = $priority['priority'];
        $row['recommendation'] = $priority['recommendation'];
        $row['overdue'] = $overdue;
        $row['priority_details'] = $priority;
    }

    unset($row);

    usort($rows, function ($a, $b) {

        return
            ($b['live_score'] <=> $a['live_score']) ?:
            ($b['aging_days'] <=> $a['aging_days']);
    });

    return $rows;
}

function arSummary(array $rows): array
{
    $summary = [
        'total' => 0,
        'insurance' => 0,
        'patient' => 0,
        'over90' => 0,
        'critical' => 0,
        'overdue' => 0,
        'count' => count($rows),

        'buckets' => [
            '0-30' => 0,
            '31-60' => 0,
            '61-90' => 0,
            '91-120' => 0,
            '121+' => 0
        ]
    ];

    foreach ($rows as $row) {

        $amount = paymentCents(
            $row['outstanding_balance']
        );

        $summary['total'] += $amount;

        $summary['insurance'] += paymentCents(
            $row['insurance_balance']
        );

        $summary['patient'] += paymentCents(
            $row['patient_balance']
        );

        $summary['buckets'][$row['aging_bucket']] += $amount;

        if ($row['aging_days'] > 90) {
            $summary['over90'] += $amount;
        }

        if ($row['live_priority'] === 'critical') {
            $summary['critical']++;
        }

        if ($row['overdue']) {
            $summary['overdue']++;
        }
    }

    return $summary;
}

function arMoney(int $cents): string
{
    return '$' . number_format($cents / 100, 2);
}

function arTransaction(callable $callback)
{
    global $pdo;

    $user = requireLogin();

    $pdo->beginTransaction();

    try {

        claimQuery("
            SELECT id
            FROM organizations
            WHERE id = ?
            FOR UPDATE
        ", [$user['organization_id']])->fetch();

        $result = $callback();

        $pdo->commit();

        return $result;

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }
}

function arText(
    $value,
    int $max,
    bool $required = false
): string
{
    $value = trim((string)$value);

    if (
        ($required && $value === '') ||
        mb_strlen($value) > $max
    ) {
        throw new RuntimeException(
            'Required information is missing or too long.'
        );
    }

    return $value;
}

function arDate(string $value): ?string
{
    if ($value === '') {
        return null;
    }

    if (!validPatientDate($value)) {
        throw new RuntimeException('Invalid date.');
    }

    return $value;
}

function arHistory(
    int $id,
    ?string $previous,
    string $status,
    string $action,
    string $remarks
): void
{
    $user = requireLogin();

    claimQuery("
        INSERT INTO ar_history (
            organization_id,
            ar_account_id,
            previous_status,
            new_status,
            action,
            remarks,
            changed_by
        )
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ", [
        $user['organization_id'],
        $id,
        $previous,
        $status,
        $action,
        $remarks,
        $user['id']
    ]);

    claimQuery("
        INSERT INTO activity_logs (
            organization_id,
            user_id,
            action,
            module,
            record_id,
            description,
            ip_address
        )
        VALUES (?, ?, ?, 'ar', ?, ?, ?)
    ", [
        $user['organization_id'],
        $user['id'],
        $action,
        $id,
        'AR collection workflow updated.',
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}

function getARAccount(int $id): ?array
{
    [$scope, $params] = patientScope('a');

    $params[] = $id;

    return claimQuery("
        SELECT a.*,
               c.claim_number,
               c.service_date,
               c.status AS claim_status,
               c.total_billed,
               c.total_paid,
               c.total_adjustment,
               c.outstanding_balance,
               c.patient_responsibility,
               pr.practice_name,
               pr.timezone,
               CONCAT(p.first_name, ' ', p.last_name)
                   AS patient_name,
               u.full_name AS assigned_name

        FROM ar_accounts a

        INNER JOIN claims c
            ON c.id = a.claim_id
            AND c.organization_id = a.organization_id

        INNER JOIN patients p
            ON p.id = c.patient_id
            AND p.organization_id = a.organization_id

        INNER JOIN practices pr
            ON pr.id = a.practice_id
            AND pr.organization_id = a.organization_id

        LEFT JOIN users u
            ON u.id = a.assigned_to

        WHERE $scope
          AND a.id = ?
    ", $params)->fetch() ?: null;
}

function arEmployees(int $practiceId): array
{
    $user = requireLogin();

    if (!canAccessPractice($practiceId)) {
        return [];
    }

    return claimQuery("
        SELECT DISTINCT u.id, u.full_name

        FROM users u

        INNER JOIN organization_members om
            ON om.user_id = u.id

        INNER JOIN user_roles ur
            ON ur.user_id = u.id
            AND ur.organization_id = om.organization_id

        INNER JOIN role_permissions rp
            ON rp.role_id = ur.role_id

        INNER JOIN permissions pe
            ON pe.id = rp.permission_id

        WHERE om.organization_id = ?
          AND om.status = 'active'
          AND u.status = 'active'
          AND pe.permission_slug = 'ar.manage'

          AND (
              EXISTS (
                  SELECT 1
                  FROM practice_assignments pa
                  WHERE pa.organization_id = om.organization_id
                    AND pa.user_id = u.id
                    AND pa.practice_id = ?
              )

              OR EXISTS (
                  SELECT 1
                  FROM user_roles ur2
                  INNER JOIN roles r
                      ON r.id = ur2.role_id
                  WHERE ur2.organization_id = om.organization_id
                    AND ur2.user_id = u.id
                    AND r.role_slug = 'admin'
              )
          )

        ORDER BY u.full_name
    ", [
        $user['organization_id'],
        $practiceId
    ])->fetchAll();
}

function openARAccount(int $claimId): int
{
    global $pdo;

    return arTransaction(function () use ($claimId, $pdo) {

        $user = requireLogin();

        $claim = getClaim($claimId, true);

        if (
            !$claim ||
            !canAccessPractice((int)$claim['practice_id'])
        ) {
            throw new RuntimeException('Claim unavailable.');
        }

        $existing = claimQuery("
            SELECT id
            FROM ar_accounts
            WHERE organization_id = ?
              AND claim_id = ?
        ", [
            $user['organization_id'],
            $claimId
        ])->fetchColumn();

        if ($existing) {
            return (int)$existing;
        }

        if (
            paymentCents($claim['outstanding_balance']) <= 0 ||
            !in_array($claim['status'], [
                'submitted',
                'accepted',
                'rejected',
                'denied',
                'partially_paid'
            ], true)
        ) {
            throw new RuntimeException(
                'Claim is not eligible for AR collection.'
            );
        }

        claimQuery("
            INSERT INTO ar_accounts (
                organization_id,
                practice_id,
                claim_id,
                ar_number,
                created_by
            )
            VALUES (?, ?, ?, ?, ?)
        ", [
            $user['organization_id'],
            $claim['practice_id'],
            $claimId,
            arNumber(),
            $user['id']
        ]);

        $id = (int)$pdo->lastInsertId();

        arHistory(
            $id,
            null,
            'open',
            'account_created',
            'Claim added to AR collection workflow.'
        );

        return $id;
    });
}

function updateARAccount(int $id, array $input): void
{
    arTransaction(function () use ($id, $input) {

        $a = getARAccount($id);

        if (
            !$a ||
            !canAccessPractice((int)$a['practice_id'])
        ) {
            throw new RuntimeException('Account unavailable.');
        }

        $status = (string)($input['status'] ?? '');

        if (!in_array($status, [
            'open',
            'in_progress',
            'payer_review',
            'patient_followup',
            'escalated',
            'resolved'
        ], true)) {
            throw new RuntimeException('Invalid AR status.');
        }

        $balance = paymentCents(
            $a['outstanding_balance']
        );

        if ($status === 'resolved' && $balance > 0) {
            throw new RuntimeException(
                'Outstanding balance must be resolved through payment posting.'
            );
        }

        $assigned = (int)($input['assigned_to'] ?? 0);

        if ($assigned > 0) {

            $allowed = array_map(
                'intval',
                array_column(
                    arEmployees((int)$a['practice_id']),
                    'id'
                )
            );

            if (!in_array($assigned, $allowed, true)) {
                throw new RuntimeException(
                    'Employee is not authorized for this practice.'
                );
            }
        }

        $date = arDate(
            (string)($input['next_followup_date'] ?? '')
        );

        $notes = arText(
            $input['resolution_notes'] ?? '',
            4000
        );

        claimQuery("
            UPDATE ar_accounts
            SET status = ?,
                assigned_to = ?,
                next_followup_date = ?,
                resolution_notes = ?,
                resolved_at = ?
            WHERE organization_id = ?
              AND id = ?
        ", [
            $status,
            $assigned ?: null,
            $status === 'resolved' ? null : $date,
            $notes,
            $status === 'resolved'
                ? gmdate('Y-m-d H:i:s')
                : null,
            $a['organization_id'],
            $id
        ]);

        arHistory(
            $id,
            $a['status'],
            $status,
            'account_updated',
            'AR workflow information updated.'
        );
    });
}

function addARNote(int $id, array $input): void
{
    arTransaction(function () use ($id, $input) {

        $user = requireLogin();

        $a = getARAccount($id);

        if (
            !$a ||
            !canAccessPractice((int)$a['practice_id'])
        ) {
            throw new RuntimeException('Account unavailable.');
        }

        $type = (string)($input['note_type'] ?? 'general');

        if (!in_array($type, [
            'general',
            'payer_communication',
            'patient_communication',
            'payment_review',
            'denial_review',
            'escalation',
            'resolution'
        ], true)) {
            throw new RuntimeException('Invalid note type.');
        }

        claimQuery("
            INSERT INTO ar_notes (
                organization_id,
                ar_account_id,
                note_type,
                note_title,
                note_content,
                contact_reference,
                created_by
            )
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ", [
            $a['organization_id'],
            $id,
            $type,
            arText($input['note_title'] ?? '', 200, true),
            arText($input['note_content'] ?? '', 5000, true),
            arText($input['contact_reference'] ?? '', 100),
            $user['id']
        ]);

        claimQuery("
            UPDATE ar_accounts
            SET last_followup_at = UTC_TIMESTAMP()
            WHERE organization_id = ?
              AND id = ?
        ", [$a['organization_id'], $id]);

        arHistory(
            $id,
            $a['status'],
            $a['status'],
            'note_added',
            'Collection note recorded.'
        );
    });
}

function arTaskTypes(): array
{
    return [
        'payer_call',
        'payer_portal',
        'patient_call',
        'patient_statement',
        'claim_status',
        'denial_review',
        'payment_review',
        'documentation',
        'other'
    ];
}

function createARTask(int $id, array $input): void
{
    arTransaction(function () use ($id, $input) {

        $user = requireLogin();

        $a = getARAccount($id);

        if (
            !$a ||
            !canAccessPractice((int)$a['practice_id']) ||
            paymentCents($a['outstanding_balance']) <= 0
        ) {
            throw new RuntimeException('Account unavailable.');
        }

        $type = (string)($input['followup_type'] ?? '');

        if (!in_array($type, arTaskTypes(), true)) {
            throw new RuntimeException('Invalid task type.');
        }

        $date = arDate(
            (string)($input['due_date'] ?? '')
        );

        if (!$date || $date < arToday($a['timezone'])) {
            throw new RuntimeException('Invalid due date.');
        }

        $priority = (string)($input['priority'] ?? 'medium');

        if (!in_array($priority, [
            'low', 'medium', 'high', 'critical'
        ], true)) {
            throw new RuntimeException('Invalid priority.');
        }

        $assigned = (int)($input['assigned_to'] ?? 0);

        if ($assigned > 0) {

            $allowed = array_map(
                'intval',
                array_column(
                    arEmployees((int)$a['practice_id']),
                    'id'
                )
            );

            if (!in_array($assigned, $allowed, true)) {
                throw new RuntimeException('Invalid employee.');
            }
        }

        claimQuery("
            INSERT INTO ar_followups (
                organization_id,
                ar_account_id,
                task_number,
                task_title,
                task_description,
                followup_type,
                assigned_to,
                due_date,
                priority,
                created_by
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            $a['organization_id'],
            $id,
            arNumber('TASK'),
            arText($input['task_title'] ?? '', 200, true),
            arText($input['task_description'] ?? '', 4000),
            $type,
            $assigned ?: null,
            $date,
            $priority,
            $user['id']
        ]);

        arHistory(
            $id,
            $a['status'],
            $a['status'],
            'task_created',
            'AR follow-up task scheduled.'
        );
    });
}

function completeARTask(
    int $id,
    int $taskId,
    array $input
): void
{
    arTransaction(function () use ($id, $taskId, $input) {

        $user = requireLogin();

        $a = getARAccount($id);

        if (
            !$a ||
            !canAccessPractice((int)$a['practice_id'])
        ) {
            throw new RuntimeException('Account unavailable.');
        }

        $stmt = claimQuery("
            UPDATE ar_followups
            SET status = 'completed',
                outcome = ?,
                payer_reference = ?,
                completed_by = ?,
                completed_at = UTC_TIMESTAMP()
            WHERE organization_id = ?
              AND ar_account_id = ?
              AND id = ?
              AND status IN ('pending', 'in_progress')
        ", [
            arText($input['outcome'] ?? '', 4000, true),
            arText($input['payer_reference'] ?? '', 100),
            $user['id'],
            $a['organization_id'],
            $id,
            $taskId
        ]);

        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('Task unavailable.');
        }

        claimQuery("
            UPDATE ar_accounts
            SET last_followup_at = UTC_TIMESTAMP()
            WHERE organization_id = ?
              AND id = ?
        ", [$a['organization_id'], $id]);

        arHistory(
            $id,
            $a['status'],
            $a['status'],
            'task_completed',
            'Collection follow-up completed.'
        );
    });
}

function arTasks(int $accountId = 0): array
{
    [$scope, $params] = patientScope('a');

    if ($accountId > 0) {
        $scope .= ' AND a.id = ?';
        $params[] = $accountId;
    }

    return claimQuery("
        SELECT f.*,
               a.ar_number,
               a.claim_id,
               c.claim_number,
               pr.timezone,
               u.full_name AS assigned_name

        FROM ar_followups f

        INNER JOIN ar_accounts a
            ON a.id = f.ar_account_id
            AND a.organization_id = f.organization_id

        INNER JOIN claims c
            ON c.id = a.claim_id
            AND c.organization_id = a.organization_id

        INNER JOIN practices pr
            ON pr.id = a.practice_id
            AND pr.organization_id = a.organization_id

        LEFT JOIN users u
            ON u.id = f.assigned_to

        WHERE $scope

        ORDER BY
            CASE WHEN f.status = 'completed' THEN 1 ELSE 0 END,
            f.due_date ASC

        LIMIT 300
    ", $params)->fetchAll();
}

function arPayerPerformance(): array
{
    [$scope, $params] = patientScope('c');

    return claimQuery("
        SELECT

            COALESCE(py.payer_name, 'Unknown Payer')
                AS payer_name,

            COUNT(*) AS total_claims,

            SUM(c.total_billed) AS billed,

            SUM(c.total_paid) AS paid,

            SUM(c.total_adjustment) AS adjustments,

            SUM(c.outstanding_balance) AS outstanding,

            SUM(c.patient_responsibility) AS patient_balance

        FROM claims c

        LEFT JOIN patient_insurances pi
            ON pi.id = c.insurance_id
            AND pi.organization_id = c.organization_id

        LEFT JOIN payers py
            ON py.id = pi.payer_id
            AND py.organization_id = c.organization_id

        WHERE $scope

          AND c.status IN (
              'submitted',
              'accepted',
              'rejected',
              'denied',
              'partially_paid',
              'paid'
          )

        GROUP BY py.id, py.payer_name

        ORDER BY outstanding DESC
    ", $params)->fetchAll();
}

function arRiskCandidates(): array
{
    $alerts = [];

    foreach (arRows() as $row) {

        $base = [
            'organization_id' => $row['organization_id'],
            'practice_id' => $row['practice_id'],
            'claim_id' => $row['claim_id'],
            'claim_number' => $row['claim_number'],
            'amount' => $row['outstanding_balance']
        ];

        if ($row['aging_days'] > 90) {

            $alerts[] = $base + [
                'code' => 'AR-AGING',
                'type' => 'aging_risk',
                'title' => 'High Aging Receivable',
                'description' =>
                    'Claim has been outstanding for over 90 days.',
                'severity' =>
                    $row['aging_days'] > 120 ? 'critical' : 'high',
                'action' =>
                    'Review payer status and escalate collection activity.'
            ];
        }

        if ($row['unresolved_denial'] ||
            $row['claim_status'] === 'denied') {

            $alerts[] = $base + [
                'code' => 'AR-DENIAL',
                'type' => 'unresolved_denial',
                'title' => 'Unresolved Claim Denial',
                'description' =>
                    'Claim requires denial recovery review.',
                'severity' => 'high',
                'action' =>
                    'Review the Denial Intelligence Center.'
            ];
        }

        if ($row['overdue']) {

            $alerts[] = $base + [
                'code' => 'AR-FOLLOWUP',
                'type' => 'followup_overdue',
                'title' => 'Overdue Collection Follow-up',
                'description' =>
                    'Scheduled follow-up date has passed.',
                'severity' => 'high',
                'action' =>
                    'Complete the overdue collection task.'
            ];
        }

        if ($row['claim_status'] === 'rejected') {

            $alerts[] = $base + [
                'code' => 'AR-REJECTED',
                'type' => 'other',
                'title' => 'Rejected Claim Requires Correction',
                'description' =>
                    'Claim was rejected and remains outstanding.',
                'severity' => 'high',
                'action' =>
                    'Review rejection details before resubmission.'
            ];
        }
    }

    [$scope, $params] = patientScope('c');

    $unsubmitted = claimQuery("
        SELECT c.id,
               c.organization_id,
               c.practice_id,
               c.claim_number,
               c.total_billed,
               c.service_date,
               pr.timezone

        FROM claims c

        INNER JOIN practices pr
            ON pr.id = c.practice_id
            AND pr.organization_id = c.organization_id

        WHERE $scope
          AND c.status IN ('draft', 'needs_review', 'ready')
          AND c.submitted_at IS NULL
    ", $params)->fetchAll();

    foreach ($unsubmitted as $c) {

        if (arAge($c['service_date'], $c['timezone']) < 7) {
            continue;
        }

        $alerts[] = [
            'organization_id' => $c['organization_id'],
            'practice_id' => $c['practice_id'],
            'claim_id' => $c['id'],
            'claim_number' => $c['claim_number'],
            'amount' => $c['total_billed'],
            'code' => 'AR-UNSUBMITTED',
            'type' => 'unsubmitted_claim',
            'title' => 'Delayed Claim Submission',
            'description' =>
                'Claim remains unsubmitted at least seven days after service.',
            'severity' => 'medium',
            'action' =>
                'Review claim readiness and submission requirements.'
        ];
    }

    return $alerts;
}

function runARIntelligence(): int
{
    return arTransaction(function () {

        $user = requireLogin();

        $count = 0;

        foreach (arRiskCandidates() as $alert) {

            if (!canAccessPractice(
                (int)$alert['practice_id']
            )) {
                continue;
            }

            claimQuery("
                INSERT INTO revenue_leakage_alerts (
                    organization_id,
                    practice_id,
                    claim_id,
                    alert_number,
                    rule_code,
                    leakage_type,
                    alert_title,
                    alert_description,
                    potential_loss,
                    severity,
                    recommended_action
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)

                ON DUPLICATE KEY UPDATE

                    alert_description = VALUES(alert_description),

                    potential_loss = VALUES(potential_loss),

                    severity = VALUES(severity),

                    recommended_action = VALUES(recommended_action)

            ", [
                $alert['organization_id'],
                $alert['practice_id'],
                $alert['claim_id'],
                arNumber('RISK'),
                $alert['code'],
                $alert['type'],
                $alert['title'],
                $alert['description'],
                $alert['amount'],
                $alert['severity'],
                $alert['action']
            ]);

            $count++;
        }

        foreach (arRows() as $row) {

            if (
                !$row['ar_account_id'] ||
                !canAccessPractice((int)$row['practice_id'])
            ) {
                continue;
            }

            $p = $row['priority_details'];

            claimQuery("
                UPDATE ar_accounts
                SET priority_score = ?,
                    priority = ?
                WHERE organization_id = ?
                  AND id = ?
            ", [
                $p['score'],
                $p['priority'],
                $row['organization_id'],
                $row['ar_account_id']
            ]);

            claimQuery("
                INSERT INTO ar_priority_analysis (
                    organization_id,
                    ar_account_id,
                    aging_days,
                    outstanding_amount,
                    aging_score,
                    financial_score,
                    denial_score,
                    followup_score,
                    total_score,
                    priority,
                    recommendation,
                    analyzed_by
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ", [
                $row['organization_id'],
                $row['ar_account_id'],
                $row['aging_days'],
                $row['outstanding_balance'],
                $p['aging'],
                $p['financial'],
                $p['denial'],
                $p['followup'],
                $p['score'],
                $p['priority'],
                $p['recommendation'],
                $user['id']
            ]);
        }

        claimQuery("
            INSERT INTO activity_logs (
                organization_id,
                user_id,
                action,
                module,
                description,
                ip_address
            )
            VALUES (?, ?, 'intelligence_scan', 'ar', ?, ?)
        ", [
            $user['organization_id'],
            $user['id'],
            'AR intelligence scan completed.',
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);

        return $count;
    });
}

function arAlerts(): array
{
    [$scope, $params] = patientScope('l');

    return claimQuery("
        SELECT l.*, c.claim_number

        FROM revenue_leakage_alerts l

        INNER JOIN claims c
            ON c.id = l.claim_id
            AND c.organization_id = l.organization_id

        WHERE $scope

        ORDER BY l.detected_at DESC

        LIMIT 300
    ", $params)->fetchAll();
}

function updateARAlert(int $id, array $input): void
{
    arTransaction(function () use ($id, $input) {

        $user = requireLogin();

        [$scope, $params] = patientScope('l');

        $params[] = $id;

        $alert = claimQuery("
            SELECT l.*
            FROM revenue_leakage_alerts l
            WHERE $scope AND l.id = ?
            FOR UPDATE
        ", $params)->fetch();

        if (
            !$alert ||
            !canAccessPractice((int)$alert['practice_id'])
        ) {
            throw new RuntimeException('Alert unavailable.');
        }

        $status = (string)($input['status'] ?? '');

        if (!in_array($status, [
            'open',
            'acknowledged',
            'resolved',
            'dismissed'
        ], true)) {
            throw new RuntimeException('Invalid alert status.');
        }

        $closed = in_array(
            $status,
            ['resolved', 'dismissed'],
            true
        );

        $notes = arText(
            $input['resolution_notes'] ?? '',
            4000,
            $closed
        );

        claimQuery("
            UPDATE revenue_leakage_alerts
            SET status = ?,
                resolution_notes = ?,
                resolved_by = ?,
                resolved_at = ?
            WHERE organization_id = ?
              AND id = ?
        ", [
            $status,
            $notes,
            $closed ? $user['id'] : null,
            $closed ? gmdate('Y-m-d H:i:s') : null,
            $alert['organization_id'],
            $id
        ]);

        claimQuery("
            INSERT INTO activity_logs (
                organization_id,
                user_id,
                action,
                module,
                record_id,
                description,
                ip_address
            )
            VALUES (?, ?, 'alert_updated', 'ar', ?, ?, ?)
        ", [
            $user['organization_id'],
            $user['id'],
            $id,
            'Revenue risk alert reviewed.',
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);
    });
}