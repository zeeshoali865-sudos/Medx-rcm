<?php

declare(strict_types=1);

require_once __DIR__ . '/claim-functions.php';

function paymentMoney($amount): string
{
    return '$' . number_format((float)$amount, 2);
}

function paymentNumber(string $prefix = 'PAY'): string
{
    return $prefix . '-' .
        strtoupper(bin2hex(random_bytes(8)));
}

function paymentCents($value): int
{
    $value = trim((string)$value);

    if ($value === '') {
        return 0;
    }

    if (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $value)) {
        throw new RuntimeException('Invalid financial amount.');
    }

    $parts = explode('.', $value);

    return ((int)$parts[0] * 100) +
        (int)str_pad($parts[1] ?? '', 2, '0');
}

function paymentDecimal(int $cents): string
{
    if ($cents < 0 || $cents > 999999999999) {
        throw new RuntimeException('Amount outside allowed range.');
    }

    return intdiv($cents, 100) . '.' .
        str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
}

function paymentClaims(): array
{
    [$scope, $params] = patientScope('c');

    return claimQuery("
        SELECT c.id,
               c.claim_number,
               c.total_billed,
               c.outstanding_balance,
               c.patient_responsibility,
               CONCAT(p.first_name, ' ', p.last_name) AS patient_name
        FROM claims c
        INNER JOIN patients p
            ON p.id = c.patient_id
            AND p.organization_id = c.organization_id
        INNER JOIN practices pr
            ON pr.id = c.practice_id
            AND pr.organization_id = c.organization_id
        WHERE $scope
          AND pr.status = 'active'
          AND c.status IN (
              'accepted',
              'partially_paid',
              'denied'
          )
          AND c.outstanding_balance > 0
        ORDER BY c.id DESC
        LIMIT 200
    ", $params)->fetchAll();
}

function paymentClaimLines(int $claimId): array
{
    $claim = getClaim($claimId);

    if (!$claim || !canAccessPractice((int)$claim['practice_id'])) {
        throw new RuntimeException('Claim access denied.');
    }

    return claimQuery("
        SELECT l.*,

            COALESCE((
                SELECT SUM(
                    CASE
                        WHEN p.payment_source = 'insurance'
                        THEN pl.copay_amount
                           + pl.deductible_amount
                           + pl.coinsurance_amount
                           + pl.other_responsibility
                        ELSE -pl.paid_amount
                    END
                )
                FROM payment_lines pl
                INNER JOIN payments p
                    ON p.id = pl.payment_id
                    AND p.organization_id = pl.organization_id
                WHERE pl.organization_id = l.organization_id
                  AND pl.claim_line_id = l.id
                  AND p.status = 'posted'
            ), 0) AS patient_balance

        FROM claim_lines l
        WHERE l.organization_id = ?
          AND l.claim_id = ?
        ORDER BY l.line_number
    ", [
        $claim['organization_id'],
        $claimId
    ])->fetchAll();
}

