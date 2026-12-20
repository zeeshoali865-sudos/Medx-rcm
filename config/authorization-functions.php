<?php

declare(strict_types=1);

require_once __DIR__ . '/patient-account-functions.php';

function auStatuses(): array
{
    return [
        'draft',
        'not_required',
        'pending',
        'approved',
        'partially_approved',
        'denied',
        'expired',
        'exhausted',
        'cancelled'
    ];
}

function auTypes(): array
{
    return [
        'procedure',
        'diagnostic',
        'therapy',
        'medication',
        'specialist',
        'other'
    ];
}

function auLabel(string $value): string
{
    return ucwords(str_replace('_', ' ', $value));
}

function auScope(): array
{
    $user = requireLogin();

    $sql = 'a.organization_id = ?';

    $params = [$user['organization_id']];

    $sql .= " AND EXISTS (
        SELECT 1 FROM practices pr
        WHERE pr.id = a.practice_id
        AND pr.organization_id = a.organization_id
        AND pr.status = 'active'
    )";

    $roles = array_column(
        getUserRoles(),
        'role_slug'
    );

    if (!in_array('admin', $roles, true)) {

        $sql .= " AND EXISTS (
            SELECT 1
            FROM practice_assignments x
            WHERE x.organization_id = a.organization_id
            AND x.practice_id = a.practice_id
            AND x.user_id = ?
        )";

        $params[] = $user['id'];
    }

    return [$sql, $params];
}

function auList(
    int $patientId = 0,
    string $status = '',
    string $search = ''
): array {

    requirePermission('authorizations.view');

    [$scope, $params] = auScope();

    $sql = "
        SELECT a.*,
               p.first_name,
               p.last_name,
               p.patient_number,
               py.payer_name,
               i.member_id
        FROM patient_authorizations a
        INNER JOIN patients p
            ON p.id = a.patient_id
            AND p.organization_id = a.organization_id
            AND p.practice_id = a.practice_id
        INNER JOIN patient_insurances i
            ON i.id = a.insurance_id
            AND i.organization_id = a.organization_id
            AND i.practice_id = a.practice_id
            AND i.patient_id = a.patient_id
        INNER JOIN payers py
            ON py.id = i.payer_id
            AND py.organization_id = a.organization_id
        WHERE $scope
    ";

    if ($patientId > 0) {

        $sql .= ' AND a.patient_id = ?';

        $params[] = $patientId;
    }

    if (in_array($status, auStatuses(), true)) {

        $sql .= ' AND a.status = ?';

        $params[] = $status;
    }

    if ($search !== '') {

        $sql .= " AND (
            CONCAT(p.first_name, ' ', p.last_name) LIKE ?
            OR a.authorization_number LIKE ?
            OR a.authorization_reference LIKE ?
            OR py.payer_name LIKE ?
        )";

        for ($i = 0; $i < 4; $i++) {
            $params[] = '%' . $search . '%';
        }
    }

    $sql .= ' ORDER BY a.id DESC LIMIT 300';

    return paQuery($sql, $params)->fetchAll();
}

function auGet(int $id, bool $lock = false): array
{
    requirePermission('authorizations.view');

    [$scope, $params] = auScope();

    $sql = "
        SELECT a.*
        FROM patient_authorizations a
        WHERE $scope
        AND a.id = ?
    ";

    $params[] = $id;

    if ($lock) {
        $sql .= ' FOR UPDATE';
    }

    $record = paQuery($sql, $params)->fetch();

    if (!$record) {

        http_response_code(404);

        exit('Authorization not found.');
    }

    return $record;
}

function auPatients(): array
{
    $user = requireLogin();

    $rows = paQuery(
        "SELECT id, practice_id,
                patient_number,
                first_name, last_name
         FROM patients
         WHERE organization_id = ?
         AND status = 'active'
         ORDER BY first_name, last_name",
        [$user['organization_id']]
    )->fetchAll();

    return array_values(array_filter(
        $rows,
        fn($row) => canAccessPractice(
            (int) $row['practice_id']
        )
    ));
}

function auPolicies(array $patient): array
{
    return paQuery(
        "SELECT i.id,
                i.member_id,
                i.insurance_priority,
                py.payer_name
         FROM patient_insurances i
         INNER JOIN payers py
            ON py.id = i.payer_id
            AND py.organization_id = i.organization_id
         WHERE i.organization_id = ?
         AND i.practice_id = ?
         AND i.patient_id = ?
         AND i.status = 'active'
         ORDER BY FIELD(
             i.insurance_priority,
             'primary',
             'secondary',
             'tertiary'
         )",
        paParams($patient)
    )->fetchAll();
}

function auDefaults(): array
{
    return [
        'insurance_id' => '',
        'authorization_number' => '',
        'authorization_type' => 'procedure',
        'request_date' => date('Y-m-d'),
        'decision_date' => '',
        'effective_date' => '',
        'expiration_date' => '',
        'requested_visits' => '',
        'approved_visits' => '',
        'diagnosis_code' => '',
        'clinical_reason' => '',
        'payer_reference' => '',
        'payer_contact' => '',
        'denial_reason' => '',
        'notes' => '',
        'status' => 'pending'
    ];
}

