<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once __DIR__ . '/../config/database.php';

$passed = 0;
$failed = 0;

function testResult(
    string $name,
    bool $success,
    string $details = ''
): void {

    global $passed, $failed;

    if ($success) {
        $passed++;
        echo "[PASS] ";
    } else {
        $failed++;
        echo "[FAIL] ";
    }

    echo $name;

    if ($details !== '') {
        echo " | " . $details;
    }

    echo PHP_EOL;
}

function testValue(
    PDO $pdo,
    string $sql
): int {

    return (int) $pdo
        ->query($sql)
        ->fetchColumn();
}

function testCount(
    PDO $pdo,
    string $name,
    string $sql,
    int $expected
): void {

    try {

        $actual = testValue($pdo, $sql);

        testResult(
            $name,
            $actual === $expected,
            "Expected: $expected | Found: $actual"
        );

    } catch (Throwable $e) {

        testResult(
            $name,
            false,
            $e->getMessage()
        );
    }
}

echo "\n";
echo "========================================\n";
echo " MEDX SOFT - SYSTEM HEALTH TEST\n";
echo " Intelligent Medical Billing & RCM\n";
echo "========================================\n\n";

try {

    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    $database = $pdo
        ->query("SELECT DATABASE()")
        ->fetchColumn();

    testResult(
        'Database connection',
        $database === 'medx_rcm',
        (string) $database
    );

    if ($database !== 'medx_rcm') {
        exit(1);
    }

    echo "\n--- DATABASE TABLES ---\n\n";

    $tables = [
        'organizations',
        'users',
        'roles',
        'permissions',
        'role_permissions',
        'organization_members',
        'user_roles',
        'practices',
        'practice_assignments',
        'providers',
        'patients',
        'payers',
        'patient_insurances',
        'eligibility_checks',
        'medical_codes',
        'coding_mappings',
        'fee_schedules',
        'charges',
        'charge_lines',
        'charge_diagnoses',
        'charge_line_diagnoses',
        'charge_validations',
        'claims',
        'claim_lines',
        'claim_diagnoses',
        'claim_line_diagnoses',
        'claim_scrub_runs',
        'claim_scrub_results',
        'claim_status_history',
        'claim_submissions',
        'payment_batches',
        'payments',
        'payment_lines',
        'payment_adjustments',
        'adjustment_codes',
        'era_records',
        'era_claims',
        'payment_reversals',
        'denials',
        'denial_categories',
        'denial_rules',
        'denial_history',
        'denial_appeals',
        'denial_followups',
        'denial_recoveries',
        'denial_analysis',
        'ar_accounts',
        'ar_followups',
        'ar_history',
        'ar_priority_analysis',
        'financial_alerts',
        'revenue_leakage_alerts',
        'activity_logs',
        'login_attempts',
        'organization_settings',
        'system_notifications',
        'notification_reads',
        'password_change_logs'
    ];

    $tableCheck = $pdo->prepare(
        "SELECT COUNT(*)
         FROM information_schema.tables
         WHERE table_schema = DATABASE()
         AND table_name = ?"
    );

    foreach ($tables as $table) {

        $tableCheck->execute([$table]);

        testResult(
            "Table: $table",
            (int) $tableCheck->fetchColumn() === 1
        );
    }

    echo "\n--- DEMO DATA VERIFICATION ---\n\n";

    $tests = [

        [
            'Demo patients',
            "SELECT COUNT(*) FROM patients
             WHERE organization_id = 1
             AND patient_number LIKE 'TEST26-%'",
            50
        ],

        [
            'Demo insurance policies',
            "SELECT COUNT(*)
             FROM patient_insurances i
             JOIN patients p
               ON p.id = i.patient_id
               AND p.organization_id = i.organization_id
             WHERE i.organization_id = 1
             AND p.patient_number LIKE 'TEST26-%'",
            50
        ],

        [
            'Demo charges',
            "SELECT COUNT(*) FROM charges
             WHERE organization_id = 1
             AND charge_number LIKE 'TEST-CHG-%'",
            100
        ],

        [
            'Demo claims',
            "SELECT COUNT(*) FROM claims
             WHERE organization_id = 1
             AND claim_number LIKE 'TEST-CLM-%'",
            100
        ],

        [
            'Demo payments',
            "SELECT COUNT(*) FROM payments
             WHERE organization_id = 1
             AND payment_number LIKE 'TEST-PAY-%'
             AND status = 'posted'",
            70
        ],

        [
            'Demo denials',
            "SELECT COUNT(*) FROM denials
             WHERE organization_id = 1
             AND denial_number LIKE 'TEST-DEN-%'",
            15
        ],

        [
            'Demo AR accounts',
            "SELECT COUNT(*) FROM ar_accounts
             WHERE organization_id = 1
             AND ar_number LIKE 'TEST-AR-%'",
            50
        ],

        [
            'Demo notifications',
            "SELECT COUNT(*) FROM system_notifications
             WHERE organization_id = 1
             AND deduplication_key
                 LIKE 'TEST-AR-NOTIFY-%'",
            15
        ]

    ];

    foreach ($tests as $test) {

        testCount(
            $pdo,
            $test[0],
            $test[1],
            $test[2]
        );
    }

    echo "\n--- CLAIM STATUS VERIFICATION ---\n\n";

    $statuses = [
        'paid' => 45,
        'partially_paid' => 25,
        'denied' => 15,
        'accepted' => 10,
        'ready' => 5
    ];

    foreach ($statuses as $status => $expected) {

        testCount(
            $pdo,
            "Demo claims: $status",
            "SELECT COUNT(*) FROM claims
             WHERE organization_id = 1
             AND claim_number LIKE 'TEST-CLM-%'
             AND status = '$status'",
            $expected
        );
    }

    echo "\n--- FINANCIAL INTEGRITY ---\n\n";

    testCount(
        $pdo,
        'Incorrect claim balances',
        "SELECT COUNT(*) FROM claims
         WHERE organization_id = 1
         AND status <> 'void'
         AND total_billed <>
             total_paid
             + total_adjustment
             + outstanding_balance",
        0
    );

    testCount(
        $pdo,
        'Negative financial balances',
        "SELECT COUNT(*) FROM claims
         WHERE organization_id = 1
         AND (
             total_paid < 0
             OR total_adjustment < 0
             OR outstanding_balance < 0
         )",
        0
    );

    testCount(
        $pdo,
        'Paid claims with outstanding balance',
        "SELECT COUNT(*) FROM claims
         WHERE organization_id = 1
         AND status = 'paid'
         AND outstanding_balance > 0",
        0
    );

    testCount(
        $pdo,
        'Claim line total mismatch',
        "SELECT COUNT(*)
         FROM claims c
         WHERE c.organization_id = 1
         AND c.total_billed <> (
             SELECT COALESCE(SUM(l.line_total), 0)
             FROM claim_lines l
             WHERE l.claim_id = c.id
             AND l.organization_id = c.organization_id
         )",
        0
    );

    testCount(
        $pdo,
        'Claim payment mismatch',
        "SELECT COUNT(*)
         FROM claims c
         WHERE c.organization_id = 1
         AND c.total_paid <> (
             SELECT COALESCE(SUM(p.payment_amount), 0)
             FROM payments p
             WHERE p.claim_id = c.id
             AND p.organization_id = c.organization_id
             AND p.status = 'posted'
         )",
        0
    );

    testCount(
        $pdo,
        'Overposted payment batches',
        "SELECT COUNT(*) FROM payment_batches
         WHERE organization_id = 1
         AND total_posted > total_received",
        0
    );

    testCount(
        $pdo,
        'Incorrect denial balances',
        "SELECT COUNT(*) FROM denials
         WHERE organization_id = 1
         AND denial_amount <>
             recovered_amount
             + written_off_amount
             + outstanding_amount",
        0
    );

    echo "\n--- SECURITY CONFIGURATION ---\n\n";

    testCount(
        $pdo,
        'System roles',
        "SELECT COUNT(*) FROM roles",
        6
    );

    testCount(
        $pdo,
        'Non-simulation claims',
        "SELECT COUNT(*) FROM claims
         WHERE submission_mode <> 'simulation'",
        0
    );

    testCount(
        $pdo,
        'Non-USA practices',
        "SELECT COUNT(*) FROM practices
         WHERE country <> 'US'
         OR currency <> 'USD'",
        0
    );

    $users = $pdo->query(
        "SELECT id, password FROM users"
    )->fetchAll(PDO::FETCH_ASSOC);

    $invalidPasswords = 0;

    foreach ($users as $user) {

        $info = password_get_info(
            $user['password']
        );

        if (
            empty($info['algo'])
            || $info['algoName'] === 'unknown'
        ) {
            $invalidPasswords++;
        }
    }

    testResult(
        'Recognized password hashes',
        $invalidPasswords === 0,
        "Invalid hashes: $invalidPasswords"
    );

    echo "\n--- APPLICATION FILES ---\n\n";

    $files = [
        'config/database.php',
        'config/session.php',
        'config/auth.php',
        'auth/login.php',
        'auth/login-process.php',
        'auth/logout.php',
        'includes/header.php',
        'includes/sidebar.php',
        'includes/footer.php',
        'dashboards/index.php',
        'modules/practices/index.php',
        'modules/providers/index.php',
        'modules/patients/index.php',
        'modules/insurance/index.php',
        'modules/eligibility/index.php',
        'modules/coding/index.php',
        'modules/charges/index.php',
        'modules/claims/index.php',
        'modules/payments/index.php',
        'modules/denials/index.php',
        'modules/ar/index.php',
        'modules/analytics/index.php',
        'modules/assistant/index.php',
        'modules/employees/index.php',
        'modules/audit/index.php',
        'modules/settings/index.php',
        'modules/notifications/index.php',
        'assets/css/dashboard.css',
        'assets/css/layout.css',
        'assets/css/executive.css',
        'assets/js/dashboard.js'
    ];

    foreach ($files as $file) {

        testResult(
            "File: $file",
            is_file(__DIR__ . '/../' . $file)
        );
    }

    echo "\n--- FINANCIAL SUMMARY ---\n\n";

    $summary = $pdo->query(
        "SELECT
            COALESCE(SUM(total_billed), 0) AS billed,
            COALESCE(SUM(total_paid), 0) AS collected,
            COALESCE(SUM(total_adjustment), 0)
                AS adjustments,
            COALESCE(SUM(outstanding_balance), 0)
                AS outstanding
         FROM claims
         WHERE organization_id = 1
         AND status IN (
            'submitted',
            'accepted',
            'rejected',
            'denied',
            'partially_paid',
            'paid'
         )"
    )->fetch(PDO::FETCH_ASSOC);

    foreach ($summary as $key => $value) {

        echo ucfirst($key)
            . ": USD "
            . number_format((float) $value, 2)
            . PHP_EOL;
    }

} catch (Throwable $e) {

    testResult(
        'System test execution',
        false,
        $e->getMessage()
    );
}

$total = $passed + $failed;

$percentage = $total > 0
    ? round(($passed / $total) * 100, 2)
    : 0;

echo "\n========================================\n";
echo " FINAL SYSTEM TEST REPORT\n";
echo "========================================\n";

echo "Total tests: $total\n";
echo "Passed: $passed\n";
echo "Failed: $failed\n";
echo "Pass rate: $percentage%\n";

if ($failed === 0) {

    echo "\nSTATUS: AUTOMATED CHECKS PASSED\n";
    echo "Manual functional testing still required.\n";

} else {

    echo "\nSTATUS: REVIEW FAILED CHECKS\n";
    echo "Resolve issues before deployment.\n";
}

echo "\nNo database records modified.\n";

exit($failed === 0 ? 0 : 1);