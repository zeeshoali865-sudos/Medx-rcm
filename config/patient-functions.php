<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/validation.php';

function patientScope(string $alias = 'p'): array
{
    $user = requireLogin();

    $admin = in_array(
        'admin',
        array_column(getUserRoles(), 'role_slug'),
        true
    );

    return [
        "$alias.organization_id = ?
        AND (
            ? = 1
            OR EXISTS (
                SELECT 1
                FROM practice_assignments pa
                WHERE pa.organization_id =
                      $alias.organization_id
                  AND pa.practice_id =
                      $alias.practice_id
                  AND pa.user_id = ?
            )
        )",

        [
            (int) $user['organization_id'],
            $admin ? 1 : 0,
            (int) $user['id']
        ]
    ];
}

function patientPractices(): array
{
    global $pdo;

    $user = requireLogin();

    $admin = in_array(
        'admin',
        array_column(getUserRoles(), 'role_slug'),
        true
    );

    $stmt = $pdo->prepare("
        SELECT p.id, p.practice_name
        FROM practices p
        WHERE p.organization_id = ?
          AND p.status = 'active'
          AND (
              ? = 1
              OR EXISTS (
                  SELECT 1
                  FROM practice_assignments pa
                  WHERE pa.organization_id =
                        p.organization_id
                    AND pa.practice_id = p.id
                    AND pa.user_id = ?
              )
          )
        ORDER BY p.practice_name
    ");

    $stmt->execute([
        $user['organization_id'],
        $admin ? 1 : 0,
        $user['id']
    ]);

    return $stmt->fetchAll();
}

function getPatient(int $id): ?array
{
    global $pdo;

    [$scope, $params] = patientScope();

    $stmt = $pdo->prepare("
        SELECT p.*, pr.practice_name
        FROM patients p
        INNER JOIN practices pr
            ON pr.id = p.practice_id
            AND pr.organization_id =
                p.organization_id
        WHERE $scope
          AND p.id = ?
        LIMIT 1
    ");

    $stmt->execute(
        array_merge($params, [$id])
    );

    return $stmt->fetch() ?: null;
}

function validPatientDate(string $date): bool
{
    $parsed = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $date
    );

    return $parsed !== false
        && $parsed->format('Y-m-d') === $date;
}

function usDate(?string $date): string
{
    if (!$date || !validPatientDate($date)) {
        return '—';
    }

    return date('m/d/Y', strtotime($date));
}

function patientAge(string $dob): int
{
    $today = new DateTimeImmutable(
        'today',
        new DateTimeZone('America/New_York')
    );

    return (new DateTimeImmutable(
        $dob,
        new DateTimeZone('America/New_York')
    ))->diff($today)->y;
}

function generatePatientNumber(): string
{
    return 'MEDX-' .
        strtoupper(bin2hex(random_bytes(6)));
}

function patientDefaults(): array
{
    return [
        'practice_id' => '',
        'first_name' => '',
        'middle_name' => '',
        'last_name' => '',
        'date_of_birth' => '',
        'gender' => 'unknown',
        'phone' => '',
        'email' => '',
        'address' => '',
        'city' => '',
        'state' => '',
        'zip_code' => '',
        'status' => 'active'
    ];
}

function validatePatient(array $input): array
{
    $data = patientDefaults();
    $errors = [];

    foreach ($data as $key => $value) {

        $raw = $input[$key] ?? '';

        if (!is_string($raw)) {
            $errors[] = 'Invalid form value.';
            continue;
        }

        $data[$key] = trim($raw);
    }

    $limits = [
        'first_name' => 100,
        'middle_name' => 100,
        'last_name' => 100,
        'phone' => 30,
        'email' => 191,
        'address' => 255,
        'city' => 100,
        'state' => 2,
        'zip_code' => 10
    ];

    foreach ($limits as $key => $limit) {

        if (mb_strlen($data[$key]) > $limit) {

            $errors[] = ucfirst(
                str_replace('_', ' ', $key)
            ) . ' is too long.';
        }
    }

    if ($data['first_name'] === '') {
        $errors[] = 'First name is required.';
    }

    if ($data['last_name'] === '') {
        $errors[] = 'Last name is required.';
    }

    $practiceId = filter_var(
        $data['practice_id'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if (
        !$practiceId ||
        !canAccessPractice((int) $practiceId)
    ) {
        $errors[] =
            'Select an authorized active practice.';
    }

    $today = new DateTimeImmutable(
        'today',
        new DateTimeZone('America/New_York')
    );

    if (
        !validPatientDate($data['date_of_birth']) ||
        $data['date_of_birth'] > $today->format('Y-m-d') ||
        $data['date_of_birth'] < '1900-01-01'
    ) {
        $errors[] = 'Enter a valid date of birth.';
    }

    if (!in_array(
        $data['gender'],
        ['male', 'female', 'other', 'unknown'],
        true
    )) {
        $errors[] = 'Invalid gender selection.';
    }

    if (
        $data['email'] !== '' &&
        !filter_var(
            $data['email'],
            FILTER_VALIDATE_EMAIL
        )
    ) {
        $errors[] = 'Invalid email address.';
    }

    if (
        $data['state'] !== '' &&
        !in_array(
            $data['state'],
            usStates(),
            true
        )
    ) {
        $errors[] = 'Invalid US state.';
    }

    if (
        $data['zip_code'] !== '' &&
        !validZipCode($data['zip_code'])
    ) {
        $errors[] = 'Invalid US ZIP code.';
    }

    if (!in_array(
        $data['status'],
        ['active', 'inactive'],
        true
    )) {
        $errors[] = 'Invalid patient status.';
    }

    return [$data, $errors];
}

function findDuplicatePatient(
    array $data,
    int $excludeId = 0
): ?array
{
    global $pdo;

    $user = requireLogin();

    $stmt = $pdo->prepare("
        SELECT id, patient_number
        FROM patients
        WHERE organization_id = ?
          AND practice_id = ?
          AND LOWER(first_name) = LOWER(?)
          AND LOWER(last_name) = LOWER(?)
          AND date_of_birth = ?
          AND id <> ?
        LIMIT 1
    ");

    $stmt->execute([
        $user['organization_id'],
        $data['practice_id'],
        $data['first_name'],
        $data['last_name'],
        $data['date_of_birth'],
        $excludeId
    ]);

    return $stmt->fetch() ?: null;
}

function logPatientActivity(
    string $action,
    int $patientId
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
        VALUES (?, ?, ?, 'patients', ?, ?, ?)
    ");

    $stmt->execute([
        $user['organization_id'],
        $user['id'],
        $action,
        $patientId,
        'Patient record activity.',
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}