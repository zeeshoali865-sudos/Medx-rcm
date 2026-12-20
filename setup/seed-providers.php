<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once __DIR__ . '/../config/database.php';

function generateDemoNpi(int $number): string
{
    $base = '19999' . str_pad(
        (string) $number,
        4,
        '0',
        STR_PAD_LEFT
    );

    $digits = '80840' . $base;
    $sum = 0;
    $double = true;

    for ($i = strlen($digits) - 1; $i >= 0; $i--) {

        $digit = (int) $digits[$i];

        if ($double) {
            $digit *= 2;

            if ($digit > 9) {
                $digit -= 9;
            }
        }

        $sum += $digit;
        $double = !$double;
    }

    return $base . ((10 - ($sum % 10)) % 10);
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
    $practice = 1;
    $admin = 1;

    $pdo->beginTransaction();

    $check = $pdo->prepare(
        "SELECT id FROM practices
         WHERE organization_id = ?
         AND id = ?
         AND status = 'active'
         FOR UPDATE"
    );

    $check->execute([$org, $practice]);

    if (!$check->fetchColumn()) {
        throw new RuntimeException(
            'Active practice not found.'
        );
    }

    $duplicate = $pdo->prepare(
        "SELECT COUNT(*) FROM providers
         WHERE organization_id = ?
         AND email LIKE 'test-provider-%@example.com'"
    );

    $duplicate->execute([$org]);

    if ((int) $duplicate->fetchColumn() > 0) {
        throw new RuntimeException(
            'Demo providers already exist.'
        );
    }

    $providers = [

        [
            'Robert', 'Johnson', 'MD',
            'Internal Medicine',
            '207R00000X', 'physician'
        ],

        [
            'Sarah', 'Thompson', 'MD',
            'Cardiology',
            '207RC0000X', 'physician'
        ],

        [
            'David', 'Miller', 'MD',
            'Neurology',
            '2084N0400X', 'physician'
        ],

        [
            'Jennifer', 'Davis', 'MD',
            'Pediatrics',
            '208000000X', 'physician'
        ],

        [
            'Michael', 'Brown', 'DO',
            'Family Medicine',
            '207Q00000X', 'physician'
        ],

        [
            'Elizabeth', 'Wilson', 'MD',
            'Dermatology',
            '207N00000X', 'physician'
        ],

        [
            'Christopher', 'Taylor', 'MD',
            'Orthopedics',
            '207X00000X', 'physician'
        ],

        [
            'Amanda', 'Anderson', 'MD',
            'Psychiatry',
            '2084P0800X', 'physician'
        ],

        [
            'Jessica', 'Martin', 'NP',
            'Family Medicine',
            '363LF0000X', 'nurse_practitioner'
        ],

        [
            'Daniel', 'Thomas', 'PA-C',
            'Emergency Medicine',
            '363A00000X', 'physician_assistant'
        ]

    ];

    $stmt = $pdo->prepare(
        "INSERT INTO providers (
            organization_id,
            practice_id,
            first_name,
            last_name,
            credentials,
            npi,
            taxonomy_code,
            specialty,
            provider_type,
            email,
            phone,
            status
        ) VALUES (
            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
        )"
    );

    echo "====================================\n";
    echo " MEDX SOFT - DEMO PROVIDERS\n";
    echo "====================================\n\n";

    $count = 0;

    foreach ($providers as $index => $provider) {

        $number = $index + 1;

        $npi = generateDemoNpi($number);

        $email = sprintf(
            'test-provider-%02d@example.com',
            $number
        );

        $phone = sprintf(
            '212-555-%04d',
            160 + $number
        );

        $stmt->execute([
            $org,
            $practice,
            $provider[0],
            $provider[1],
            $provider[2],
            $npi,
            $provider[4],
            $provider[3],
            $provider[5],
            $email,
            $phone,
            'active'
        ]);

        $count++;

        echo "[OK] "
            . $provider[0] . " "
            . $provider[1] . ", "
            . $provider[2] . " | "
            . $provider[3] . "\n";
    }

    $audit = $pdo->prepare(
        "INSERT INTO activity_logs (
            organization_id,
            user_id,
            action,
            module,
            description,
            ip_address
        ) VALUES (?, ?, ?, ?, ?, ?)"
    );

    $audit->execute([
        $org,
        $admin,
        'demo_providers_generated',
        'providers',
        '10 synthetic test providers created.',
        '127.0.0.1'
    ]);

    $pdo->commit();

    echo "\n====================================\n";
    echo " PROVIDERS SUCCESSFULLY GENERATED\n";
    echo "====================================\n";

    echo "New providers: $count\n";
    echo "Existing providers preserved.\n";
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