<?php

declare(strict_types=1);

require_once __DIR__ . '/payment-functions.php';

requirePermission('denials.manage');

function denialNumber(string $prefix = 'DNL'): string
{
    return $prefix . '-' .
        strtoupper(bin2hex(random_bytes(8)));
}

function denialLabel(string $value): string
{
    return ucwords(str_replace('_', ' ', $value));
}

function denialStatuses(): array
{
    return [
        'new',
        'in_review',
        'correction_required',
        'appeal_pending',
        'appeal_submitted',
        'payer_review',
        'partially_recovered',
        'recovered',
        'written_off',
        'closed'
    ];
}

function denialToday(string $timezone = 'America/New_York'): string
{
    return (new DateTimeImmutable(
        'now',
        new DateTimeZone($timezone)
    ))->format('Y-m-d');
}

function denialRules(): array
{
    return claimQuery("
        SELECT
            r.*,
            a.group_code,
            a.reason_code,
            a.description,
            c.category_name
        FROM denial_rules r
        INNER JOIN adjustment_codes a
            ON a.id = r.adjustment_code_id
        INNER JOIN denial_categories c
            ON c.id = r.category_id
        WHERE r.status = 'active'
          AND a.status = 'active'
          AND c.status = 'active'
        ORDER BY a.group_code, a.reason_code
    ")->fetchAll();
}

function getDenial(int $id, bool $lock = false): ?array
{
    [$scope, $params] = patientScope('d');

    $params[] = $id;

    $sql = "
        SELECT d.*,
               c.claim_number,
               c.total_billed,
               c.outstanding_balance AS claim_balance,
               c.patient_responsibility AS patient_balance,
               c.status AS claim_status,
               a.group_code,
               a.reason_code,
               dc.category_name,
               pr.practice_name,
               pr.timezone,
               CONCAT(p.first_name, ' ', p.last_name)
                   AS patient_name,
               r.default_priority,
               r.prevention_tip,
               r.responsible_team
        FROM denials d

        INNER JOIN claims c
            ON c.id = d.claim_id
            AND c.organization_id = d.organization_id

        INNER JOIN patients p
            ON p.id = c.patient_id
            AND p.organization_id = d.organization_id

        INNER JOIN practices pr
            ON pr.id = d.practice_id
            AND pr.organization_id = d.organization_id

        INNER JOIN adjustment_codes a
            ON a.id = d.adjustment_code_id

        INNER JOIN denial_categories dc
            ON dc.id = d.category_id

        LEFT JOIN denial_rules r
            ON r.adjustment_code_id = d.adjustment_code_id

        WHERE $scope AND d.id = ?
    ";

    if ($lock) {
        $sql .= ' FOR UPDATE';
    }

    return claimQuery($sql, $params)->fetch() ?: null;
}

function denialPriority(
    int $amount,
    string $date,
    ?string $deadline,
    string $severity,
    string $timezone = 'America/New_York'
): array
{
    $today = new DateTimeImmutable(
        denialToday($timezone)
    );

    $denialDate = new DateTimeImmutable($date);

    $age = max(
        0,
        (int)$denialDate->diff($today)->format('%r%a')
    );

    $dollars = $amount / 100;

    $financial = match (true) {
        $dollars >= 1000 => 35,
        $dollars >= 500 => 28,
        $dollars >= 250 => 20,
        $dollars >= 100 => 12,
        $dollars > 0 => 5,
        default => 0
    };

    $urgency = 0;
    $days = null;

    if ($deadline) {

        $days = (int)$today->diff(
            new DateTimeImmutable($deadline)
        )->format('%r%a');

        $urgency = match (true) {
            $days <= 3 => 35,
            $days <= 7 => 30,
            $days <= 15 => 22,
            $days <= 30 => 12,
            default => 5
        };
    }

    $aging = match (true) {
        $age >= 90 => 15,
        $age >= 60 => 12,
        $age >= 30 => 9,
        $age >= 15 => 6,
        default => 3
    };

    $severityPoints = match ($severity) {
        'critical' => 15,
        'high' => 12,
        'medium' => 7,
        default => 3
    };

    $score = $amount > 0
        ? $financial + $urgency + $aging + $severityPoints
        : 0;

    $priority = match (true) {
        $score >= 80 => 'critical',
        $score >= 60 => 'high',
        $score >= 35 => 'medium',
        default => 'low'
    };

    return [
        'score' => $score,
        'priority' => $priority,
        'age' => $age,
        'days' => $days
    ];
}

function denialHistory(
    int $id,
    ?string $previous,
    string $status,
    string $action,
    string $remarks
): void
{
    $user = requireLogin();

    claimQuery("
        INSERT INTO denial_history (
            organization_id,
            denial_id,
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
        VALUES (?, ?, ?, 'denials', ?, ?, ?)
    ", [
        $user['organization_id'],
        $user['id'],
        $action,
        $id,
        'Denial workflow updated.',
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}

function denialTransaction(callable $callback)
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

function denialDateField(
    string $value,
    bool $required = false
): ?string
{
    if ($value === '' && !$required) {
        return null;
    }

    if (!validPatientDate($value)) {
        throw new RuntimeException('Invalid date.');
    }

    return $value;
}

function denialText(
    $value,
    int $maximum,
    bool $required = false
): string
{
    $value = trim((string)$value);

    if (
        ($required && $value === '') ||
        mb_strlen($value) > $maximum
    ) {
        throw new RuntimeException(
            'Required information is missing or too long.'
        );
    }

    return $value;
}

function createDenial(array $input): int
{
    global $pdo;

    return denialTransaction(function () use ($input, $pdo) {

        $user = requireLogin();
        $org = (int)$user['organization_id'];

        $claimId = (int)($input['claim_id'] ?? 0);

        $claim = getClaim($claimId, true);

        if (
            !$claim ||
            !canAccessPractice((int)$claim['practice_id']) ||
            !in_array(
                $claim['status'],
                ['accepted', 'denied', 'partially_paid'],
                true
            )
        ) {
            throw new RuntimeException(
                'Claim is unavailable for denial recording.'
            );
        }

        $rule = claimQuery("
            SELECT r.*
            FROM denial_rules r
            INNER JOIN adjustment_codes a
                ON a.id = r.adjustment_code_id
            INNER JOIN denial_categories c
                ON c.id = r.category_id
            WHERE r.id = ?
              AND r.status = 'active'
              AND a.status = 'active'
              AND c.status = 'active'
        ", [(int)($input['rule_id'] ?? 0)])->fetch();

        if (!$rule) {
            throw new RuntimeException('Invalid denial reason.');
        }

        $amount = paymentCents(
            $input['denial_amount'] ?? ''
        );

        $payerBalance =
            paymentCents($claim['outstanding_balance']) -
            paymentCents($claim['patient_responsibility']);

        $existing = paymentCents(claimQuery("
            SELECT COALESCE(SUM(outstanding_amount), 0)
            FROM denials
            WHERE organization_id = ?
              AND claim_id = ?
        ", [$org, $claimId])->fetchColumn());

        if (
            $amount <= 0 ||
            $amount > $payerBalance - $existing
        ) {
            throw new RuntimeException(
                'Denial amount exceeds unallocated payer balance.'
            );
        }

        $date = denialDateField(
            (string)($input['denial_date'] ?? ''),
            true
        );

        $deadline = denialDateField(
            (string)($input['appeal_deadline'] ?? '')
        );

        $practice = claimQuery("
            SELECT timezone
            FROM practices
            WHERE organization_id = ?
              AND id = ?
        ", [
            $org,
            $claim['practice_id']
        ])->fetch();

        $timezone = $practice['timezone'];

        if (
            $date < $claim['service_date'] ||
            $date > denialToday($timezone) ||
            ($deadline && $deadline < $date)
        ) {
            throw new RuntimeException(
                'Invalid denial or appeal deadline date.'
            );
        }

        $description = denialText(
            $input['denial_description'] ?? '',
            2000,
            true
        );

        $reference = denialText(
            $input['payer_reference'] ?? '',
            100
        );

        if ($reference !== '') {

            $duplicate = claimQuery("
                SELECT id
                FROM denials
                WHERE organization_id = ?
                  AND claim_id = ?
                  AND adjustment_code_id = ?
                  AND payer_reference = ?
                LIMIT 1
            ", [
                $org,
                $claimId,
                $rule['adjustment_code_id'],
                $reference
            ])->fetchColumn();

            if ($duplicate) {
                throw new RuntimeException(
                    'Duplicate denial reference detected.'
                );
            }
        }

        $priority = denialPriority(
            $amount,
            $date,
            $deadline,
            $rule['default_priority'],
            $timezone
        );

        claimQuery("
            INSERT INTO denials (
                organization_id,
                practice_id,
                claim_id,
                adjustment_code_id,
                category_id,
                denial_number,
                payer_reference,
                denial_date,
                denial_amount,
                outstanding_amount,
                denial_description,
                root_cause,
                recommended_action,
                priority_score,
                priority,
                appeal_deadline,
                created_by
            )
            VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?, ?, ?, ?
            )
        ", [
            $org,
            $claim['practice_id'],
            $claimId,
            $rule['adjustment_code_id'],
            $rule['category_id'],
            denialNumber(),
            $reference ?: null,
            $date,
            paymentDecimal($amount),
            paymentDecimal($amount),
            $description,
            $rule['root_cause'],
            $rule['recommended_action'],
            $priority['score'],
            $priority['priority'],
            $deadline,
            $user['id']
        ]);

        $id = (int)$pdo->lastInsertId();

        claimQuery("
            UPDATE claims
            SET status = 'denied'
            WHERE organization_id = ?
              AND id = ?
        ", [$org, $claimId]);

        claimHistory(
            $claimId,
            $claim['status'],
            'denied',
            'denial_recorded',
            'Denial recorded for payer review.'
        );

        denialHistory(
            $id,
            null,
            'new',
            'denial_created',
            'Denial recorded and classified.'
        );

        claimQuery("
            INSERT INTO denial_analysis (
                organization_id,
                denial_id,
                analysis_type,
                analysis_title,
                analysis_result,
                recommendation,
                priority_score,
                severity,
                analyzed_by
            )
            VALUES (
                ?, ?, 'root_cause',
                ?, ?, ?, ?, ?, ?
            )
        ", [
            $org,
            $id,
            $rule['rule_name'],
            $rule['root_cause'],
            $rule['recommended_action'],
            $priority['score'],
            $priority['priority'],
            $user['id']
        ]);

        return $id;
    });
}

function updateDenial(
    int $id,
    array $input
): void
{
    denialTransaction(function () use ($id, $input) {

        $d = getDenial($id, true);

        if (
            !$d ||
            !canAccessPractice((int)$d['practice_id'])
        ) {
            throw new RuntimeException('Denial unavailable.');
        }

        if (in_array(
            $d['status'],
            ['recovered', 'written_off', 'closed'],
            true
        )) {
            throw new RuntimeException('Denial is already resolved.');
        }

        $status = (string)($input['status'] ?? '');

        $allowed = [
            'new',
            'in_review',
            'correction_required',
            'appeal_pending',
            'payer_review'
        ];

        if (!in_array($status, $allowed, true)) {
            throw new RuntimeException('Invalid workflow status.');
        }

        $deadline = denialDateField(
            (string)($input['appeal_deadline'] ?? '')
        );

        $followup = denialDateField(
            (string)($input['next_followup_date'] ?? '')
        );

        if ($deadline && $deadline < $d['denial_date']) {
            throw new RuntimeException('Invalid appeal deadline.');
        }

        $notes = denialText(
            $input['resolution_notes'] ?? '',
            2000
        );

        $priority = denialPriority(
            paymentCents($d['outstanding_amount']),
            $d['denial_date'],
            $deadline,
            $d['default_priority'] ?? 'medium',
            $d['timezone']
        );

        claimQuery("
            UPDATE denials
            SET status = ?,
                appeal_deadline = ?,
                next_followup_date = ?,
                resolution_notes = ?,
                priority_score = ?,
                priority = ?
            WHERE organization_id = ?
              AND id = ?
        ", [
            $status,
            $deadline,
            $followup,
            $notes,
            $priority['score'],
            $priority['priority'],
            $d['organization_id'],
            $id
        ]);

        denialHistory(
            $id,
            $d['status'],
            $status,
            'denial_updated',
            'Denial workflow updated.'
        );
    });
}

function denialRecoveryAmount(int $id): int
{
    $d = getDenial($id);

    if (!$d) {
        throw new RuntimeException('Denial unavailable.');
    }

    return paymentCents(claimQuery("
        SELECT COALESCE(SUM(r.recovered_amount), 0)
        FROM denial_recoveries r
        INNER JOIN payments p
            ON p.id = r.payment_id
            AND p.organization_id = r.organization_id
        WHERE r.organization_id = ?
          AND r.denial_id = ?
          AND p.status = 'posted'
    ", [
        $d['organization_id'],
        $id
    ])->fetchColumn());
}

