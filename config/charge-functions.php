<?php

declare(strict_types=1);

require_once __DIR__ . '/coding-functions.php';

function chargeMoney($amount): string
{
    return '$' . number_format((float)$amount, 2);
}

function chargeNumber(): string
{
    return 'CHG-' . strtoupper(bin2hex(random_bytes(8)));
}

function chargeStatuses(): array
{
    return [
        'draft' => 'Draft',
        'needs_review' => 'Needs Review',
        'ready' => 'Ready for Claim',
        'claimed' => 'Claim Generated',
        'void' => 'Void'
    ];
}

function placeOfServices(): array
{
    return [
        '02' => 'Telehealth - Other Location',
        '10' => 'Telehealth - Patient Home',
        '11' => 'Office',
        '12' => 'Home',
        '19' => 'Off Campus Outpatient Hospital',
        '20' => 'Urgent Care Facility',
        '21' => 'Inpatient Hospital',
        '22' => 'On Campus Outpatient Hospital',
        '23' => 'Emergency Room',
        '24' => 'Ambulatory Surgical Center',
        '31' => 'Skilled Nursing Facility',
        '81' => 'Independent Laboratory'
    ];
}

function chargePatients(): array
{
    global $pdo;

    [$scope, $params] = patientScope('p');

    $stmt = $pdo->prepare("
        SELECT
            p.id,
            p.practice_id,
            p.patient_number,
            p.first_name,
            p.last_name,
            pr.practice_name
        FROM patients p
        INNER JOIN practices pr
            ON pr.id = p.practice_id
            AND pr.organization_id = p.organization_id
        WHERE $scope
          AND p.status = 'active'
          AND pr.status = 'active'
        ORDER BY p.last_name, p.first_name
    ");

    $stmt->execute($params);

    return $stmt->fetchAll();
}

function chargeCodes(): array
{
    global $pdo;

    $user = requireLogin();

    $stmt = $pdo->prepare("
        SELECT *
        FROM medical_codes
        WHERE organization_id = ?
          AND status = 'active'
        ORDER BY code
    ");

    $stmt->execute([$user['organization_id']]);

    $result = [
        'diagnoses' => [],
        'procedures' => [],
        'modifiers' => []
    ];

    foreach ($stmt->fetchAll() as $code) {

        if ($code['code_type'] === 'icd10') {
            $result['diagnoses'][] = $code;

        } elseif ($code['code_type'] === 'modifier') {
            $result['modifiers'][] = $code;

        } elseif (in_array(
            $code['code_type'],
            ['cpt', 'hcpcs'],
            true
        )) {
            $result['procedures'][] = $code;
        }
    }

    return $result;
}

function getCharge(int $id): ?array
{
    global $pdo;

    [$scope, $params] = patientScope('c');

    $stmt = $pdo->prepare("
        SELECT
            c.*,
            p.first_name,
            p.last_name,
            p.patient_number,
            pr.practice_name,
            CONCAT(
                pv.first_name, ' ', pv.last_name
            ) AS provider_name,
            py.payer_name

        FROM charges c

        INNER JOIN patients p
            ON p.id = c.patient_id
            AND p.organization_id = c.organization_id
            AND p.practice_id = c.practice_id

        INNER JOIN practices pr
            ON pr.id = c.practice_id
            AND pr.organization_id = c.organization_id

        INNER JOIN providers pv
            ON pv.id = c.provider_id
            AND pv.organization_id = c.organization_id
            AND pv.practice_id = c.practice_id

        LEFT JOIN patient_insurances pi
            ON pi.id = c.insurance_id
            AND pi.organization_id = c.organization_id
            AND pi.practice_id = c.practice_id
            AND pi.patient_id = c.patient_id

        LEFT JOIN payers py
            ON py.id = pi.payer_id
            AND py.organization_id = c.organization_id

        WHERE $scope
          AND c.id = ?

        LIMIT 1
    ");

    $params[] = $id;

    $stmt->execute($params);

    return $stmt->fetch() ?: null;
}

function chargeDetails(int $id): array
{
    global $pdo;

    $charge = getCharge($id);

    if (!$charge) {
        return [];
    }

    $result = [
        'charge' => $charge
    ];

    foreach ([
        'charge_diagnoses' => 'diagnoses',
        'charge_lines' => 'lines',
        'charge_validations' => 'validations'
    ] as $table => $key) {

        $order = match ($key) {
            'diagnoses' => 'diagnosis_position',
            'lines' => 'line_number',
            default => 'id'
        };

        $stmt = $pdo->prepare("
            SELECT *
            FROM $table
            WHERE organization_id = ?
              AND charge_id = ?
            ORDER BY $order
        ");

        $stmt->execute([
            $charge['organization_id'],
            $id
        ]);

        $result[$key] = $stmt->fetchAll();
    }

    $stmt = $pdo->prepare("
        SELECT charge_line_id, diagnosis_position
        FROM charge_line_diagnoses
        WHERE organization_id = ?
          AND charge_id = ?
        ORDER BY diagnosis_position
    ");

    $stmt->execute([
        $charge['organization_id'],
        $id
    ]);

    $pointers = [];

    foreach ($stmt->fetchAll() as $row) {

        $pointers[$row['charge_line_id']][] =
            (int)$row['diagnosis_position'];
    }

    foreach ($result['lines'] as &$line) {

        $line['pointers'] =
            $pointers[$line['id']] ?? [];
    }

    unset($line);

    return $result;
}

function chargeAudit(string $action, int $id): void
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
        VALUES (?, ?, ?, 'charges', ?, ?, ?)
    ");

    $stmt->execute([
        $user['organization_id'],
        $user['id'],
        $action,
        $id,
        'Charge entry workflow activity.',
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}

function chargeDecimal($value, int $maxDigits): ?int
{
    if (!is_scalar($value)) {
        return null;
    }

    $value = trim((string)$value);

    if (!preg_match(
        '/^\d{1,' . $maxDigits . '}(\.\d{1,2})?$/',
        $value
    )) {
        return null;
    }

    $parts = explode('.', $value);

    return ((int)$parts[0] * 100)
        + (int)str_pad(
            $parts[1] ?? '',
            2,
            '0'
        );
}

function chargeDecimalString(int $value): string
{
    return intdiv($value, 100)
        . '.'
        . str_pad(
            (string)($value % 100),
            2,
            '0',
            STR_PAD_LEFT
        );
}

function chargeCodeAvailable(
    array $code,
    string $date
): bool
{
    return $code['status'] === 'active'
        && validCodeFormat(
            $code['code_type'],
            $code['code']
        )
        && (
            !$code['effective_date']
            || $date >= $code['effective_date']
        )
        && (
            !$code['termination_date']
            || $date <= $code['termination_date']
        );
}