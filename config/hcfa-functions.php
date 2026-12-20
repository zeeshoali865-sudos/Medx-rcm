<?php

declare(strict_types=1);

require_once __DIR__ . '/workstation-functions.php';

function hcfaAccess(): void
{
    requirePermission('hcfa.view');
    requirePermission('patients.view');
}

function hcfaCharges(): array
{
    hcfaAccess();

    [$scope, $params] = wsScope('c');

    return wsQuery("
        SELECT
            c.id,
            c.charge_number,
            c.service_date,
            c.total_amount,
            c.status,
            CONCAT_WS(
                ' ', p.first_name, p.last_name
            ) AS patient_name,
            pr.practice_name,
            cl.claim_number

        FROM charges c

        INNER JOIN patients p
            ON p.id = c.patient_id
            AND p.organization_id = c.organization_id
            AND p.practice_id = c.practice_id

        INNER JOIN practices pr
            ON pr.id = c.practice_id
            AND pr.organization_id = c.organization_id

        LEFT JOIN claims cl
            ON cl.charge_id = c.id
            AND cl.organization_id = c.organization_id
            AND cl.practice_id = c.practice_id

        WHERE $scope
        AND c.billing_type = 'insurance'
        AND c.status <> 'void'

        ORDER BY c.id DESC

        LIMIT 500

    ", $params)->fetchAll();
}

function hcfaCharge(int $id): ?array
{
    hcfaAccess();

    [$scope, $params] = wsScope('c');

    $params[] = $id;

    return wsQuery("
        SELECT c.*
        FROM charges c
        WHERE $scope
        AND c.id = ?
        AND c.billing_type = 'insurance'
        AND c.status <> 'void'
    ", $params)->fetch() ?: null;
}

function hcfaName(array $person): string
{
    return trim(
        ($person['last_name'] ?? '') . ', ' .
        ($person['first_name'] ?? '') . ' ' .
        ($person['middle_name'] ?? '')
    );
}

function hcfaAddress(array $person): string
{
    return trim(
        ($person['address'] ?? '') . ' ' .
        ($person['city'] ?? '') . ' ' .
        ($person['state'] ?? '') . ' ' .
        ($person['zip_code'] ?? '')
    );
}

function hcfaBuild(int $chargeId): array
{
    $charge = hcfaCharge($chargeId);

    if (!$charge) {
        throw new RuntimeException(
            'Charge unavailable.'
        );
    }

    $org = (int)$charge['organization_id'];
    $practiceId = (int)$charge['practice_id'];

    $patient = wsQuery("
        SELECT *
        FROM patients
        WHERE organization_id = ?
        AND practice_id = ?
        AND id = ?
    ", [
        $org,
        $practiceId,
        $charge['patient_id']
    ])->fetch() ?: [];

    $practice = wsQuery("
        SELECT *
        FROM practices
        WHERE organization_id = ?
        AND id = ?
    ", [
        $org,
        $practiceId
    ])->fetch() ?: [];

    $provider = wsQuery("
        SELECT *
        FROM providers
        WHERE organization_id = ?
        AND practice_id = ?
        AND id = ?
    ", [
        $org,
        $practiceId,
        $charge['provider_id']
    ])->fetch() ?: [];

    $insurance = wsQuery("
        SELECT
            pi.*,
            py.payer_name,
            py.payer_type

        FROM patient_insurances pi

        INNER JOIN payers py
            ON py.id = pi.payer_id
            AND py.organization_id =
                pi.organization_id

        WHERE pi.organization_id = ?
        AND pi.practice_id = ?
        AND pi.patient_id = ?
        AND pi.id = ?

    ", [
        $org,
        $practiceId,
        $charge['patient_id'],
        $charge['insurance_id']
    ])->fetch() ?: [];

    $claim = wsQuery("
        SELECT *
        FROM claims
        WHERE organization_id = ?
        AND practice_id = ?
        AND charge_id = ?
        AND status <> 'void'
    ", [
        $org,
        $practiceId,
        $chargeId
    ])->fetch() ?: null;

    // Use claim snapshots when a claim exists.

    $source = $claim ? 'claim' : 'charge';

    $sourceId = $claim
        ? (int)$claim['id']
        : $chargeId;

    $master = $claim ?? $charge;

    $diagnoses = wsQuery("
        SELECT
            diagnosis_position,
            code_snapshot

        FROM {$source}_diagnoses

        WHERE organization_id = ?
        AND {$source}_id = ?

        ORDER BY diagnosis_position

    ", [
        $org,
        $sourceId
    ])->fetchAll();

    $lines = wsQuery("
        SELECT
            l.*,

            (
                SELECT GROUP_CONCAT(
                    d.diagnosis_position
                    ORDER BY d.diagnosis_position
                    SEPARATOR ','
                )

                FROM {$source}_line_diagnoses d

                WHERE d.organization_id =
                    l.organization_id

                AND d.{$source}_id =
                    l.{$source}_id

                AND d.{$source}_line_id = l.id

            ) AS diagnosis_pointers

        FROM {$source}_lines l

        WHERE l.organization_id = ?
        AND l.{$source}_id = ?

        ORDER BY l.line_number

    ", [
        $org,
        $sourceId
    ])->fetchAll();

    $subscriberName = trim(
        ($insurance['subscriber_last_name'] ?? '') .
        ', ' .
        ($insurance['subscriber_first_name'] ?? '')
    );

    $self = ($insurance['relationship'] ?? '') === 'self';

    if ($self) {
        $subscriberName = hcfaName($patient);
    }

    $subscriberDob = $self
        ? ($patient['date_of_birth'] ?? null)
        : ($insurance['subscriber_dob'] ?? null);

    $diagnosisCodes = [];

    foreach ($diagnoses as $diagnosis) {

        $position = (int)$diagnosis['diagnosis_position'];

        if ($position >= 1 && $position <= 12) {

            $diagnosisCodes[
                chr(64 + $position)
            ] = str_replace(
                '.',
                '',
                $diagnosis['code_snapshot']
            );
        }
    }

    $serviceLines = [];

    foreach ($lines as $line) {

        $pointers = [];

        foreach (
            explode(
                ',',
                $line['diagnosis_pointers'] ?? ''
            ) as $pointer
        ) {

            $position = (int)$pointer;

            if ($position >= 1 && $position <= 12) {
                $pointers[] = chr(64 + $position);
            }
        }

        $modifiers = array_filter([
            $line['modifier_1'] ?? '',
            $line['modifier_2'] ?? '',
            $line['modifier_3'] ?? '',
            $line['modifier_4'] ?? ''
        ]);

        $serviceLines[] = [

            'from' => usDate($master['service_date']),
            'to' => usDate($master['service_date']),

            'pos' => $master['place_of_service'],

            'emergency' => '',

            'procedure' => $line['code_snapshot'],

            'modifiers' => implode(' ', $modifiers),

            'diagnosis' => implode('', $pointers),

            'amount' => number_format(
                (float)$line['line_total'],
                2,
                '.',
                ''
            ),

            'units' => $line['units'],

            'epsdt' => '',

            'qualifier' => '',

            'npi' => $provider['npi'] ?? ''
        ];
    }

    $payerType = $insurance['payer_type'] ?? '';

    $insuranceType = [
        'medicare' => 'Medicare',
        'medicaid' => 'Medicaid',
        'tricare' => 'TRICARE',
        'commercial' => 'Group Health Plan / Verify',
        'workers_compensation' => 'Other',
        'other' => 'Other'
    ][$payerType] ?? '';

    $gender = [
        'male' => 'M',
        'female' => 'F'
    ][$patient['gender'] ?? ''] ?? '';

    $fields = [

        '1' => $insuranceType,

        '1a' => $insurance['member_id'] ?? '',

        '2' => hcfaName($patient),

        '3' => trim(
            ($patient['date_of_birth']
                ? usDate($patient['date_of_birth'])
                : '') .
            ' / ' . $gender
        ),

        '4' => $subscriberName,

        '5' => hcfaAddress($patient) .
            ' ' . ($patient['phone'] ?? ''),

        '6' => wsLabel(
            $insurance['relationship'] ?? ''
        ),

        '7' => $self
            ? hcfaAddress($patient)
            : '',

        '8' => '',

        '9' => '',

        '9a' => '',

        '9b' => '',

        '9c' => '',

        '9d' => '',

        '10a' => '',

        '10b' => '',

        '10c' => '',

        '10d' => '',

        '11' => $insurance['group_number'] ?? '',

        '11a' => $subscriberDob
            ? usDate($subscriberDob)
            : '',

        '11b' => '',

        '11c' => $insurance['plan_name'] ?? '',

        '11d' => '',

        '12' => '',

        '13' => '',

        '14' => '',

        '15' => '',

        '16' => '',

        '17' => '',

        '17a' => '',

        '17b' => '',

        '18' => '',

        '19' => '',

        '20' => '',

        '21' => implode(
            '    ',
            array_map(
                fn($key, $value) =>
                    $key . '. ' . $value,
                array_keys($diagnosisCodes),
                array_values($diagnosisCodes)
            )
        ),

        '22' => '',

        '23' => '',

        '25' => $practice['tax_id'] ?? '',

        '26' => $patient['patient_number'] ?? '',

        '27' => '',

        '28' => number_format(
            (float)(
                $claim['total_billed']
                ?? $charge['total_amount']
            ),
            2,
            '.',
            ''
        ),

        '29' => '',

        '30' => '',

        '31' => '',

        '32' => '',

        '32a' => '',

        '32b' => '',

        '33' => trim(
            ($practice['practice_name'] ?? '') .
            ' ' . hcfaAddress($practice) .
            ' ' . ($practice['phone'] ?? '')
        ),

        '33a' => $practice['organization_npi'] ?? '',

        '33b' => ''
    ];

    $warnings = [];

    $required = [
        '1' => 'Insurance type',
        '1a' => 'Insurance member ID',
        '2' => 'Patient name',
        '3' => 'Patient DOB and sex',
        '4' => 'Insured name',
        '5' => 'Patient address',
        '6' => 'Patient relationship',
        '7' => 'Insured address',
        '21' => 'Diagnosis codes',
        '25' => 'Federal tax ID',
        '26' => 'Patient account number',
        '33' => 'Billing provider information',
        '33a' => 'Billing provider NPI'
    ];

    foreach ($required as $box => $label) {

        if (trim($fields[$box] ?? '') === '') {

            $warnings[] =
                'Box ' . $box . ': ' .
                $label . ' is missing.';
        }
    }

    if (!$gender) {
        $warnings[] = 'Box 3: Sex requires review.';
    }

    if (!$serviceLines) {
        $warnings[] = 'No service lines available.';
    }

    if (count($diagnoses) > 12) {
        $warnings[] =
            'More than 12 diagnoses require review.';
    }

    foreach ($serviceLines as $i => $line) {

        if (
            !$line['procedure'] ||
            !$line['diagnosis'] ||
            !$line['npi']
        ) {

            $warnings[] =
                'Service line ' . ($i + 1) .
                ': Missing procedure, diagnosis pointer or NPI.';
        }
    }

    $warnings[] =
        'Verify insurance type, subscriber information and COB.';

    $warnings[] =
        'Verify signature authorizations in boxes 12, 13 and 31.';

    $warnings[] =
        'Review accident, authorization, referral, assignment and facility information.';

    $warnings[] =
        'Box 29 requires applicable prior payment information; total claim payments are not automatically copied.';

    return [

        'charge_id' => $chargeId,

        'claim_id' => $claim
            ? (int)$claim['id']
            : null,

        'practice_id' => $practiceId,

        'charge_number' => $charge['charge_number'],

        'claim_number' => $claim['claim_number'] ?? '',

        'payer_name' => $insurance['payer_name'] ?? '',

        'patient_name' => hcfaName($patient),

        'fields' => $fields,

        'lines' => $serviceLines,

        'warnings' => $warnings
    ];
}