function recordDenialRecovery(
    int $id,
    array $input
): void
{
    denialTransaction(function () use ($id, $input) {

        $user = requireLogin();

        $d = getDenial($id, true);

        if (
            !$d ||
            !canAccessPractice((int)$d['practice_id']) ||
            in_array(
                $d['status'],
                ['closed', 'written_off'],
                true
            )
        ) {
            throw new RuntimeException('Denial unavailable.');
        }

        $org = (int)$d['organization_id'];

        $paymentId = (int)($input['payment_id'] ?? 0);

        $payment = getPayment($paymentId);

        if (
            !$payment ||
            $payment['status'] !== 'posted' ||
            $payment['payment_source'] !== 'insurance' ||
            (int)$payment['claim_id'] !== (int)$d['claim_id'] ||
            $payment['payment_date'] < $d['denial_date']
        ) {
            throw new RuntimeException(
                'Select a valid insurance recovery payment.'
            );
        }

        $amount = paymentCents($input['amount'] ?? '');

        $allocated = paymentCents(claimQuery("
            SELECT COALESCE(SUM(recovered_amount), 0)
            FROM denial_recoveries
            WHERE organization_id = ?
              AND payment_id = ?
        ", [$org, $paymentId])->fetchColumn());

        $recovered = denialRecoveryAmount($id);

        $remaining =
            paymentCents($d['denial_amount']) -
            $recovered -
            paymentCents($d['written_off_amount']);

        if (
            $amount <= 0 ||
            $amount > $remaining ||
            $amount >
                paymentCents($payment['payment_amount']) -
                $allocated
        ) {
            throw new RuntimeException(
                'Recovery exceeds available payment or denial balance.'
            );
        }

        $method = (string)($input['recovery_method'] ?? '');

        if (!in_array($method, [
            'corrected_claim',
            'appeal',
            'payer_reprocessing',
            'other'
        ], true)) {
            throw new RuntimeException('Invalid recovery method.');
        }

        claimQuery("
            INSERT INTO denial_recoveries (
                organization_id,
                claim_id,
                denial_id,
                payment_id,
                recovery_number,
                recovered_amount,
                recovery_date,
                recovery_method,
                notes,
                recorded_by
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            $org,
            $d['claim_id'],
            $id,
            $paymentId,
            denialNumber('REC'),
            paymentDecimal($amount),
            $payment['payment_date'],
            $method,
            denialText($input['notes'] ?? '', 1000),
            $user['id']
        ]);

        $recovered += $amount;
        $remaining -= $amount;

        $status = $remaining === 0
            ? 'recovered'
            : 'partially_recovered';

        $priority = denialPriority(
            $remaining,
            $d['denial_date'],
            $d['appeal_deadline'],
            $d['default_priority'] ?? 'medium',
            $d['timezone']
        );

        claimQuery("
            UPDATE denials
            SET recovered_amount = ?,
                outstanding_amount = ?,
                status = ?,
                priority_score = ?,
                priority = ?,
                resolved_at = ?
            WHERE organization_id = ?
              AND id = ?
        ", [
            paymentDecimal($recovered),
            paymentDecimal($remaining),
            $status,
            $priority['score'],
            $priority['priority'],
            $remaining === 0
                ? gmdate('Y-m-d H:i:s')
                : null,
            $org,
            $id
        ]);

        denialHistory(
            $id,
            $d['status'],
            $status,
            'recovery_allocated',
            'Existing insurance payment allocated to denial recovery.'
        );
    });
}

function denialList(): array
{
    [$scope, $params] = patientScope('d');

    $rows = claimQuery("
        SELECT d.*,
               c.claim_number,
               a.group_code,
               a.reason_code,
               dc.category_name,
               pr.timezone,
               r.default_priority,
               CONCAT(p.first_name, ' ', p.last_name)
                   AS patient_name,

               COALESCE((
                   SELECT SUM(dr.recovered_amount)
                   FROM denial_recoveries dr
                   INNER JOIN payments py
                       ON py.id = dr.payment_id
                       AND py.organization_id = dr.organization_id
                   WHERE dr.organization_id = d.organization_id
                     AND dr.denial_id = d.id
                     AND py.status = 'posted'
               ), 0) AS actual_recovered

        FROM denials d

        INNER JOIN claims c
            ON c.id = d.claim_id
            AND c.organization_id = d.organization_id

        INNER JOIN patients p
            ON p.id = c.patient_id
            AND p.organization_id = d.organization_id

        INNER JOIN practices pr
            ON pr.id = d.practice_id
            AND pr.organization_id = d.organization_id

        INNER JOIN adjustment_codes a
            ON a.id = d.adjustment_code_id

        INNER JOIN denial_categories dc
            ON dc.id = d.category_id

        LEFT JOIN denial_rules r
            ON r.adjustment_code_id = d.adjustment_code_id

        WHERE $scope

        ORDER BY d.id DESC
    ", $params)->fetchAll();

    foreach ($rows as &$row) {

        $remaining = max(
            0,
            paymentCents($row['denial_amount']) -
            paymentCents($row['actual_recovered']) -
            paymentCents($row['written_off_amount'])
        );

        $priority = denialPriority(
            $remaining,
            $row['denial_date'],
            $row['appeal_deadline'],
            $row['default_priority'] ?? 'medium',
            $row['timezone']
        );

        $row['live_balance'] = paymentDecimal($remaining);
        $row['live_score'] = $priority['score'];
        $row['live_priority'] = $priority['priority'];
        $row['deadline_days'] = $priority['days'];
    }

    unset($row);

    usort($rows, function ($a, $b) {
        return $b['live_score'] <=> $a['live_score'];
    });

    return $rows;
}