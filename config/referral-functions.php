<?php

declare(strict_types=1);

require_once __DIR__ . '/patient-account-functions.php';

function rfStatuses(): array
{
    return [
        'draft',
        'pending',
        'active',
        'completed',
        'denied',
        'expired',
        'exhausted',
        'cancelled'
    ];
}

function rfFields(): array
{
    return [
        'referral_number' => 100,
        'referring_provider_name' => 200,
        'referring_npi' => 10,
        'receiving_provider_name' => 200,
        'receiving_npi' => 10,
        'specialty' => 150,
        'diagnosis_code' => 20,
        'referral_reason' => 5000,
        'notes' => 5000
    ];
}

function rfSave(array $patient, array $input): int
{
    global $pdo;

    requirePermission('referrals.manage');
    requirePermission('referrals.view');

    $user = requireLogin();

    $patient = paPatient((int) $patient['id']);

    $data = [];

    foreach (rfFields() as $field => $limit) {

        $value = trim((string) ($input[$field] ?? ''));

        if (mb_strlen($value) > $limit) {
            throw new RuntimeException(
                paLabel($field) . ' is too long.'
            );
        }

        $data[$field] = $value === '' ? null : $value;
    }

    if (
        !$data['referring_provider_name'] ||
        !$data['receiving_provider_name']
    ) {
        throw new RuntimeException(
            'Both provider names are required.'
        );
    }

    foreach (['referring_npi', 'receiving_npi'] as $field) {

        if ($data[$field] && !validNpi($data[$field])) {
            throw new RuntimeException(
                'Invalid provider NPI.'
            );
        }
    }

    foreach ([
        'referral_date',
        'effective_date',
        'expiration_date'
    ] as $field) {

        $value = trim((string) ($input[$field] ?? ''));

        if ($value !== '' && !validPatientDate($value)) {
            throw new RuntimeException(
                'Invalid ' . paLabel($field)
            );
        }

        $data[$field] = $value ?: null;
    }

    if (!$data['referral_date']) {
        throw new RuntimeException(
            'Referral date is required.'
        );
    }

    if (
        $data['effective_date'] &&
        $data['expiration_date'] &&
        $data['expiration_date'] < $data['effective_date']
    ) {
        throw new RuntimeException(
            'Invalid referral validity period.'
        );
    }

    $status = (string) ($input['status'] ?? 'pending');

    if (!in_array($status, rfStatuses(), true)) {
        throw new RuntimeException('Invalid status.');
    }

    if ($status === 'active' && (
        !$data['effective_date'] ||
        !$data['expiration_date']
    )) {
        throw new RuntimeException(
            'Active referrals require validity dates.'
        );
    }

    $visits = trim(
        (string) ($input['authorized_visits'] ?? '')
    );

    if ($visits !== '' && (
        !ctype_digit($visits) ||
        (int) $visits < 1 ||
        (int) $visits > 100000
    )) {
        throw new RuntimeException(
            'Invalid authorized visits.'
        );
    }

    $insuranceId = (int) (
        $input['insurance_id'] ?? 0
    );

    $data['insurance_id'] = $insuranceId ?: null;
    $data['authorized_visits'] =
        $visits === '' ? null : (int) $visits;

    $data['status'] = $status;

    $record = [
        'organization_id' => $user['organization_id'],
        'practice_id' => $patient['practice_id'],
        'patient_id' => $patient['id'],
        'referral_reference' =>
            'REF-' . strtoupper(bin2hex(random_bytes(8))),
        'created_by' => $user['id'],
        ...$data
    ];

    try {

        $pdo->beginTransaction();

        if ($insuranceId) {

            $policy = paQuery(
                "SELECT id FROM patient_insurances
                 WHERE organization_id = ?
                 AND practice_id = ?
                 AND patient_id = ?
                 AND id = ?
                 AND status = 'active'
                 FOR UPDATE",
                [
                    ...paParams($patient),
                    $insuranceId
                ]
            )->fetch();

            if (!$policy) {
                throw new RuntimeException(
                    'Invalid patient insurance policy.'
                );
            }
        }

        $columns = implode(', ', array_keys($record));

        $values = implode(
            ', ',
            array_fill(0, count($record), '?')
        );

        paQuery(
            "INSERT INTO patient_referrals
             ($columns) VALUES ($values)",
            array_values($record)
        );

        $id = (int) $pdo->lastInsertId();

        paTimelineAdd(
            $patient,
            'referral',
            'Referral Created',
            'Referral status: ' . paLabel($status),
            'referrals',
            $id
        );

        paQuery(
            "INSERT INTO activity_logs (
                organization_id,
                user_id,
                action,
                module,
                record_id,
                description,
                ip_address
            ) VALUES (?, ?, ?, ?, ?, ?, ?)",
            [
                $user['organization_id'],
                $user['id'],
                'referral_created',
                'referrals',
                $id,
                'Patient referral created.',
                $_SERVER['REMOTE_ADDR'] ?? null
            ]
        );

        $pdo->commit();

        return $id;

    } catch (Throwable $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $ex;
    }
}