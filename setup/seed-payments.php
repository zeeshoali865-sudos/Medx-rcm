<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once __DIR__ . '/../config/database.php';

function seedQuery(
    PDO $pdo,
    string $sql,
    array $params = []
): PDOStatement {

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt;
}

function seedRow(
    PDO $pdo,
    string $table,
    array $data
): int {

    $columns = implode(
        ', ',
        array_map(
            fn($key) => "`$key`",
            array_keys($data)
        )
    );

    $values = implode(
        ', ',
        array_fill(0, count($data), '?')
    );

    seedQuery(
        $pdo,
        "INSERT INTO `$table`
         ($columns) VALUES ($values)",
        array_values($data)
    );

    return (int) $pdo->lastInsertId();
}

function seedMoney(int $cents): string {

    return number_format(
        $cents / 100,
        2,
        '.',
        ''
    );
}

function seedHistory(
    PDO $pdo,
    int $claimId,
    string $previous,
    string $status,
    string $action
): void {

    seedRow(
        $pdo,
        'claim_status_history',
        [
            'organization_id' => 1,
            'claim_id' => $claimId,
            'previous_status' => $previous,
            'new_status' => $status,
            'action' => $action,
            'remarks' => 'Synthetic synthetic test scenario.',
            'changed_by' => 1
        ]
    );
}

