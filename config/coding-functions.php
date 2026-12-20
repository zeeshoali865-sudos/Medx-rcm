<?php

declare(strict_types=1);

require_once __DIR__ . '/patient-functions.php';

function codingTypes(): array
{
    return [
        'icd10' => 'ICD-10-CM',
        'cpt' => 'CPT',
        'hcpcs' => 'HCPCS Level II',
        'modifier' => 'Modifier'
    ];
}

function validCodeFormat(
    string $type,
    string $code
): bool
{
    $patterns = [

        'icd10' =>
            '/^[A-Z][0-9][A-Z0-9](\.[A-Z0-9]{1,4})?$/',

        'cpt' =>
            '/^(\d{5}|\d{4}[FTU])$/',

        'hcpcs' =>
            '/^[A-Z][0-9]{4}$/',

        'modifier' =>
            '/^[A-Z0-9]{2}$/'

    ];

    return isset($patterns[$type])
        && preg_match(
            $patterns[$type],
            $code
        ) === 1;
}

function getMedicalCode(int $id): ?array
{
    global $pdo;

    $user = requireLogin();

    $stmt = $pdo->prepare("
        SELECT *
        FROM medical_codes
        WHERE id = ?
          AND organization_id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $id,
        $user['organization_id']
    ]);

    return $stmt->fetch() ?: null;
}

function validateMedicalCode(
    string $type,
    string $code,
    string $serviceDate
): array
{
    global $pdo;

    $user = requireLogin();

    $code = strtoupper(trim($code));

    if (!validPatientDate($serviceDate)) {

        return [
            'result' => 'invalid',
            'message' => 'Invalid service date.'
        ];
    }

    if (!validCodeFormat($type, $code)) {

        return [
            'result' => 'invalid',
            'message' => 'Invalid code format for the selected code system.'
        ];
    }

    $stmt = $pdo->prepare("
        SELECT *
        FROM medical_codes
        WHERE organization_id = ?
          AND code_type = ?
          AND code = ?
        LIMIT 1
    ");

    $stmt->execute([
        $user['organization_id'],
        $type,
        $code
    ]);

    $record = $stmt->fetch();

    if (!$record) {

        return [
            'result' => 'warning',
            'message' => 'Code not found in the local demo library. Manual review required.'
        ];
    }

    if ($record['status'] !== 'active') {

        return [
            'result' => 'invalid',
            'message' => 'Code is inactive in the local library.'
        ];
    }

    if (
        $record['effective_date'] &&
        $serviceDate < $record['effective_date']
    ) {

        return [
            'result' => 'invalid',
            'message' => 'Code is not effective for the selected service date.'
        ];
    }

    if (
        $record['termination_date'] &&
        $serviceDate > $record['termination_date']
    ) {

        return [
            'result' => 'invalid',
            'message' => 'Code has expired for the selected service date.'
        ];
    }

    return [
        'result' => 'valid',
        'message' => 'Local format, status and date checks passed. Clinical and payer review still required.'
    ];
}

function codingAudit(
    string $action,
    int $recordId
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
        VALUES (?, ?, ?, 'coding', ?, ?, ?)
    ");

    $stmt->execute([
        $user['organization_id'],
        $user['id'],
        $action,
        $recordId,
        'Medical coding workflow activity.',
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}