function getPayment(int $id): ?array
{
    [$scope, $params] = patientScope('p');

    $params[] = $id;

    return claimQuery("
        SELECT p.*,
               c.claim_number,
               b.batch_number,
               b.reference_number,
               b.payment_method,
               CONCAT(pt.first_name, ' ', pt.last_name)
                   AS patient_name
        FROM payments p
        INNER JOIN claims c
            ON c.id = p.claim_id
            AND c.organization_id = p.organization_id
        INNER JOIN payment_batches b
            ON b.id = p.batch_id
            AND b.organization_id = p.organization_id
        INNER JOIN patients pt
            ON pt.id = c.patient_id
            AND pt.organization_id = c.organization_id
        WHERE $scope AND p.id = ?
    ", $params)->fetch() ?: null;
}

function paymentAdjustment(
    int $org,
    int $lineId,
    string $group,
    string $reason,
    int $amount
): void
{
    if ($amount === 0) {
        return;
    }

    $code = claimQuery("
        SELECT id
        FROM adjustment_codes
        WHERE group_code = ?
          AND reason_code = ?
          AND status = 'active'
    ", [$group, $reason])->fetchColumn();

    if (!$code) {
        throw new RuntimeException('Adjustment code unavailable.');
    }

    claimQuery("
        INSERT INTO payment_adjustments (
            organization_id,
            payment_line_id,
            adjustment_code_id,
            amount
        )
        VALUES (?, ?, ?, ?)
    ", [
        $org,
        $lineId,
        $code,
        paymentDecimal($amount)
    ]);
}

function reconcileClaimPayments(int $claimId): void
{
    $claim = getClaim($claimId, true);

    if (!$claim) {
        throw new RuntimeException('Claim not found.');
    }

    $org = (int)$claim['organization_id'];

    $lines = paymentClaimLines($claimId);

    $totalPaid = 0;
    $totalAdjustment = 0;
    $patientBalance = 0;
    $totalBilled = 0;

    foreach ($lines as $line) {

        $totals = claimQuery("
            SELECT
                COALESCE(SUM(pl.paid_amount), 0) AS paid,
                COALESCE(SUM(pl.adjustment_amount), 0)
                    AS adjustment
            FROM payment_lines pl
            INNER JOIN payments p
                ON p.id = pl.payment_id
                AND p.organization_id = pl.organization_id
            WHERE pl.organization_id = ?
              AND pl.claim_line_id = ?
              AND p.status = 'posted'
        ", [
            $org,
            $line['id']
        ])->fetch();

        $paid = paymentCents($totals['paid']);
        $adjustment = paymentCents($totals['adjustment']);
        $billed = paymentCents($line['line_total']);
        $responsibility = paymentCents($line['patient_balance']);

        if (
            $paid + $adjustment > $billed ||
            $responsibility > $billed - $paid - $adjustment
        ) {
            throw new RuntimeException(
                'Service line reconciliation failed.'
            );
        }

        claimQuery("
            UPDATE claim_lines
            SET paid_amount = ?,
                adjustment_amount = ?
            WHERE organization_id = ?
              AND id = ?
        ", [
            paymentDecimal($paid),
            paymentDecimal($adjustment),
            $org,
            $line['id']
        ]);

        $totalPaid += $paid;
        $totalAdjustment += $adjustment;
        $patientBalance += $responsibility;
        $totalBilled += $billed;
    }

    if ($totalBilled !== paymentCents($claim['total_billed'])) {
        throw new RuntimeException('Claim total mismatch.');
    }

    $balance = $totalBilled - $totalPaid - $totalAdjustment;

    $status = $balance === 0
        ? 'paid'
        : (($totalPaid + $totalAdjustment > 0)
            ? 'partially_paid'
            : 'accepted');

    claimQuery("
        UPDATE claims
        SET total_paid = ?,
            total_adjustment = ?,
            patient_responsibility = ?,
            outstanding_balance = ?,
            status = ?
        WHERE organization_id = ?
          AND id = ?
    ", [
        paymentDecimal($totalPaid),
        paymentDecimal($totalAdjustment),
        paymentDecimal($patientBalance),
        paymentDecimal($balance),
        $status,
        $org,
        $claimId
    ]);
}

