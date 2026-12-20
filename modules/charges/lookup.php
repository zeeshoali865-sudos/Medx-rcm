<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/charge-functions.php';

requirePermission('charges.manage');

header('Content-Type: application/json');
header('Cache-Control: no-store');

try {

    $patientId = filter_var(
        $_GET['patient_id'] ?? 0,
        FILTER_VALIDATE_INT
    ) ?: 0;

    $date = is_string($_GET['service_date'] ?? null)
        ? $_GET['service_date'] : '';

    $patient = getPatient($patientId);

    if (
        !$patient ||
        $patient['status'] !== 'active' ||
        !canAccessPractice((int)$patient['practice_id'])
    ) {
        http_response_code(404);

        echo json_encode([
            'error' => 'Patient unavailable.'
        ]);

        exit;
    }

    $org = $patient['organization_id'];
    $practice = $patient['practice_id'];

    $stmt = $pdo->prepare("
        SELECT
            id,
            first_name,
            last_name,
            credentials,
            npi
        FROM providers
        WHERE organization_id = ?
          AND practice_id = ?
          AND status = 'active'
        ORDER BY last_name, first_name
    ");

    $stmt->execute([$org, $practice]);

    $providers = $stmt->fetchAll();

    $stmt = $pdo->prepare("
        SELECT
            i.id,
            i.member_id,
            i.insurance_priority,
            i.eligibility_status,
            i.effective_date,
            i.termination_date,
            p.payer_name

        FROM patient_insurances i

        INNER JOIN payers p
            ON p.id = i.payer_id
            AND p.organization_id = i.organization_id

        WHERE i.organization_id = ?
          AND i.practice_id = ?
          AND i.patient_id = ?
          AND i.status = 'active'
          AND p.status = 'active'

        ORDER BY FIELD(
            i.insurance_priority,
            'primary',
            'secondary',
            'tertiary'
        )
    ");

    $stmt->execute([
        $org,
        $practice,
        $patientId
    ]);

    $insurances = $stmt->fetchAll();

    $fees = [];

    if (validPatientDate($date)) {

        $stmt = $pdo->prepare("
            SELECT
                procedure_code_id,
                standard_fee
            FROM fee_schedules
            WHERE organization_id = ?
              AND practice_id = ?
              AND status = 'active'
              AND effective_date <= ?
              AND (
                  termination_date IS NULL
                  OR termination_date >= ?
              )
            ORDER BY effective_date DESC, id DESC
        ");

        $stmt->execute([
            $org,
            $practice,
            $date,
            $date
        ]);

        foreach ($stmt->fetchAll() as $row) {

            $id = $row['procedure_code_id'];

            if (!isset($fees[$id])) {

                $fees[$id] =
                    $row['standard_fee'];
            }
        }
    }

    echo json_encode([
        'practice_name' => $patient['practice_name'],
        'providers' => $providers,
        'insurances' => $insurances,
        'fees' => (object)$fees
    ], JSON_THROW_ON_ERROR);

} catch (Throwable $exception) {

    error_log($exception->getMessage());

    http_response_code(500);

    echo json_encode([
        'error' => 'Unable to load billing information.'
    ]);
}