function hcfaSave(int $chargeId): int
{
    global $pdo;

    hcfaAccess();

    requirePermission('hcfa.generate');

    $user = requireLogin();

    $pdo->beginTransaction();

    try {

        $charge = hcfaCharge($chargeId);

        if (!$charge) {
            throw new RuntimeException(
                'Charge unavailable.'
            );
        }

        wsQuery("
            SELECT id
            FROM charges
            WHERE organization_id = ?
            AND practice_id = ?
            AND id = ?
            FOR UPDATE
        ", [
            $user['organization_id'],
            $charge['practice_id'],
            $chargeId
        ]);

        $data = hcfaBuild($chargeId);

        $version = 1 + (int)wsQuery("
            SELECT COALESCE(MAX(form_version), 0)
            FROM hcfa_forms
            WHERE organization_id = ?
            AND charge_id = ?
        ", [
            $user['organization_id'],
            $chargeId
        ])->fetchColumn();

        $number =
            'HCFA-' . $chargeId .
            '-V' . $version;

        wsQuery("
            INSERT INTO hcfa_forms (
                organization_id,
                practice_id,
                charge_id,
                claim_id,
                form_version,
                form_number,
                form_data,
                validation_data,
                status,
                created_by
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            $user['organization_id'],
            $data['practice_id'],
            $chargeId,
            $data['claim_id'],
            $version,
            $number,
            json_encode(
                $data,
                JSON_THROW_ON_ERROR
            ),
            json_encode(
                $data['warnings'],
                JSON_THROW_ON_ERROR
            ),
            'needs_review',
            $user['id']
        ]);

        $id = (int)$pdo->lastInsertId();

        wsQuery("
            INSERT INTO activity_logs (
                organization_id,
                user_id,
                action,
                module,
                record_id,
                description,
                ip_address
            )
            VALUES (
                ?, ?, 'form_generated',
                'hcfa', ?, ?, ?
            )
        ", [
            $user['organization_id'],
            $user['id'],
            $id,
            'CMS-1500 draft version generated.',
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);

        $pdo->commit();

        return $id;

    } catch (Throwable $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $ex;
    }
}

function hcfaHistory(int $chargeId): array
{
    if (!hcfaCharge($chargeId)) {
        return [];
    }

    $user = requireLogin();

    return wsQuery("
        SELECT
            id,
            form_number,
            form_version,
            status,
            created_at

        FROM hcfa_forms

        WHERE organization_id = ?
        AND charge_id = ?

        ORDER BY form_version DESC

    ", [
        $user['organization_id'],
        $chargeId
    ])->fetchAll();
}

function hcfaStored(
    int $chargeId,
    int $formId
): ?array
{
    if (!hcfaCharge($chargeId)) {
        return null;
    }

    $user = requireLogin();

    return wsQuery("
        SELECT *
        FROM hcfa_forms
        WHERE organization_id = ?
        AND charge_id = ?
        AND id = ?
    ", [
        $user['organization_id'],
        $chargeId,
        $formId
    ])->fetch() ?: null;
}