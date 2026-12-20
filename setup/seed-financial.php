<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once __DIR__ . '/../config/database.php';

function demoQuery(
    PDO $pdo,
    string $sql,
    array $params = []
): PDOStatement {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function demoInsert(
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

    demoQuery(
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
            'Incorrect database.'
        );
    }

    $org = 1;
    $practice = 1;
    $admin = 1;

    $pdo->beginTransaction();

    $lockedPractice = demoQuery(
        $pdo,
        "SELECT id FROM practices
         WHERE organization_id = ?
         AND id = ?
         AND status = 'active'
         FOR UPDATE",
        [$org, $practice]
    )->fetchColumn();

    if (!$lockedPractice) {
        throw new RuntimeException(
            'Active practice not found.'
        );
    }

    $existing = demoQuery(
        $pdo,
        "SELECT COUNT(*) FROM charges
         WHERE organization_id = ?
         AND charge_number LIKE 'TEST-CHG-%'",
        [$org]
    )->fetchColumn();

    if ((int) $existing > 0) {
        throw new RuntimeException(
            'Financial demo dataset already exists.'
        );
    }

    $patients = demoQuery(
        $pdo,
        "SELECT p.id AS patient_id,
                i.id AS insurance_id,
                i.effective_date,
                i.termination_date
         FROM patients p
         INNER JOIN patient_insurances i
            ON i.patient_id = p.id
            AND i.organization_id = p.organization_id
            AND i.practice_id = p.practice_id
         WHERE p.organization_id = ?
         AND p.practice_id = ?
         AND p.patient_number LIKE 'TEST26-%'
         AND p.status = 'active'
         AND i.status = 'active'
         AND i.insurance_priority = 'primary'
         ORDER BY p.id",
        [$org, $practice]
    )->fetchAll(PDO::FETCH_ASSOC);

    if (count($patients) !== 50) {
        throw new RuntimeException(
            'Exactly 50 demo patient policies required.'
        );
    }

    $provider = demoQuery(
        $pdo,
        "SELECT id FROM providers
         WHERE organization_id = ?
         AND practice_id = ?
         AND status = 'active'
         ORDER BY id LIMIT 1",
        [$org, $practice]
    )->fetchColumn();

    if (!$provider) {
        throw new RuntimeException(
            'Active provider not found.'
        );
    }

    $diagnosis = demoQuery(
        $pdo,
        "SELECT * FROM medical_codes
         WHERE organization_id = ?
         AND code_type = 'icd10'
         AND code = 'I10'
         AND status = 'active'
         LIMIT 1",
        [$org]
    )->fetch(PDO::FETCH_ASSOC);

    $procedures = demoQuery(
        $pdo,
        "SELECT * FROM medical_codes
         WHERE organization_id = ?
         AND code_type = 'cpt'
         AND code IN ('99213', '99214')
         AND status = 'active'
         ORDER BY code",
        [$org]
    )->fetchAll(PDO::FETCH_ASSOC);

    if (!$diagnosis || count($procedures) !== 2) {
        throw new RuntimeException(
            'Required medical codes not found.'
        );
    }

    $today = new DateTimeImmutable(
        'today',
        new DateTimeZone('America/New_York')
    );

    $counter = 0;
    $totalBilled = 0;

    echo "====================================\n";
    echo " MEDX SOFT - FINANCIAL DEMO SEEDER\n";
    echo "====================================\n\n";

    foreach ($patients as $patient) {

        for ($visit = 0; $visit < 2; $visit++) {

            $counter++;

            $serial = str_pad(
                (string) $counter,
                5,
                '0',
                STR_PAD_LEFT
            );

            $procedure = $procedures[$visit];

            $amount = $procedure['code'] === '99213'
                ? 150.00
                : 220.00;

            $serviceDate = $today
                ->modify(
                    '-' . (($counter % 90) + 1) . ' days'
                )
                ->format('Y-m-d');

            if (
                $serviceDate < $patient['effective_date']
                || (
                    !empty($patient['termination_date'])
                    && $serviceDate > $patient['termination_date']
                )
            ) {
                throw new RuntimeException(
                    'Service date outside policy coverage.'
                );
            }

            $chargeId = demoInsert(
                $pdo,
                'charges',
                [
                    'organization_id' => $org,
                    'practice_id' => $practice,
                    'patient_id' => $patient['patient_id'],
                    'provider_id' => $provider,
                    'insurance_id' => $patient['insurance_id'],
                    'charge_number' => 'TEST-CHG-' . $serial,
                    'service_date' => $serviceDate,
                    'place_of_service' => '11',
                    'billing_type' => 'insurance',
                    'total_amount' => $amount,
                    'currency' => 'USD',
                    'notes' => 'Synthetic synthetic test charge.',
                    'status' => 'claimed',
                    'created_by' => $admin
                ]
            );

            demoInsert(
                $pdo,
                'charge_diagnoses',
                [
                    'organization_id' => $org,
                    'charge_id' => $chargeId,
                    'diagnosis_code_id' => $diagnosis['id'],
                    'diagnosis_position' => 1,
                    'code_snapshot' => $diagnosis['code'],
                    'description_snapshot' =>
                        $diagnosis['description']
                ]
            );

            $chargeLineId = demoInsert(
                $pdo,
                'charge_lines',
                [
                    'organization_id' => $org,
                    'charge_id' => $chargeId,
                    'procedure_code_id' => $procedure['id'],
                    'line_number' => 1,
                    'code_snapshot' => $procedure['code'],
                    'description_snapshot' =>
                        $procedure['description'],
                    'units' => 1,
                    'unit_charge' => $amount,
                    'line_total' => $amount
                ]
            );

            demoInsert(
                $pdo,
                'charge_line_diagnoses',
                [
                    'organization_id' => $org,
                    'charge_id' => $chargeId,
                    'charge_line_id' => $chargeLineId,
                    'diagnosis_position' => 1
                ]
            );

            $claimId = demoInsert(
                $pdo,
                'claims',
                [
                    'organization_id' => $org,
                    'practice_id' => $practice,
                    'charge_id' => $chargeId,
                    'patient_id' => $patient['patient_id'],
                    'provider_id' => $provider,
                    'insurance_id' => $patient['insurance_id'],
                    'claim_number' => 'TEST-CLM-' . $serial,
                    'claim_type' => 'professional',
                    'service_date' => $serviceDate,
                    'place_of_service' => '11',
                    'total_billed' => $amount,
                    'total_paid' => 0,
                    'total_adjustment' => 0,
                    'patient_responsibility' => 0,
                    'outstanding_balance' => $amount,
                    'currency' => 'USD',
                    'readiness_score' => 0,
                    'risk_level' => 'high',
                    'status' => 'draft',
                    'submission_mode' => 'simulation',
                    'created_by' => $admin
                ]
            );

            demoInsert(
                $pdo,
                'claim_diagnoses',
                [
                    'organization_id' => $org,
                    'claim_id' => $claimId,
                    'diagnosis_code_id' => $diagnosis['id'],
                    'diagnosis_position' => 1,
                    'code_snapshot' => $diagnosis['code'],
                    'description_snapshot' =>
                        $diagnosis['description']
                ]
            );

            $claimLineId = demoInsert(
                $pdo,
                'claim_lines',
                [
                    'organization_id' => $org,
                    'claim_id' => $claimId,
                    'procedure_code_id' => $procedure['id'],
                    'line_number' => 1,
                    'code_snapshot' => $procedure['code'],
                    'description_snapshot' =>
                        $procedure['description'],
                    'units' => 1,
                    'unit_charge' => $amount,
                    'line_total' => $amount,
                    'paid_amount' => 0,
                    'adjustment_amount' => 0
                ]
            );

            demoInsert(
                $pdo,
                'claim_line_diagnoses',
                [
                    'organization_id' => $org,
                    'claim_id' => $claimId,
                    'claim_line_id' => $claimLineId,
                    'diagnosis_position' => 1
                ]
            );

            demoInsert(
                $pdo,
                'claim_status_history',
                [
                    'organization_id' => $org,
                    'claim_id' => $claimId,
                    'previous_status' => null,
                    'new_status' => 'draft',
                    'action' => 'demo_generated',
                    'remarks' => 'Synthetic testing claim.',
                    'changed_by' => $admin
                ]
            );

            demoInsert(
                $pdo,
                'eligibility_checks',
                [
                    'organization_id' => $org,
                    'practice_id' => $practice,
                    'insurance_id' => $patient['insurance_id'],
                    'checked_by' => $admin,
                    'service_date' => $serviceDate,
                    'verification_mode' => 'simulation',
                    'result' => 'active',
                    'response_message' =>
                        'Synthetic coverage for testing.'
                ]
            );

            $totalBilled += $amount;

            echo "[OK] TEST-CLM-$serial | USD "
                . number_format($amount, 2)
                . "\n";
        }
    }

    demoInsert(
        $pdo,
        'activity_logs',
        [
            'organization_id' => $org,
            'user_id' => $admin,
            'action' => 'demo_financial_generated',
            'module' => 'testing',
            'description' =>
                '100 synthetic charges and draft claims created.',
            'ip_address' => '127.0.0.1'
        ]
    );

    $pdo->commit();

    echo "\n====================================\n";
    echo " FINANCIAL DEMO DATA GENERATED\n";
    echo "====================================\n";

    echo "Charges created: $counter\n";
    echo "Claims created: $counter\n";

    echo "Draft claim value: USD "
        . number_format($totalBilled, 2)
        . "\n";

    echo "Existing records preserved.\n";
    echo "Simulation only.\n";

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    echo "\n[ERROR] " . $e->getMessage() . "\n";
    echo "Transaction rolled back.\n";

    exit(1);
}