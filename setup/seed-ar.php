<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once __DIR__ . '/../config/database.php';

function arSeedQuery(
    PDO $pdo,
    string $sql,
    array $params = []
): PDOStatement {

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt;
}

function arSeedInsert(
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

    arSeedQuery(
        $pdo,
        "INSERT INTO `$table`
         ($columns) VALUES ($values)",
        array_values($data)
    );

    return (int) $pdo->lastInsertId();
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
            'Incorrect database selected.'
        );
    }

    $org = 1;
    $admin = 1;

    $today = new DateTimeImmutable(
        'today',
        new DateTimeZone('America/New_York')
    );

    $pdo->beginTransaction();

    $claims = arSeedQuery(
        $pdo,
        "SELECT c.*
         FROM claims c
         INNER JOIN patients p
            ON p.id = c.patient_id
            AND p.organization_id = c.organization_id
            AND p.practice_id = c.practice_id
         WHERE c.organization_id = ?
         AND c.claim_number LIKE 'TEST-CLM-%'
         AND p.patient_number LIKE 'TEST26-%'
         AND c.submission_mode = 'simulation'
         AND c.outstanding_balance > 0
         AND c.status IN (
            'accepted',
            'denied',
            'partially_paid'
         )
         ORDER BY c.service_date ASC, c.id ASC
         FOR UPDATE",
        [$org]
    )->fetchAll(PDO::FETCH_ASSOC);

    if (count($claims) !== 50) {

        throw new RuntimeException(
            'Expected 50 outstanding demo claims. Found: '
            . count($claims)
        );
    }

    $existing = arSeedQuery(
        $pdo,
        "SELECT COUNT(*)
         FROM ar_accounts
         WHERE organization_id = ?
         AND ar_number LIKE 'TEST-AR-%'",
        [$org]
    )->fetchColumn();

    if ((int) $existing > 0) {

        throw new RuntimeException(
            'Demo AR dataset already exists.'
        );
    }

    $arEmployee = arSeedQuery(
        $pdo,
        "SELECT u.id
         FROM users u
         INNER JOIN organization_members om
            ON om.user_id = u.id
         INNER JOIN user_roles ur
            ON ur.user_id = u.id
            AND ur.organization_id = om.organization_id
         INNER JOIN roles r
            ON r.id = ur.role_id
         WHERE om.organization_id = ?
         AND om.status = 'active'
         AND u.status = 'active'
         AND r.role_slug = 'ar_specialist'
         ORDER BY u.id
         LIMIT 1",
        [$org]
    )->fetchColumn();

    $arEmployee = $arEmployee
        ? (int) $arEmployee
        : $admin;

    $arCount = 0;
    $followupCount = 0;
    $notificationCount = 0;

    $totalOutstanding = 0;

    $priorityCounts = [
        'low' => 0,
        'medium' => 0,
        'high' => 0,
        'critical' => 0
    ];

    echo "====================================\n";
    echo " MEDX SOFT - AR DEMO DATA SEEDER\n";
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
        $practiceId = (int) $claim['practice_id'];

        $existingAccount = arSeedQuery(
            $pdo,
            "SELECT id FROM ar_accounts
             WHERE organization_id = ?
             AND claim_id = ?
             LIMIT 1",
            [$org, $claimId]
        )->fetchColumn();

        if ($existingAccount) {

            throw new RuntimeException(
                'AR account already exists for claim '
                . $claim['claim_number']
            );
        }

        $assignedTo = $admin;

        if ($arEmployee !== $admin) {

            $assignedPractice = arSeedQuery(
                $pdo,
                "SELECT COUNT(*)
                 FROM practice_assignments
                 WHERE organization_id = ?
                 AND practice_id = ?
                 AND user_id = ?",
                [
                    $org,
                    $practiceId,
                    $arEmployee
                ]
            )->fetchColumn();

            if ((int) $assignedPractice > 0) {
                $assignedTo = $arEmployee;
            }
        }

        $balanceCents = (int) round(
            (float) $claim['outstanding_balance'] * 100
        );

        $balance = number_format(
            $balanceCents / 100,
            2,
            '.',
            ''
        );

        $serviceDate = new DateTimeImmutable(
            $claim['service_date'],
            new DateTimeZone('America/New_York')
        );

        $agingDays = $serviceDate > $today
            ? 0
            : (int) $serviceDate->diff($today)->days;

        /*
         * Synthetic AR priority calculation.
         */

        if ($agingDays > 90) {

            $agingScore = 40;

        } elseif ($agingDays > 60) {

            $agingScore = 30;

        } elseif ($agingDays > 30) {

            $agingScore = 20;

        } else {

            $agingScore = 10;
        }

        if ($balanceCents >= 20000) {

            $financialScore = 25;

        } elseif ($balanceCents >= 10000) {

            $financialScore = 20;

        } elseif ($balanceCents >= 5000) {

            $financialScore = 10;

        } else {

            $financialScore = 5;
        }

        $denialScore = $claim['status'] === 'denied'
            ? 25
            : 0;

        $followupScore = $n <= 20
            ? 10
            : 0;

        $score = min(
            100,
            $agingScore
            + $financialScore
            + $denialScore
            + $followupScore
        );

        if ($score >= 80) {

            $priority = 'critical';

        } elseif ($score >= 60) {

            $priority = 'high';

        } elseif ($score >= 35) {

            $priority = 'medium';

        } else {

            $priority = 'low';
        }

        /*
         * Select workflow scenario.
         */

        if ($claim['status'] === 'denied') {

            $status = 'escalated';

            $taskType = 'denial_review';

            $taskTitle = 'Review denied claim';

            $recommendation =
                'Review denial reason and prepare '
                . 'correction or appeal.';

        } elseif ($claim['status'] === 'partially_paid') {

            $status = 'in_progress';

            $taskType = 'payment_review';

            $taskTitle = 'Review outstanding payment';

            $recommendation =
                'Review remittance and reconcile '
                . 'remaining insurance balance.';

        } else {

            $status = 'payer_review';

            $taskType = 'claim_status';

            $taskTitle = 'Check payer claim status';

            $recommendation =
                'Check simulated payer status '
                . 'and expected payment date.';
        }

        $dueDays = match ($priority) {
            'critical' => 1,
            'high' => 3,
            'medium' => 7,
            default => 14
        };

        $dueDate = $today
            ->modify("+$dueDays days")
            ->format('Y-m-d');

        /*
         * Create AR account.
         */

        $arId = arSeedInsert(
            $pdo,
            'ar_accounts',
            [
                'organization_id' => $org,
                'practice_id' => $practiceId,
                'claim_id' => $claimId,
                'ar_number' => 'TEST-AR-' . $serial,
                'assigned_to' => $assignedTo,
                'priority_score' => $score,
                'priority' => $priority,
                'status' => $status,
                'next_followup_date' => $dueDate,
                'created_by' => $admin
            ]
        );

        /*
         * AR history.
         */

        arSeedInsert(
            $pdo,
            'ar_history',
            [
                'organization_id' => $org,
                'ar_account_id' => $arId,
                'previous_status' => null,
                'new_status' => $status,
                'action' => 'demo_ar_created',
                'remarks' =>
                    'Synthetic test AR scenario.',
                'changed_by' => $admin
            ]
        );

        /*
         * AR priority analysis.
         */

        arSeedInsert(
            $pdo,
            'ar_priority_analysis',
            [
                'organization_id' => $org,
                'ar_account_id' => $arId,
                'aging_days' => $agingDays,
                'outstanding_amount' => $balance,
                'aging_score' => $agingScore,
                'financial_score' => $financialScore,
                'denial_score' => $denialScore,
                'followup_score' => $followupScore,
                'total_score' => $score,
                'priority' => $priority,
                'recommendation' => $recommendation,
                'engine_version' => 'DEMO-FIXTURE',
                'analyzed_by' => $admin
            ]
        );

        /*
         * Generate 20 follow-up tasks.
         */

        if ($n <= 20) {

            arSeedInsert(
                $pdo,
                'ar_followups',
                [
                    'organization_id' => $org,
                    'ar_account_id' => $arId,
                    'task_number' =>
                        'TEST-FUP-' . $serial,
                    'task_title' => $taskTitle,
                    'task_description' =>
                        $recommendation,
                    'followup_type' => $taskType,
                    'assigned_to' => $assignedTo,
                    'due_date' => $dueDate,
                    'priority' => $priority,
                    'status' => $n % 4 === 0
                        ? 'in_progress'
                        : 'pending',
                    'created_by' => $admin
                ]
            );

            $followupCount++;
        }

        /*
         * Generate 15 smart notifications.
         */

        if ($n <= 15) {

            $severity = match ($priority) {
                'critical' => 'critical',
                'high', 'medium' => 'warning',
                default => 'info'
            };

            arSeedInsert(
                $pdo,
                'system_notifications',
                [
                    'organization_id' => $org,
                    'practice_id' => $practiceId,
                    'target_user_id' => null,
                    'required_permission' => 'ar.manage',
                    'notification_type' => 'ar',
                    'severity' => $severity,
                    'title' =>
                        strtoupper($priority)
                        . ' AR Follow-up Required',
                    'message' =>
                        $claim['claim_number']
                        . ' has an outstanding balance of USD '
                        . $balance
                        . '. ' . $recommendation
                        . ' Test mode.',
                    'source_module' => 'ar',
                    'source_record_id' => $arId,
                    'deduplication_key' =>
                        'TEST-AR-NOTIFY-' . $serial,
                    'status' => 'active'
                ]
            );

            $notificationCount++;
        }

        $arCount++;

        $priorityCounts[$priority]++;

        $totalOutstanding += $balanceCents;

        echo "[OK] TEST-AR-$serial"
            . " | "
            . strtoupper($priority)
            . " | Score: $score"
            . " | USD $balance\n";
    }

    arSeedInsert(
        $pdo,
        'activity_logs',
        [
            'organization_id' => $org,
            'user_id' => $admin,
            'action' => 'demo_ar_generated',
            'module' => 'testing',
            'description' =>
                '50 AR accounts, 20 follow-ups and '
                . '15 notifications generated.',
            'ip_address' => '127.0.0.1'
        ]
    );

    $pdo->commit();

    echo "\n====================================\n";
    echo " AR DEMO DATA GENERATED\n";
    echo "====================================\n\n";

    echo "AR Accounts: $arCount\n";
    echo "Follow-up Tasks: $followupCount\n";
    echo "Notifications: $notificationCount\n";

    echo "\nPriority Distribution:\n";

    foreach ($priorityCounts as $priority => $count) {

        echo strtoupper($priority)
            . ": "
            . $count
            . "\n";
    }

    echo "\nOutstanding AR: USD "
        . number_format(
            $totalOutstanding / 100,
            2
        )
        . "\n";

    echo "\nOriginal records preserved.\n";
    echo "Claim balances unchanged.\n";
    echo "Test mode only.\n";

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    echo "\n[ERROR] "
        . $e->getMessage()
        . "\n";

    echo "Transaction rolled back.\n";

    exit(1);
}