<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once __DIR__ . '/../config/database.php';

function seedInsert(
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

    $placeholders = implode(
        ', ',
        array_fill(0, count($data), '?')
    );

    $stmt = $pdo->prepare(
        "INSERT INTO `$table`
        ($columns) VALUES ($placeholders)"
    );

    $stmt->execute(array_values($data));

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
            'Incorrect database.'
        );
    }

    $organizationId = 1;
    $practiceId = 1;
    $adminId = 1;

    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        "SELECT id FROM practices
         WHERE id = ?
         AND organization_id = ?
         AND status = 'active'
         FOR UPDATE"
    );

    $stmt->execute([
        $practiceId,
        $organizationId
    ]);

    if (!$stmt->fetchColumn()) {

        throw new RuntimeException(
            'Demo practice not found.'
        );
    }

    $stmt = $pdo->prepare(
        "SELECT id FROM patients
         WHERE organization_id = ?
         AND patient_number LIKE 'TEST26-%'
         LIMIT 1"
    );

    $stmt->execute([$organizationId]);

    if ($stmt->fetchColumn()) {

        throw new RuntimeException(
            'Demo dataset already exists.'
        );
    }

    $stmt = $pdo->prepare(
        "SELECT id FROM payers
         WHERE organization_id = ?
         AND status = 'active'
         ORDER BY id"
    );

    $stmt->execute([$organizationId]);

    $payers = $stmt->fetchAll(
        PDO::FETCH_COLUMN
    );

    if (!$payers) {

        throw new RuntimeException(
            'No active payers found.'
        );
    }

    $maleNames = [
        'Noah', 'Liam', 'Oliver',
        'James', 'Benjamin', 'Lucas',
        'Henry', 'Alexander', 'Daniel',
        'William'
    ];

    $femaleNames = [
        'Emma', 'Olivia', 'Sophia',
        'Charlotte', 'Amelia', 'Isabella',
        'Mia', 'Evelyn', 'Abigail',
        'Emily'
    ];

    $lastNames = [
        'Smith', 'Johnson', 'Williams',
        'Brown', 'Jones', 'Miller',
        'Davis', 'Wilson', 'Taylor',
        'Anderson', 'Thomas', 'Moore',
        'Martin', 'Jackson', 'White'
    ];

    $today = new DateTimeImmutable(
        'today',
        new DateTimeZone('America/New_York')
    );

    $effectiveDate = $today
        ->modify('-1 year')
        ->format('Y-m-d');

    $terminationDate = $today
        ->modify('+1 year')
        ->format('Y-m-d');

    $serviceDate = $today->format('Y-m-d');

    echo "====================================\n";
    echo " MEDX SOFT - AUTOMATIC DEMO SEEDER\n";
    echo "====================================\n\n";

    for ($i = 1; $i <= 50; $i++) {

        $serial = str_pad(
            (string) $i,
            4,
            '0',
            STR_PAD_LEFT
        );

        $gender = $i % 2 === 0
            ? 'female'
            : 'male';

        $names = $gender === 'female'
            ? $femaleNames
            : $maleNames;

        $firstName = $names[
            array_rand($names)
        ];

        $lastName = $lastNames[
            array_rand($lastNames)
        ];

        $dob = sprintf(
            '%04d-%02d-%02d',
            random_int(1950, 2005),
            random_int(1, 12),
            random_int(1, 28)
        );

        $patientId = seedInsert(
            $pdo,
            'patients',
            [
                'organization_id' => $organizationId,
                'practice_id' => $practiceId,
                'patient_number' => 'TEST26-' . $serial,
                'first_name' => $firstName,
                'middle_name' => null,
                'last_name' => $lastName,
                'date_of_birth' => $dob,
                'gender' => $gender,
                'phone' => sprintf(
                    '212-555-%04d',
                    100 + $i
                ),
                'email' => 'demo' . $serial . '@example.com',
                'address' => (500 + $i) . ' Demo Avenue',
                'city' => 'New York',
                'state' => 'NY',
                'zip_code' => '10001',
                'country' => 'US',
                'status' => 'active'
            ]
        );

        $payerId = (int) $payers[
            ($i - 1) % count($payers)
        ];

        $insuranceId = seedInsert(
            $pdo,
            'patient_insurances',
            [
                'organization_id' => $organizationId,
                'practice_id' => $practiceId,
                'patient_id' => $patientId,
                'payer_id' => $payerId,
                'insurance_priority' => 'primary',
                'plan_name' => 'Demo Health Plan',
                'member_id' => 'TEST-MEM-' . $serial,
                'group_number' => 'TEST-GRP-001',
                'subscriber_first_name' => $firstName,
                'subscriber_last_name' => $lastName,
                'subscriber_dob' => $dob,
                'relationship' => 'self',
                'effective_date' => $effectiveDate,
                'termination_date' => $terminationDate,
                'copay' => 25.00,
                'deductible' => 500.00,
                'coinsurance' => 20.00,
                'eligibility_status' => 'active',
                'eligibility_checked_at' => gmdate(
                    'Y-m-d H:i:s'
                ),
                'status' => 'active'
            ]
        );

        seedInsert(
            $pdo,
            'eligibility_checks',
            [
                'organization_id' => $organizationId,
                'practice_id' => $practiceId,
                'insurance_id' => $insuranceId,
                'checked_by' => $adminId,
                'service_date' => $serviceDate,
                'verification_mode' => 'simulation',
                'result' => 'active',
                'response_message' =>
                    'Synthetic eligibility result. '
                    . 'Integration testing only.'
            ]
        );

        echo "[OK] Patient $serial - "
            . "$firstName $lastName\n";
    }

    seedInsert(
        $pdo,
        'activity_logs',
        [
            'organization_id' => $organizationId,
            'user_id' => $adminId,
            'action' => 'demo_data_generated',
            'module' => 'testing',
            'description' =>
                '50 synthetic patients, insurance '
                . 'policies and eligibility records created.',
            'ip_address' => '127.0.0.1'
        ]
    );

    $pdo->commit();

    echo "\n====================================\n";
    echo " DEMO DATA GENERATED SUCCESSFULLY\n";
    echo "====================================\n\n";

    echo "Patients created:       50\n";
    echo "Insurance policies:     50\n";
    echo "Eligibility checks:     50\n";
    echo "Existing records:       Preserved\n";
    echo "Environment:            Simulation\n";

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    echo "\n[ERROR] " . $e->getMessage() . "\n";
    echo "Transaction rolled back.\n";

    exit(1);
}