try {

    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    if ($pdo->query(
        "SELECT DATABASE()"
    )->fetchColumn() !== 'medx_rcm') {

        throw new RuntimeException(
            'Incorrect database.'
        );
    }

    $org = 1;
    $admin = 1;

    $today = (
        new DateTimeImmutable(
            'today',
            new DateTimeZone('America/New_York')
        )
    )->format('Y-m-d');

    $now = gmdate('Y-m-d H:i:s');

    $pdo->beginTransaction();

    $claims = seedQuery(
        $pdo,
        "SELECT c.*, i.payer_id
         FROM claims c
         INNER JOIN patients p
            ON p.id = c.patient_id
            AND p.organization_id = c.organization_id
            AND p.practice_id = c.practice_id
         INNER JOIN patient_insurances i
            ON i.id = c.insurance_id
            AND i.organization_id = c.organization_id
            AND i.practice_id = c.practice_id
            AND i.patient_id = c.patient_id
         WHERE c.organization_id = ?
         AND c.claim_number LIKE 'TEST-CLM-%'
         AND p.patient_number LIKE 'TEST26-%'
         AND c.submission_mode = 'simulation'
         ORDER BY c.claim_number
         FOR UPDATE",
        [$org]
    )->fetchAll(PDO::FETCH_ASSOC);

    if (count($claims) !== 100) {

        throw new RuntimeException(
            'Exactly 100 demo claims required. Found: '
            . count($claims)
        );
    }

    foreach ($claims as $claim) {

        if (
            $claim['status'] !== 'draft'
            || (float) $claim['total_paid'] !== 0.0
            || (float) $claim['total_adjustment'] !== 0.0
        ) {

            throw new RuntimeException(
                'Demo claims already processed or modified.'
            );
        }

        $existing = seedQuery(
            $pdo,
            "SELECT
                (SELECT COUNT(*) FROM payments
                 WHERE organization_id = ?
                 AND claim_id = ?)
                +
                (SELECT COUNT(*) FROM denials
                 WHERE organization_id = ?
                 AND claim_id = ?)
                +
                (SELECT COUNT(*) FROM claim_submissions
                 WHERE organization_id = ?
                 AND claim_id = ?)",
            [
                $org, $claim['id'],
                $org, $claim['id'],
                $org, $claim['id']
            ]
        )->fetchColumn();

        if ((int) $existing > 0) {

            throw new RuntimeException(
                'Existing financial activity detected.'
            );
        }
    }

    $denialRules = seedQuery(
        $pdo,
        "SELECT r.*, a.description AS code_description
         FROM denial_rules r
         INNER JOIN adjustment_codes a
            ON a.id = r.adjustment_code_id
         INNER JOIN denial_categories d
            ON d.id = r.category_id
         WHERE r.status = 'active'
         AND a.status = 'active'
         AND d.status = 'active'
         AND a.adjustment_type = 'denial'
         ORDER BY r.id"
    )->fetchAll(PDO::FETCH_ASSOC);

    if (!$denialRules) {

        throw new RuntimeException(
            'No active denial rules found.'
        );
    }

    $contractualCode = seedQuery(
        $pdo,
        "SELECT id FROM adjustment_codes
         WHERE group_code = 'CO'
         AND reason_code = '45'
         AND status = 'active'
         LIMIT 1"
    )->fetchColumn();

    if (!$contractualCode) {

        throw new RuntimeException(
            'CO-45 adjustment code not found.'
        );
    }

    $counts = [
        'paid' => 0,
        'partially_paid' => 0,
        'denied' => 0,
        'accepted' => 0,
        'ready' => 0
    ];

    $totalBilled = 0;
    $totalPaid = 0;
    $totalAdjustment = 0;
    $totalOutstanding = 0;

    echo "====================================\n";
    echo " MEDX SOFT - PAYMENT DEMO SEEDER\n";
    echo "====================================\n\n";

    foreach ($claims as $index => $claim) {

        $n = $index + 1;

        $serial = str_pad(
            (string) $n,
            5,
            '0',
            STR_PAD_LEFT
        );

        $claimId = (int) $claim['id'];
        $practice = (int) $claim['practice_id'];

        $billed = (int) round(
            (float) $claim['total_billed'] * 100
        );

        $lines = seedQuery(
            $pdo,
            "SELECT * FROM claim_lines
             WHERE organization_id = ?
             AND claim_id = ?
             ORDER BY line_number
             FOR UPDATE",
            [$org, $claimId]
        )->fetchAll(PDO::FETCH_ASSOC);

        if (
            count($lines) !== 1
            || $billed <= 0
            || (int) round(
                (float) $lines[0]['line_total'] * 100
            ) !== $billed
        ) {

            throw new RuntimeException(
                'Unexpected demo claim line structure.'
            );
        }

        $line = $lines[0];

        $paid = 0;
        $adjustment = 0;
        $balance = $billed;

        if ($n <= 45) {

            $status = 'paid';

            $adjustment = intdiv(
                $billed * 20,
                100
            );

            $paid = $billed - $adjustment;

        } elseif ($n <= 70) {

            $status = 'partially_paid';

            $paid = intdiv(
                $billed * 50,
                100
            );

            $adjustment = intdiv(
                $billed * 20,
                100
            );

        } elseif ($n <= 85) {

            $status = 'denied';

        } elseif ($n <= 95) {

            $status = 'accepted';

        } else {

            $status = 'ready';
        }

        $balance = $billed - $paid - $adjustment;

        /*
         * Synthetic scrub fixture.
         * This is not execution of the real scrub engine.
         */

        $scrubId = seedRow(
            $pdo,
            'claim_scrub_runs',
            [
                'organization_id' => $org,
                'claim_id' => $claimId,
                'readiness_score' => 100,
                'risk_level' => 'low',
                'total_rules' => 1,
                'passed_rules' => 1,
                'failed_rules' => 0,
                'warning_count' => 0,
                'blocking_errors' => 0,
                'engine_version' => 'DEMO-FIXTURE',
                'scrubbed_by' => $admin
            ]
        );

        seedRow(
            $pdo,
            'claim_scrub_results',
            [
                'organization_id' => $org,
                'claim_id' => $claimId,
                'scrub_run_id' => $scrubId,
                'category' => 'financial',
                'rule_code' => 'DEMO_TOTAL',
                'rule_name' => 'Synthetic claim total check',
                'severity' => 'info',
                'result' => 'passed',
                'is_blocking' => 0,
                'max_points' => 100,
                'earned_points' => 100,
                'message' => 'Demo claim line matches billed total.',
                'recommendation' =>
                    'Run actual claim scrubber for validation.'
            ]
        );

        seedHistory(
            $pdo,
            $claimId,
            'draft',
            'ready',
            'demo_scrub_fixture'
        );

        if ($status !== 'ready') {

            seedRow(
                $pdo,
                'claim_submissions',
                [
                    'organization_id' => $org,
                    'claim_id' => $claimId,
                    'scrub_run_id' => $scrubId,
                    'submission_number' =>
                        'TEST-SUB-' . $serial,
                    'clearinghouse_name' =>
                        'MEDX Local Simulation',
                    'submission_mode' => 'simulation',
                    'transmission_status' => 'sent',
                    'response_status' => 'accepted',
                    'response_code' => 'DEMO-200',
                    'response_message' =>
                        'Synthetic acceptance. No external transmission.',
                    'submitted_by' => $admin,
                    'submitted_at' => $now,
                    'responded_at' => $now
                ]
            );

            seedHistory(
                $pdo,
                $claimId,
                'ready',
                'submitted',
                'demo_submission'
            );

            seedHistory(
                $pdo,
                $claimId,
                'submitted',
                'accepted',
                'demo_acceptance'
            );
        }

        /*
         * Payment posting fixtures
         */

        if ($paid > 0) {

            $batchId = seedRow(
                $pdo,
                'payment_batches',
                [
                    'organization_id' => $org,
                    'practice_id' => $practice,
                    'payer_id' => $claim['payer_id'],
                    'batch_number' =>
                        'TEST-BAT-' . $serial,
                    'payment_source' => 'insurance',
                    'payment_method' => 'eft',
                    'reference_number' =>
                        'TEST-EFT-' . $serial,
                    'payment_date' => $today,
                    'total_received' => seedMoney($paid),
                    'total_posted' => seedMoney($paid),
                    'currency' => 'USD',
                    'status' => 'posted',
                    'notes' => 'Synthetic test payment.',
                    'created_by' => $admin
                ]
            );

            $paymentId = seedRow(
                $pdo,
                'payments',
                [
                    'organization_id' => $org,
                    'practice_id' => $practice,
                    'batch_id' => $batchId,
                    'claim_id' => $claimId,
                    'payment_number' =>
                        'TEST-PAY-' . $serial,
                    'payment_source' => 'insurance',
                    'payment_date' => $today,
                    'payment_amount' => seedMoney($paid),
                    'adjustment_amount' =>
                        seedMoney($adjustment),
                    'patient_responsibility' => '0.00',
                    'balance_before' => seedMoney($billed),
                    'balance_after' => seedMoney($balance),
                    'status' => 'posted',
                    'notes' => 'Test mode only.',
                    'posted_by' => $admin
                ]
            );

            $paymentLineId = seedRow(
                $pdo,
                'payment_lines',
                [
                    'organization_id' => $org,
                    'payment_id' => $paymentId,
                    'claim_id' => $claimId,
                    'claim_line_id' => $line['id'],
                    'billed_amount' => seedMoney($billed),
                    'allowed_amount' =>
                        seedMoney($billed - $adjustment),
                    'paid_amount' => seedMoney($paid),
                    'adjustment_amount' =>
                        seedMoney($adjustment),
                    'copay_amount' => '0.00',
                    'deductible_amount' => '0.00',
                    'coinsurance_amount' => '0.00',
                    'other_responsibility' => '0.00'
                ]
            );

            seedRow(
                $pdo,
                'payment_adjustments',
                [
                    'organization_id' => $org,
                    'payment_line_id' => $paymentLineId,
                    'adjustment_code_id' => $contractualCode,
                    'amount' => seedMoney($adjustment),
                    'notes' => 'Synthetic contractual adjustment.'
                ]
            );

            seedQuery(
                $pdo,
                "UPDATE claim_lines
                 SET paid_amount = ?,
                     adjustment_amount = ?
                 WHERE organization_id = ?
                 AND claim_id = ?
                 AND id = ?",
                [
                    seedMoney($paid),
                    seedMoney($adjustment),
                    $org,
                    $claimId,
                    $line['id']
                ]
            );

            seedHistory(
                $pdo,
                $claimId,
                'accepted',
                $status,
                'demo_payment_posted'
            );
        }

        /*
         * Denial management fixtures
         */

        if ($status === 'denied') {

            $rule = $denialRules[
                ($n - 71) % count($denialRules)
            ];

            $priority = $n % 3 === 0
                ? 'critical'
                : 'high';

            $score = $priority === 'critical'
                ? 95
                : 80;

            $denialId = seedRow(
                $pdo,
                'denials',
                [
                    'organization_id' => $org,
                    'practice_id' => $practice,
                    'claim_id' => $claimId,
                    'claim_line_id' => null,
                    'adjustment_code_id' =>
                        $rule['adjustment_code_id'],
                    'category_id' => $rule['category_id'],
                    'denial_number' =>
                        'TEST-DEN-' . $serial,
                    'payer_reference' =>
                        'TEST-REF-' . $serial,
                    'denial_date' => $today,
                    'denial_amount' => seedMoney($billed),
                    'recovered_amount' => '0.00',
                    'written_off_amount' => '0.00',
                    'outstanding_amount' =>
                        seedMoney($billed),
                    'denial_scope' => 'claim',
                    'detection_source' => 'manual',
                    'denial_description' =>
                        'Synthetic denial: '
                        . $rule['code_description'],
                    'root_cause' => $rule['root_cause'],
                    'recommended_action' =>
                        $rule['recommended_action'],
                    'priority_score' => $score,
                    'priority' => $priority,
                    'appeal_deadline' =>
                        date(
                            'Y-m-d',
                            strtotime($today . ' +30 days')
                        ),
                    'next_followup_date' =>
                        date(
                            'Y-m-d',
                            strtotime($today . ' +3 days')
                        ),
                    'assigned_to' => $admin,
                    'status' => 'new',
                    'created_by' => $admin
                ]
            );

            seedRow(
                $pdo,
                'denial_history',
                [
                    'organization_id' => $org,
                    'denial_id' => $denialId,
                    'previous_status' => null,
                    'new_status' => 'new',
                    'action' => 'demo_denial_created',
                    'remarks' => 'Synthetic denial scenario.',
                    'changed_by' => $admin
                ]
            );

            seedRow(
                $pdo,
                'denial_analysis',
                [
                    'organization_id' => $org,
                    'denial_id' => $denialId,
                    'analysis_type' => 'root_cause',
                    'analysis_title' =>
                        'Demo Denial Root Cause',
                    'analysis_result' =>
                        $rule['root_cause'],
                    'recommendation' =>
                        $rule['recommended_action'],
                    'priority_score' => $score,
                    'severity' => $priority,
                    'engine_version' => 'DEMO-FIXTURE',
                    'analyzed_by' => $admin
                ]
            );

            seedHistory(
                $pdo,
                $claimId,
                'accepted',
                'denied',
                'demo_denial_recorded'
            );
        }

        /*
         * Reconcile claim financial totals
         */

        seedQuery(
            $pdo,
            "UPDATE claims
             SET total_paid = ?,
                 total_adjustment = ?,
                 patient_responsibility = 0,
                 outstanding_balance = ?,
                 readiness_score = 100,
                 risk_level = 'low',
                 status = ?,
                 scrubbed_at = ?,
                 submitted_at = ?
             WHERE organization_id = ?
             AND id = ?
             AND status = 'draft'",
            [
                seedMoney($paid),
                seedMoney($adjustment),
                seedMoney($balance),
                $status,
                $now,
                $status === 'ready' ? null : $now,
                $org,
                $claimId
            ]
        );

        $counts[$status]++;

        $totalBilled += $billed;
        $totalPaid += $paid;
        $totalAdjustment += $adjustment;
        $totalOutstanding += $balance;

        echo "[OK] "
            . $claim['claim_number']
            . " | "
            . strtoupper($status)
            . " | Balance: USD "
            . seedMoney($balance)
            . "\n";
    }

    if (
        $totalBilled !==
        $totalPaid + $totalAdjustment + $totalOutstanding
    ) {

        throw new RuntimeException(
            'Financial reconciliation failed.'
        );
    }

    seedRow(
        $pdo,
        'activity_logs',
        [
            'organization_id' => $org,
            'user_id' => $admin,
            'action' => 'demo_payments_generated',
            'module' => 'testing',
            'description' =>
                '100 synthetic claims processed. '
                . '70 payments and 15 denials generated.',
            'ip_address' => '127.0.0.1'
        ]
    );

    $pdo->commit();

    echo "\n====================================\n";
    echo " DEMO PROCESSING SUCCESSFUL\n";
    echo "====================================\n\n";

    foreach ($counts as $status => $count) {

        echo str_pad(
            strtoupper($status),
            25
        ) . $count . "\n";
    }

    echo "\nTotal billed: USD "
        . seedMoney($totalBilled);

    echo "\nTotal paid: USD "
        . seedMoney($totalPaid);

    echo "\nTotal adjustments: USD "
        . seedMoney($totalAdjustment);

    echo "\nOutstanding: USD "
        . seedMoney($totalOutstanding);

    echo "\n\nFinancial reconciliation: PASSED\n";
    echo "Original records preserved.\n";
    echo "Test mode only.\n";

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    echo "\n[ERROR] " . $e->getMessage() . "\n";
    echo "Transaction rolled back.\n";

    exit(1);
}