function auSave(
    int $patientId,
    array $input,
    int $id = 0
): int {

    global $pdo;

    requirePermission('authorizations.manage');
    requirePermission('authorizations.view');

    $user = requireLogin();

    $patient = paPatient($patientId);

    if (!canAccessPractice(
        (int) $patient['practice_id']
    )) {
        throw new RuntimeException(
            'Practice access denied.'
        );
    }

    $data = auDefaults();

    foreach ($data as $key => $value) {

        if (
            isset($input[$key]) &&
            !is_array($input[$key])
        ) {
            $data[$key] = trim(
                (string) $input[$key]
            );
        }
    }

    $data['insurance_id'] =
        (int) $data['insurance_id'];

    $allowedPolicies = array_map(
        'intval',
        array_column(auPolicies($patient), 'id')
    );

    if (!in_array(
        $data['insurance_id'],
        $allowedPolicies,
        true
    )) {
        throw new RuntimeException(
            'Select a valid patient insurance policy.'
        );
    }

    if (!in_array(
        $data['status'],
        auStatuses(),
        true
    )) {
        throw new RuntimeException(
            'Invalid authorization status.'
        );
    }

    if (!in_array(
        $data['authorization_type'],
        auTypes(),
        true
    )) {
        throw new RuntimeException(
            'Invalid authorization type.'
        );
    }

    if (!validPatientDate($data['request_date'])) {

        throw new RuntimeException(
            'Enter a valid request date.'
        );
    }

    foreach ([
        'decision_date',
        'effective_date',
        'expiration_date'
    ] as $field) {

        if (
            $data[$field] !== '' &&
            !validPatientDate($data[$field])
        ) {
            throw new RuntimeException(
                'Invalid ' . auLabel($field)
            );
        }
    }

    if (
        $data['decision_date'] !== '' &&
        $data['decision_date'] < $data['request_date']
    ) {
        throw new RuntimeException(
            'Decision date cannot precede request date.'
        );
    }

    if (
        $data['effective_date'] !== '' &&
        $data['expiration_date'] !== '' &&
        $data['expiration_date'] < $data['effective_date']
    ) {
        throw new RuntimeException(
            'Expiration date cannot precede effective date.'
        );
    }

    foreach ([
        'requested_visits',
        'approved_visits'
    ] as $field) {

        if ($data[$field] === '') {

            $data[$field] = null;

            continue;
        }

        if (
            !ctype_digit($data[$field]) ||
            (int) $data[$field] > 100000
        ) {
            throw new RuntimeException(
                'Enter valid visit quantities.'
            );
        }

        $data[$field] = (int) $data[$field];
    }

    if (
        $data['requested_visits'] !== null &&
        $data['approved_visits'] !== null &&
        $data['approved_visits'] >
        $data['requested_visits']
    ) {
        throw new RuntimeException(
            'Approved visits exceed requested visits.'
        );
    }

    if (in_array(
        $data['status'],
        ['approved', 'partially_approved'],
        true
    )) {

        if (
            $data['authorization_number'] === '' ||
            $data['effective_date'] === '' ||
            $data['expiration_date'] === '' ||
            $data['decision_date'] === ''
        ) {
            throw new RuntimeException(
                'Approved authorization requires approval number, decision date and validity dates.'
            );
        }
    }

    if (
        $data['status'] === 'denied' &&
        $data['denial_reason'] === ''
    ) {
        throw new RuntimeException(
            'Enter the authorization denial reason.'
        );
    }

    $limits = [
        'authorization_number' => 100,
        'diagnosis_code' => 20,
        'payer_reference' => 100,
        'payer_contact' => 150,
        'clinical_reason' => 5000,
        'denial_reason' => 5000,
        'notes' => 5000
    ];

    foreach ($limits as $field => $limit) {

        if (mb_strlen($data[$field]) > $limit) {

            throw new RuntimeException(
                auLabel($field) . ' is too long.'
            );
        }
    }

    foreach ($data as $key => $value) {

        if ($value === '') {
            $data[$key] = null;
        }
    }

    if ($id > 0) {
        auGet($id);
    }

    try {

        $pdo->beginTransaction();

        if ($id > 0) {

            $existing = auGet($id, true);

            if (
                (int) $existing['patient_id']
                !== $patientId
            ) {
                throw new RuntimeException(
                    'Patient mismatch.'
                );
            }

            $usage = paQuery(
                "SELECT COUNT(*)
                 FROM authorization_usage
                 WHERE organization_id = ?
                 AND authorization_id = ?
                 AND status IN ('reserved', 'consumed')",
                [$user['organization_id'], $id]
            )->fetchColumn();

            if ((int) $usage > 0) {

                throw new RuntimeException(
                    'Authorization has recorded usage. Editing is locked.'
                );
            }

            $sets = [];

            foreach (array_keys($data) as $key) {
                $sets[] = "$key = ?";
            }

            paQuery(
                "UPDATE patient_authorizations
                 SET " . implode(', ', $sets) . "
                 WHERE id = ?
                 AND organization_id = ?
                 AND practice_id = ?
                 AND patient_id = ?",
                [
                    ...array_values($data),
                    $id,
                    ...paParams($patient)
                ]
            );

            $action = 'Authorization Updated';

        } else {

            $reference = 'AUTH-' .
                strtoupper(bin2hex(random_bytes(8)));

            $record = [
                'organization_id' =>
                    $user['organization_id'],

                'practice_id' =>
                    $patient['practice_id'],

                'patient_id' =>
                    $patientId,

                'authorization_reference' =>
                    $reference,

                'processing_mode' =>
                    'simulation',

                'created_by' =>
                    $user['id'],

                ...$data
            ];

            $columns = implode(
                ', ',
                array_keys($record)
            );

            $placeholders = implode(
                ', ',
                array_fill(0, count($record), '?')
            );

            paQuery(
                "INSERT INTO patient_authorizations
                 ($columns)
                 VALUES ($placeholders)",
                array_values($record)
            );

            $id = (int) $pdo->lastInsertId();

            $action = 'Authorization Created';
        }

        paTimelineAdd(
            $patient,
            'authorization',
            $action,
            'Authorization status: ' .
                auLabel($data['status']),
            'authorizations',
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
                $action,
                'authorizations',
                $id,
                'Authorization record saved.',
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