<?php

declare(strict_types=1);

require_once __DIR__ . '/patient-functions.php';

function wsQuery(
    string $sql,
    array $params = []
): PDOStatement
{
    global $pdo;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt;
}

function wsScope(string $alias = 'p'): array
{
    $user = requireLogin();

    $sql = "$alias.organization_id = ?";

    $params = [
        $user['organization_id']
    ];

    $sql .= " AND EXISTS (
        SELECT 1
        FROM practices wp
        WHERE wp.id = $alias.practice_id
        AND wp.organization_id =
            $alias.organization_id
        AND wp.status = 'active'
    )";

    $roles = array_column(
        getUserRoles(),
        'role_slug'
    );

    if (!in_array('admin', $roles, true)) {

        $sql .= " AND EXISTS (
            SELECT 1
            FROM practice_assignments pa
            WHERE pa.organization_id =
                $alias.organization_id
            AND pa.practice_id =
                $alias.practice_id
            AND pa.user_id = ?
        )";

        $params[] = $user['id'];
    }

    return [$sql, $params];
}

function wsSearchTypes(): array
{
    return [
        'all' => 'All Fields',
        'claim' => 'Claim Number',
        'name' => 'Patient Name',
        'dob' => 'Date of Birth',
        'insurance' => 'Insurance / Payer',
        'member' => 'Insurance Member ID',
        'account' => 'Patient Account Number',
        'phone' => 'Phone Number'
    ];
}

function wsDate(string $value): ?string
{
    foreach (['Y-m-d', 'm/d/Y', 'm-d-Y'] as $format) {

        $date = DateTimeImmutable::createFromFormat(
            '!' . $format,
            $value
        );

        if (
            $date &&
            $date->format($format) === $value
        ) {
            return $date->format('Y-m-d');
        }
    }

    return null;
}

function wsLike(string $value): string
{
    return '%' . strtr($value, [
        '!' => '!!',
        '%' => '!%',
        '_' => '!_'
    ]) . '%';
}

function wsSearch(
    string $type,
    string $value
): array
{
    requirePermission('workstation.search');
    requirePermission('patients.view');

    $value = trim($value);

    if (
        $value === '' ||
        strlen($value) > 150 ||
        !isset(wsSearchTypes()[$type])
    ) {
        return [];
    }

    [$scope, $params] = wsScope('p');

    $like = wsLike($value);

    $conditions = [];

    $canClaims = hasPermission('claims.view');

    // PATIENT NAME

    if (in_array($type, ['all','name'], true)) {

        $conditions[] = "(
            CONCAT_WS(
                ' ',
                p.first_name,
                NULLIF(p.middle_name, ''),
                p.last_name
            ) LIKE ? ESCAPE '!'

            OR CONCAT_WS(
                ' ',
                p.first_name,
                p.last_name
            ) LIKE ? ESCAPE '!'

            OR CONCAT_WS(
                ', ',
                p.last_name,
                p.first_name
            ) LIKE ? ESCAPE '!'
        )";

        array_push(
            $params,
            $like,
            $like,
            $like
        );
    }

    // DATE OF BIRTH

    if (in_array($type, ['all','dob'], true)) {

        $dob = wsDate($value);

        if ($dob !== null) {

            $conditions[] = 'p.date_of_birth = ?';

            $params[] = $dob;

        } elseif ($type === 'dob') {

            throw new InvalidArgumentException(
                'Enter DOB in MM/DD/YYYY format.'
            );
        }
    }

    // PATIENT ACCOUNT NUMBER

    if (in_array($type, ['all','account'], true)) {

        $conditions[] =
            "p.patient_number LIKE ? ESCAPE '!'";

        $params[] = $like;
    }

    // PHONE NUMBER

    if (in_array($type, ['all','phone'], true)) {

        $conditions[] =
            "p.phone LIKE ? ESCAPE '!'";

        $params[] = $like;
    }

    // CLAIM NUMBER

    if (
        $canClaims &&
        in_array($type, ['all','claim'], true)
    ) {

        $conditions[] = "EXISTS (
            SELECT 1
            FROM claims c
            WHERE c.organization_id =
                p.organization_id
            AND c.practice_id = p.practice_id
            AND c.patient_id = p.id
            AND c.claim_number LIKE ? ESCAPE '!'
        )";

        $params[] = $like;
    }

    // INSURANCE / PAYER

    if (
        in_array($type, ['all','insurance'], true)
    ) {

        $conditions[] = "EXISTS (
            SELECT 1
            FROM patient_insurances pi
            INNER JOIN payers py
                ON py.id = pi.payer_id
                AND py.organization_id =
                    pi.organization_id
            WHERE pi.organization_id =
                p.organization_id
            AND pi.practice_id = p.practice_id
            AND pi.patient_id = p.id
            AND (
                py.payer_name LIKE ? ESCAPE '!'
                OR py.payer_code LIKE ? ESCAPE '!'
                OR pi.plan_name LIKE ? ESCAPE '!'
            )
        )";

        array_push(
            $params,
            $like,
            $like,
            $like
        );
    }

    // INSURANCE MEMBER ID

    if (in_array($type, ['all','member'], true)) {

        $conditions[] = "EXISTS (
            SELECT 1
            FROM patient_insurances pi
            WHERE pi.organization_id =
                p.organization_id
            AND pi.practice_id = p.practice_id
            AND pi.patient_id = p.id
            AND pi.member_id LIKE ? ESCAPE '!'
        )";

        $params[] = $like;
    }

    if (!$conditions) {
        return [];
    }

    $where = implode(' OR ', $conditions);

    return wsQuery("
        SELECT
            p.id,
            p.patient_number,
            p.first_name,
            p.middle_name,
            p.last_name,
            p.date_of_birth,
            p.phone,
            p.status,
            pr.practice_name,

            (
                SELECT GROUP_CONCAT(
                    DISTINCT CONCAT(
                        py.payer_name,
                        ' - ',
                        pi.member_id
                    )
                    SEPARATOR ' | '
                )

                FROM patient_insurances pi

                INNER JOIN payers py
                    ON py.id = pi.payer_id
                    AND py.organization_id =
                        pi.organization_id

                WHERE pi.organization_id =
                    p.organization_id
                AND pi.practice_id = p.practice_id
                AND pi.patient_id = p.id
                AND pi.status = 'active'

            ) AS insurance_details

        FROM patients p

        INNER JOIN practices pr
            ON pr.id = p.practice_id
            AND pr.organization_id =
                p.organization_id

        WHERE $scope
        AND ($where)

        ORDER BY p.last_name, p.first_name

        LIMIT 200

    ", $params)->fetchAll();
}

function wsPatientClaims(
    int $patientId,
    string $claimSearch = ''
): array
{
    if (!hasPermission('claims.view')) {
        return [];
    }

    [$scope, $params] = wsScope('c');

    $params[] = $patientId;

    $filter = '';

    if ($claimSearch !== '') {

        $filter =
            "AND c.claim_number LIKE ? ESCAPE '!'";

        $params[] = wsLike($claimSearch);
    }

    return wsQuery("
        SELECT
            c.id,
            c.claim_number,
            c.service_date,
            c.status

        FROM claims c

        WHERE $scope
        AND c.patient_id = ?
        $filter

        ORDER BY c.service_date DESC, c.id DESC

        LIMIT 20

    ", $params)->fetchAll();
}

function wsLabel(string $value): string
{
    return ucwords(
        str_replace('_', ' ', $value)
    );
}

function wsMoney($value): string
{
    return '$' . number_format(
        (float)$value,
        2
    );
}