function postClaimPayment(array $input): int
{
    global $pdo;

    requirePermission('payments.manage');

    $user = requireLogin();
    $org = (int)$user['organization_id'];

    $claimId = (int)($input['claim_id'] ?? 0);
    $source = (string)($input['payment_source'] ?? '');
    $method = (string)($input['payment_method'] ?? '');
    $reference = trim((string)($input['reference_number'] ?? ''));
    $date = (string)($input['payment_date'] ?? '');
    $notes = trim((string)($input['notes'] ?? ''));
    $era = ($input['mode'] ?? '') === 'era';

    if (!in_array($source, ['insurance', 'patient'], true)) {
        throw new RuntimeException('Invalid payment source.');
    }

    if (!in_array(
        $method,
        ['eft', 'check', 'cash', 'card', 'other'],
        true
    )) {
        throw new RuntimeException('Invalid payment method.');
    }

    if ($reference === '' || strlen($reference) > 100) {
        throw new RuntimeException('Valid reference number required.');
    }

    if (!validPatientDate($date)) {
        throw new RuntimeException('Invalid payment date.');
    }

    if (strlen($notes) > 1000) {
        throw new RuntimeException('Notes are too long.');
    }

    if ($era && $source !== 'insurance') {
        throw new RuntimeException('ERA requires insurance payment.');
    }

    $pdo->beginTransaction();

    try {

        // Serialize posting within the organization.

        claimQuery("
            SELECT id
            FROM organizations
            WHERE id = ?
            FOR UPDATE
        ", [$org])->fetch();

        $claim = getClaim($claimId, true);

        if (
            !$claim ||
            !canAccessPractice((int)$claim['practice_id']) ||
            !in_array(
                $claim['status'],
                ['accepted', 'partially_paid', 'denied'],
                true
            )
        ) {
            throw new RuntimeException(
                'Claim is unavailable for payment posting.'
            );
        }

        $practice = claimQuery("
            SELECT timezone
            FROM practices
            WHERE organization_id = ?
              AND id = ?
        ", [$org, $claim['practice_id']])->fetch();

        $today = (new DateTimeImmutable(
            'now',
            new DateTimeZone($practice['timezone'])
        ))->format('Y-m-d');

        if ($date > $today || $date < $claim['service_date']) {
            throw new RuntimeException(
                'Payment date must be between service date and today.'
            );
        }

        $duplicate = claimQuery("
            SELECT id
            FROM payment_batches
            WHERE organization_id = ?
              AND reference_number = ?
              AND payment_source = ?
              AND status <> 'void'
            LIMIT 1
        ", [$org, $reference, $source])->fetchColumn();

        if ($duplicate) {
            throw new RuntimeException(
                'Duplicate payment reference detected.'
            );
        }

        $payerId = null;

        if ($source === 'insurance') {

            $payerId = claimQuery("
                SELECT payer_id
                FROM patient_insurances
                WHERE organization_id = ?
                  AND practice_id = ?
                  AND id = ?
            ", [
                $org,
                $claim['practice_id'],
                $claim['insurance_id']
            ])->fetchColumn();

            if (!$payerId) {
                throw new RuntimeException('Payer not found.');
            }
        }

        $lines = paymentClaimLines($claimId);

        $allocations = [];

        $totalPaid = 0;
        $totalAdjustment = 0;
        $totalResponsibility = 0;
        $totalAllowed = 0;
        $allAllowed = true;

        foreach ($lines as $line) {

            $lineId = (int)$line['id'];
            $row = $input['lines'][$lineId] ?? [];

            $paid = paymentCents($row['paid'] ?? '');
            $adjustment = paymentCents($row['adjustment'] ?? '');
            $copay = paymentCents($row['copay'] ?? '');
            $deductible = paymentCents($row['deductible'] ?? '');
            $coinsurance = paymentCents($row['coinsurance'] ?? '');

            $allowed = trim((string)($row['allowed'] ?? '')) !== ''
                ? paymentCents($row['allowed'])
                : null;

            $expected = trim((string)($row['expected'] ?? '')) !== ''
                ? paymentCents($row['expected'])
                : null;

            $responsibility = $copay + $deductible + $coinsurance;

            $billed = paymentCents($line['line_total']);

            $remaining = $billed
                - paymentCents($line['paid_amount'])
                - paymentCents($line['adjustment_amount']);

            $patientBalance = paymentCents($line['patient_balance']);

            if ($source === 'patient') {

                if (
                    $adjustment > 0 ||
                    $responsibility > 0 ||
                    $allowed !== null ||
                    $expected !== null
                ) {
                    throw new RuntimeException(
                        'Patient payments cannot assign insurance adjustments.'
                    );
                }

                if ($paid > $patientBalance) {
                    throw new RuntimeException(
                        'Payment exceeds patient responsibility.'
                    );
                }

            } else {

                if (
                    $paid + $adjustment + $responsibility
                    > $remaining - $patientBalance
                ) {
                    throw new RuntimeException(
                        'Insurance allocation exceeds available payer balance.'
                    );
                }

                if (
                    $allowed !== null &&
                    (
                        $allowed > $billed ||
                        $paid + $responsibility > $allowed
                    )
                ) {
                    throw new RuntimeException(
                        'Invalid allowed amount.'
                    );
                }

                if ($expected !== null && $expected > $billed) {
                    throw new RuntimeException(
                        'Expected reimbursement exceeds billed amount.'
                    );
                }
            }

            if ($paid + $adjustment > $remaining) {
                throw new RuntimeException(
                    'Service line overpayment detected.'
                );
            }

            if ($paid + $adjustment + $responsibility === 0) {
                continue;
            }

            $allocations[] = [
                'id' => $lineId,
                'code' => $line['code_snapshot'],
                'billed' => $billed,
                'paid' => $paid,
                'adjustment' => $adjustment,
                'copay' => $copay,
                'deductible' => $deductible,
                'coinsurance' => $coinsurance,
                'allowed' => $allowed,
                'expected' => $expected
            ];

            $totalPaid += $paid;
            $totalAdjustment += $adjustment;
            $totalResponsibility += $responsibility;

            if ($allowed === null) {
                $allAllowed = false;
            } else {
                $totalAllowed += $allowed;
            }
        }

        if (!$allocations) {
            throw new RuntimeException(
                'Enter at least one payment or adjustment.'
            );
        }

        $before = paymentCents($claim['outstanding_balance']);

        $after = $before - $totalPaid - $totalAdjustment;

        if ($after < 0) {
            throw new RuntimeException('Claim overpayment detected.');
        }

        // Create a fully allocated payment batch.

        claimQuery("
            INSERT INTO payment_batches (
                organization_id,
                practice_id,
                payer_id,
                batch_number,
                payment_source,
                payment_method,
                reference_number,
                payment_date,
                total_received,
                total_posted,
                status,
                notes,
                created_by
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'posted', ?, ?)
        ", [
            $org,
            $claim['practice_id'],
            $payerId,
            paymentNumber('BAT'),
            $source,
            $method,
            $reference,
            $date,
            paymentDecimal($totalPaid),
            paymentDecimal($totalPaid),
            $notes,
            $user['id']
        ]);

        $batchId = (int)$pdo->lastInsertId();

        // Create immutable payment transaction.

        claimQuery("
            INSERT INTO payments (
                organization_id,
                practice_id,
                batch_id,
                claim_id,
                payment_number,
                payment_source,
                payment_date,
                payment_amount,
                adjustment_amount,
                patient_responsibility,
                balance_before,
                balance_after,
                notes,
                posted_by
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            $org,
            $claim['practice_id'],
            $batchId,
            $claimId,
            paymentNumber(),
            $source,
            $date,
            paymentDecimal($totalPaid),
            paymentDecimal($totalAdjustment),
            paymentDecimal($totalResponsibility),
            paymentDecimal($before),
            paymentDecimal($after),
            $notes,
            $user['id']
        ]);

        $paymentId = (int)$pdo->lastInsertId();

        foreach ($allocations as $a) {

            claimQuery("
                INSERT INTO payment_lines (
                    organization_id,
                    payment_id,
                    claim_id,
                    claim_line_id,
                    billed_amount,
                    allowed_amount,
                    paid_amount,
                    adjustment_amount,
                    copay_amount,
                    deductible_amount,
                    coinsurance_amount
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ", [
                $org,
                $paymentId,
                $claimId,
                $a['id'],
                paymentDecimal($a['billed']),
                $a['allowed'] === null
                    ? null
                    : paymentDecimal($a['allowed']),
                paymentDecimal($a['paid']),
                paymentDecimal($a['adjustment']),
                paymentDecimal($a['copay']),
                paymentDecimal($a['deductible']),
                paymentDecimal($a['coinsurance'])
            ]);

            $paymentLineId = (int)$pdo->lastInsertId();

            paymentAdjustment(
                $org,
                $paymentLineId,
                'CO',
                '45',
                $a['adjustment']
            );

            paymentAdjustment(
                $org,
                $paymentLineId,
                'PR',
                '1',
                $a['deductible']
            );

            paymentAdjustment(
                $org,
                $paymentLineId,
                'PR',
                '2',
                $a['coinsurance']
            );

            paymentAdjustment(
                $org,
                $paymentLineId,
                'PR',
                '3',
                $a['copay']
            );

            // Potential underpayment intelligence.

            if (
                $source === 'insurance' &&
                $a['expected'] !== null &&
                $a['paid'] < $a['expected']
            ) {

                $variance = $a['expected'] - $a['paid'];

                claimQuery("
                    INSERT INTO financial_alerts (
                        organization_id,
                        practice_id,
                        claim_id,
                        payment_id,
                        alert_type,
                        severity,
                        title,
                        description,
                        recommendation,
                        expected_amount,
                        actual_amount,
                        variance_amount
                    )
                    VALUES (
                        ?, ?, ?, ?,
                        'underpayment',
                        'high',
                        ?, ?, ?, ?, ?, ?
                    )
                ", [
                    $org,
                    $claim['practice_id'],
                    $claimId,
                    $paymentId,
                    'Potential Underpayment: ' . $a['code'],
                    'Payment is below the entered expected reimbursement.',
                    'Review payer contract, remittance and prior payments.',
                    paymentDecimal($a['expected']),
                    paymentDecimal($a['paid']),
                    paymentDecimal($variance)
                ]);
            }
        }

        // Recalculate claim financial totals.

        reconcileClaimPayments($claimId);

        $updated = getClaim($claimId);

        if (paymentCents($updated['outstanding_balance']) !== $after) {
            throw new RuntimeException('Payment reconciliation mismatch.');
        }

        // Create simulated ERA record.

        if ($era) {

            claimQuery("
                INSERT INTO era_records (
                    organization_id,
                    practice_id,
                    payer_id,
                    batch_id,
                    era_number,
                    trace_number,
                    remittance_date,
                    total_billed,
                    total_paid,
                    total_adjustment,
                    total_patient_responsibility,
                    status,
                    created_by
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'posted', ?)
            ", [
                $org,
                $claim['practice_id'],
                $payerId,
                $batchId,
                paymentNumber('ERA'),
                $reference,
                $date,
                $claim['total_billed'],
                paymentDecimal($totalPaid),
                paymentDecimal($totalAdjustment),
                paymentDecimal($totalResponsibility),
                $user['id']
            ]);

            $eraId = (int)$pdo->lastInsertId();

            claimQuery("
                INSERT INTO era_claims (
                    organization_id,
                    practice_id,
                    era_id,
                    claim_id,
                    billed_amount,
                    allowed_amount,
                    paid_amount,
                    adjustment_amount,
                    patient_responsibility,
                    adjudication_status,
                    response_message
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ", [
                $org,
                $claim['practice_id'],
                $eraId,
                $claimId,
                $claim['total_billed'],
                $allAllowed
                    ? paymentDecimal($totalAllowed)
                    : null,
                paymentDecimal($totalPaid),
                paymentDecimal($totalAdjustment),
                paymentDecimal($totalResponsibility),
                $after === 0 ? 'paid' : 'partially_paid',
                'Test simulated remittance.'
            ]);
        }

        claimHistory(
            $claimId,
            $claim['status'],
            $updated['status'],
            'payment_posted',
            'Payment posted and financial balances reconciled.'
        );

        $pdo->commit();

        return $paymentId;

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }
}

