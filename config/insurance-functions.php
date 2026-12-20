<?php

declare(strict_types=1);

require_once __DIR__ . '/patient-functions.php';

function insuranceDefaults(): array
{
    return [
        'payer_id' => '',
        'insurance_priority' => 'primary',
        'plan_name' => '',
        'member_id' => '',
        'group_number' => '',
        'subscriber_first_name' => '',
        'subscriber_last_name' => '',
        'subscriber_dob' => '',
        'relationship' => 'self',
        'effective_date' => '',
        'termination_date' => '',
        'copay' => '0.00',
        'deductible' => '0.00',
        'coinsurance' => '0.00',
        'status' => 'active'
    ];
}

function insurancePayers(): array
{
    global $pdo;

    $user = requireLogin();

    $stmt = $pdo->prepare("
        SELECT *
        FROM payers
        WHERE organization_id = ?
          AND status = 'active'
        ORDER BY payer_name
    ");

    $stmt->execute([
        $user['organization_id']
    ]);

    return $stmt->fetchAll();
}

function getInsurance(int $id): ?array
{
    global $pdo;

    [$scope, $params] = patientScope('i');

    $stmt = $pdo->prepare("
        SELECT
            i.*,
            p.first_name,
            p.last_name,
            p.patient_number,
            py.payer_name,
            py.payer_code,
            py.status AS payer_status,
            p.status AS patient_status,
            pr.status AS practice_status

        FROM patient_insurances i

        INNER JOIN patients p
            ON p.id = i.patient_id
            AND p.organization_id = i.organization_id
            AND p.practice_id = i.practice_id

        INNER JOIN payers py
            ON py.id = i.payer_id
            AND py.organization_id = i.organization_id

        INNER JOIN practices pr
            ON pr.id = i.practice_id
            AND pr.organization_id = i.organization_id

        WHERE $scope
          AND i.id = ?

        LIMIT 1
    ");

    $stmt->execute(
        array_merge($params, [$id])
    );

    return $stmt->fetch() ?: null;
}

function validateInsurance(
    array $input,
    array $patient
): array
{
    global $pdo;

    $data = insuranceDefaults();
    $errors = [];

    foreach ($data as $key => $value) {

        $raw = $input[$key] ?? '';

        if (!is_string($raw)) {
            $errors[] = 'Invalid form value.';
            continue;
        }

        $data[$key] = trim($raw);
    }

    if (!canAccessPractice(
        (int) $patient['practice_id']
    )) {
        $errors[] = 'Practice access denied.';
    }

    $payerId = filter_var(
        $data['payer_id'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    $stmt = $pdo->prepare("
        SELECT id
        FROM payers
        WHERE id = ?
          AND organization_id = ?
          AND status = 'active'
    ");

    $stmt->execute([
        $payerId ?: 0,
        $patient['organization_id']
    ]);

    if (!$stmt->fetchColumn()) {
        $errors[] = 'Select a valid active payer.';
    }

    if (!in_array(
        $data['insurance_priority'],
        ['primary', 'secondary', 'tertiary'],
        true
    )) {
        $errors[] = 'Invalid insurance priority.';
    }

    if (!in_array(
        $data['relationship'],
        ['self', 'spouse', 'child', 'other'],
        true
    )) {
        $errors[] = 'Invalid subscriber relationship.';
    }

    if ($data['relationship'] === 'self') {

        $data['subscriber_first_name'] =
            $patient['first_name'];

        $data['subscriber_last_name'] =
            $patient['last_name'];

        $data['subscriber_dob'] =
            $patient['date_of_birth'];
    }

    $required = [
        'member_id',
        'subscriber_first_name',
        'subscriber_last_name',
        'subscriber_dob',
        'effective_date'
    ];

    foreach ($required as $key) {

        if ($data[$key] === '') {

            $errors[] = ucfirst(
                str_replace('_', ' ', $key)
            ) . ' is required.';
        }
    }

    $limits = [
        'plan_name' => 150,
        'member_id' => 100,
        'group_number' => 100,
        'subscriber_first_name' => 100,
        'subscriber_last_name' => 100
    ];

    foreach ($limits as $key => $limit) {

        if (mb_strlen($data[$key]) > $limit) {

            $errors[] = ucfirst(
                str_replace('_', ' ', $key)
            ) . ' is too long.';
        }
    }

    $today = (new DateTimeImmutable(
        'today',
        new DateTimeZone('America/New_York')
    ))->format('Y-m-d');

    if (
        !validPatientDate($data['subscriber_dob']) ||
        $data['subscriber_dob'] > $today ||
        $data['subscriber_dob'] < '1900-01-01'
    ) {
        $errors[] = 'Invalid subscriber date of birth.';
    }

    if (!validPatientDate($data['effective_date'])) {
        $errors[] = 'Invalid effective date.';
    }

    if ($data['termination_date'] !== '') {

        if (
            !validPatientDate($data['termination_date']) ||
            $data['termination_date'] <
                $data['effective_date']
        ) {
            $errors[] = 'Invalid termination date.';
        }
    }

    foreach (
        ['copay', 'deductible', 'coinsurance']
        as $field
    ) {

        $max = $field === 'coinsurance'
            ? 100 : 99999999.99;

        if (
            !preg_match(
                '/^\d{1,8}(\.\d{1,2})?$/',
                $data[$field]
            ) ||
            (float) $data[$field] > $max
        ) {
            $errors[] = 'Invalid ' . $field . '.';
        }
    }

    if (!in_array(
        $data['status'],
        ['active', 'inactive'],
        true
    )) {
        $errors[] = 'Invalid policy status.';
    }

    return [$data, $errors];
}

function insuranceConflict(
    array $data,
    array $patient,
    int $excludeId = 0
): bool
{
    global $pdo;

    if ($data['status'] !== 'active') {
        return false;
    }

    $stmt = $pdo->prepare("
        SELECT id
        FROM patient_insurances
        WHERE organization_id = ?
          AND practice_id = ?
          AND patient_id = ?
          AND insurance_priority = ?
          AND status = 'active'
          AND id <> ?
          AND effective_date <= ?
          AND (
              termination_date IS NULL
              OR termination_date >= ?
          )
        LIMIT 1
    ");

    $stmt->execute([
        $patient['organization_id'],
        $patient['practice_id'],
        $patient['id'],
        $data['insurance_priority'],
        $excludeId,
        $data['termination_date'] ?: '9999-12-31',
        $data['effective_date']
    ]);

    return (bool) $stmt->fetchColumn();
}

function insuranceAudit(
    string $action,
    int $id,
    string $module = 'insurance'
): void
{
    global $pdo;

    $user = requireLogin();

    $stmt = $pdo->prepare("
        INSERT INTO activity_logs (
            organization_id,
            user_id,
            action,
            module,
            record_id,
            description,
            ip_address
        )
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $user['organization_id'],
        $user['id'],
        $action,
        $module,
        $id,
        'Insurance workflow activity.',
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}

function insuranceLabel(string $value): string
{
    return ucwords(str_replace('_', ' ', $value));
}