function reverseClaimPayment(int $id, string $reason): void
{
    global $pdo;

    requirePermission('payments.manage');

    $user = requireLogin();

    $reason = trim($reason);

    if (strlen($reason) < 5 || strlen($reason) > 1000) {
        throw new RuntimeException('Enter a valid reversal reason.');
    }

    $pdo->beginTransaction();

    try {

        claimQuery("
            SELECT id
            FROM organizations
            WHERE id = ?
            FOR UPDATE
        ", [$user['organization_id']])->fetch();

        $payment = getPayment($id);

        if (
            !$payment ||
            $payment['status'] !== 'posted' ||
            !canAccessPractice((int)$payment['practice_id'])
        ) {
            throw new RuntimeException('Payment cannot be reversed.');
        }

        $org = (int)$payment['organization_id'];

        $claim = getClaim((int)$payment['claim_id'], true);

        if (
            !$claim ||
            !in_array(
                $claim['status'],
                ['accepted', 'partially_paid', 'paid'],
                true
            )
        ) {
            throw new RuntimeException('Claim status prevents reversal.');
        }

        $latest = claimQuery("
            SELECT MAX(id)
            FROM payments
            WHERE organization_id = ?
              AND claim_id = ?
              AND status = 'posted'
        ", [
            $org,
            $payment['claim_id']
        ])->fetchColumn();

        if ((int)$latest !== $id) {
            throw new RuntimeException(
                'Reverse newer claim payments first.'
            );
        }

        $eraExists = claimQuery("
            SELECT id
            FROM era_records
            WHERE organization_id = ?
              AND batch_id = ?
        ", [
            $org,
            $payment['batch_id']
        ])->fetchColumn();

        if ($eraExists) {
            throw new RuntimeException(
                'ERA reversal requires a separate remittance correction.'
            );
        }

        claimQuery("
            INSERT INTO payment_reversals (
                organization_id,
                payment_id,
                reversal_number,
                reversal_reason,
                reversed_amount,
                reversed_adjustment,
                reversed_by
            )
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ", [
            $org,
            $id,
            paymentNumber('REV'),
            $reason,
            $payment['payment_amount'],
            $payment['adjustment_amount'],
            $user['id']
        ]);

        claimQuery("
            UPDATE payments
            SET status = 'reversed'
            WHERE organization_id = ?
              AND id = ?
        ", [$org, $id]);

        claimQuery("
            UPDATE payment_batches
            SET status = 'void',
                total_posted = 0
            WHERE organization_id = ?
              AND id = ?
        ", [$org, $payment['batch_id']]);

        claimQuery("
            UPDATE financial_alerts
            SET status = 'dismissed',
                resolved_by = ?,
                resolved_at = UTC_TIMESTAMP()
            WHERE organization_id = ?
              AND payment_id = ?
              AND status IN ('open', 'in_review')
        ", [$user['id'], $org, $id]);

        reconcileClaimPayments((int)$payment['claim_id']);

        $updated = getClaim((int)$payment['claim_id']);

        claimHistory(
            (int)$payment['claim_id'],
            $claim['status'],
            $updated['status'],
            'payment_reversed',
            'Payment reversed: ' . $reason
        );

        $pdo->commit();

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }
}