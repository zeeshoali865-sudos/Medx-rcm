<?php

declare(strict_types=1);

require_once __DIR__ . '/workstation-functions.php';

function wbAccess(): void
{
    requirePermission('workstation.view');
    requirePermission('claims.view');
    requirePermission('patients.view');
}

function wbBuckets(): array
{
    return wsQuery("
        SELECT *
        FROM rcm_buckets
        WHERE status = 'active'
        ORDER BY id
    ")->fetchAll();
}

function wbAutomaticBucket(): string
{
    return "CASE
        WHEN c.status = 'paid'
            THEN 'paid'

        WHEN c.status = 'partially_paid'
            THEN 'partially_paid'

        WHEN c.status = 'rejected'
            THEN 'rejected'

        WHEN c.status = 'accepted'
            THEN 'accepted'

        WHEN c.status = 'submitted'
            THEN 'submitted'

        WHEN c.status = 'denied'
            THEN 'pending_followup'

        WHEN c.status IN (
            'draft', 'needs_review', 'ready'
        )
            THEN 'pending_followup'

        ELSE 'payment_pending'
    END";
}

function wbBaseSql(): string
{
    $automatic = wbAutomaticBucket();

    return "
        FROM claims c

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

        LEFT JOIN rcm_work_items wi
            ON wi.claim_id = c.id
            AND wi.organization_id = c.organization_id
            AND wi.practice_id = c.practice_id

        LEFT JOIN rcm_buckets mb
            ON mb.id = wi.bucket_id
            AND mb.status = 'active'

        LEFT JOIN rcm_buckets ab
            ON ab.bucket_slug = ($automatic)
            AND ab.status = 'active'

        LEFT JOIN users u
            ON u.id = wi.assigned_to
    ";
}

function wbFilters(array $input): array
{
    $from = trim((string)($input['from'] ?? ''));
    $to = trim((string)($input['to'] ?? ''));

    if ($from !== '' && wsDate($from) !== $from) {
        throw new InvalidArgumentException(
            'Invalid starting date.'
        );
    }

    if ($to !== '' && wsDate($to) !== $to) {
        throw new InvalidArgumentException(
            'Invalid ending date.'
        );
    }

    if ($from && $to && $from > $to) {
        throw new InvalidArgumentException(
            'Starting date cannot exceed ending date.'
        );
    }

    return [
        'bucket' => max(0, (int)($input['bucket'] ?? 0)),
        'practice' => max(0, (int)($input['practice'] ?? 0)),
        'payer' => max(0, (int)($input['payer'] ?? 0)),
        'employee' => max(0, (int)($input['employee'] ?? 0)),
        'from' => $from,
        'to' => $to
    ];
}

function wbRows(
    array $filters,
    int $limit = 200,
    int $offset = 0,
    array $selected = []
): array
{
    wbAccess();

    [$scope, $params] = wsScope('c');

    $where = "$scope AND c.status <> 'void'";

    if ($filters['bucket'] > 0) {
        $where .= "
            AND COALESCE(mb.id, ab.id) = ?
        ";

        $params[] = $filters['bucket'];
    }

    if ($filters['practice'] > 0) {
        $where .= ' AND c.practice_id = ?';
        $params[] = $filters['practice'];
    }

    if ($filters['payer'] > 0) {
        $where .= ' AND py.id = ?';
        $params[] = $filters['payer'];
    }

    if ($filters['employee'] > 0) {
        $where .= ' AND wi.assigned_to = ?';
        $params[] = $filters['employee'];
    }

    if ($filters['from'] !== '') {
        $where .= ' AND c.service_date >= ?';
        $params[] = $filters['from'];
    }

    if ($filters['to'] !== '') {
        $where .= ' AND c.service_date <= ?';
        $params[] = $filters['to'];
    }

    if ($selected) {

        $selected = array_values(
            array_unique(
                array_filter(
                    array_map('intval', $selected),
                    fn($id) => $id > 0
                )
            )
        );

        if (!$selected || count($selected) > 1000) {
            throw new InvalidArgumentException(
                'Invalid claim selection.'
            );
        }

        $marks = implode(
            ',',
            array_fill(0, count($selected), '?')
        );

        $where .= " AND c.id IN ($marks)";

        $params = array_merge($params, $selected);
    }

    $limit = max(1, min(10001, $limit));
    $offset = max(0, $offset);

    $base = wbBaseSql();

    return wsQuery("
        SELECT
            c.id,
            c.practice_id,
            c.claim_number,
            c.service_date,
            c.status AS claim_status,
            c.total_billed,
            c.total_paid,
            c.total_adjustment,
            c.patient_responsibility,
            c.outstanding_balance,

            p.id AS patient_id,
            p.patient_number,
            CONCAT_WS(
                ' ', p.first_name, p.last_name
            ) AS patient_name,
            p.date_of_birth,

            pr.practice_name,

            CONCAT_WS(
                ' ', pv.first_name, pv.last_name
            ) AS provider_name,

            py.payer_name,
            pi.member_id,

            wi.assigned_to,
            wi.notes,
            wi.next_followup_date,
            wi.updated_at AS work_updated_at,

            u.full_name AS employee_name,

            COALESCE(mb.id, ab.id) AS bucket_id,

            COALESCE(
                mb.bucket_name,
                ab.bucket_name
            ) AS bucket_name,

            COALESCE(
                mb.color,
                ab.color
            ) AS bucket_color,

            CASE
                WHEN mb.id IS NOT NULL
                    THEN 'Manual'
                ELSE 'Automatic'
            END AS bucket_source,

            (
                SELECT GROUP_CONCAT(
                    DISTINCT cl.code_snapshot
                    SEPARATOR ', '
                )
                FROM claim_lines cl
                WHERE cl.organization_id =
                    c.organization_id
                AND cl.claim_id = c.id
            ) AS procedure_codes

        $base

        WHERE $where

        ORDER BY
            c.service_date DESC,
            c.id DESC

        LIMIT $limit OFFSET $offset

    ", $params)->fetchAll();
}

function wbCounts(): array
{
    wbAccess();

    [$scope, $params] = wsScope('c');

    $base = wbBaseSql();

    $rows = wsQuery("
        SELECT
            COALESCE(mb.id, ab.id) AS bucket_id,
            COUNT(*) AS total_claims,
            SUM(c.outstanding_balance) AS balance

        $base

        WHERE $scope
        AND c.status <> 'void'

        GROUP BY COALESCE(mb.id, ab.id)

    ", $params)->fetchAll();

    $result = [];

    foreach ($rows as $row) {
        $result[(int)$row['bucket_id']] = $row;
    }

    return $result;
}

function wbPractices(): array
{
    return patientPractices();
}

function wbPayers(): array
{
    $user = requireLogin();

    return wsQuery("
        SELECT id, payer_name
        FROM payers
        WHERE organization_id = ?
        ORDER BY payer_name
    ", [
        $user['organization_id']
    ])->fetchAll();
}

function wbEmployees(int $practiceId = 0): array
{
    $user = requireLogin();

    $params = [
        $user['organization_id']
    ];

    $practiceFilter = '';

    if ($practiceId > 0) {

        if (!canAccessPractice($practiceId)) {
            return [];
        }

        $practiceFilter = "
            AND (
                r.role_slug = 'admin'

                OR EXISTS (
                    SELECT 1
                    FROM practice_assignments pa
                    WHERE pa.organization_id =
                        om.organization_id
                    AND pa.user_id = u.id
                    AND pa.practice_id = ?
                )
            )
        ";

        $params[] = $practiceId;
    }

    return wsQuery("
        SELECT DISTINCT
            u.id,
            u.full_name

        FROM users u

        INNER JOIN organization_members om
            ON om.user_id = u.id

        INNER JOIN user_roles ur
            ON ur.user_id = u.id
            AND ur.organization_id =
                om.organization_id

        INNER JOIN roles r
            ON r.id = ur.role_id

        WHERE om.organization_id = ?
        AND om.status = 'active'
        AND u.status = 'active'

        AND r.role_slug IN (
            'admin',
            'medical_biller',
            'medical_coder',
            'ar_specialist',
            'payment_poster',
            'rcm_manager'
        )

        $practiceFilter

        ORDER BY u.full_name

    ", $params)->fetchAll();
}

function wbClaim(int $claimId): ?array
{
    if ($claimId < 1) {
        return null;
    }

    $rows = wbRows(
        wbFilters([]),
        1,
        0,
        [$claimId]
    );

    return $rows[0] ?? null;
}

function wbAudit(
    string $action,
    ?int $recordId,
    string $description
): void
{
    $user = requireLogin();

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
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ", [
        $user['organization_id'],
        $user['id'],
        $action,
        'workstation',
        $recordId,
        $description,
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}

function wbSave(array $input): void
{
    global $pdo;

    wbAccess();

    requirePermission('workstation.manage');

    $user = requireLogin();

    $claimId = (int)($input['claim_id'] ?? 0);
    $bucketId = (int)($input['bucket_id'] ?? 0);
    $employeeId = (int)($input['assigned_to'] ?? 0);

    $notes = trim(
        (string)($input['notes'] ?? '')
    );

    $followup = trim(
        (string)($input['next_followup_date'] ?? '')
    );

    if ($claimId < 1 || $bucketId < 1) {
        throw new InvalidArgumentException(
            'Select a valid claim and bucket.'
        );
    }

    if ($notes === '' || strlen($notes) > 5000) {
        throw new InvalidArgumentException(
            'Enter a work note of 1 to 5000 bytes.'
        );
    }

    if (
        $followup !== '' &&
        wsDate($followup) !== $followup
    ) {
        throw new InvalidArgumentException(
            'Invalid follow-up date.'
        );
    }

    $pdo->beginTransaction();

    try {

        [$scope, $params] = wsScope('c');

        $params[] = $claimId;

        $claim = wsQuery("
            SELECT
                c.id,
                c.organization_id,
                c.practice_id,
                c.status,
                c.outstanding_balance

            FROM claims c

            WHERE $scope
            AND c.id = ?
            AND c.status <> 'void'

            FOR UPDATE

        ", $params)->fetch();

        if (!$claim) {
            throw new InvalidArgumentException(
                'Claim is unavailable.'
            );
        }

        $bucket = wsQuery("
            SELECT *
            FROM rcm_buckets
            WHERE id = ?
            AND status = 'active'
        ", [$bucketId])->fetch();

        if (!$bucket) {
            throw new InvalidArgumentException(
                'Invalid work bucket.'
            );
        }

        // Prevent misleading financial classifications.

        if (
            $bucket['bucket_slug'] === 'paid' &&
            $claim['status'] !== 'paid'
        ) {
            throw new InvalidArgumentException(
                'Claim must be financially paid first.'
            );
        }

        if (
            $bucket['bucket_slug'] === 'partially_paid' &&
            $claim['status'] !== 'partially_paid'
        ) {
            throw new InvalidArgumentException(
                'Claim is not partially paid.'
            );
        }

        if ($employeeId > 0) {

            $allowedEmployees = array_map(
                'intval',
                array_column(
                    wbEmployees(
                        (int)$claim['practice_id']
                    ),
                    'id'
                )
            );

            if (!in_array(
                $employeeId,
                $allowedEmployees,
                true
            )) {
                throw new InvalidArgumentException(
                    'Employee has no access to this practice.'
                );
            }
        }

        $previous = wsQuery("
            SELECT bucket_id
            FROM rcm_work_items
            WHERE organization_id = ?
            AND claim_id = ?
            FOR UPDATE
        ", [
            $user['organization_id'],
            $claimId
        ])->fetch();

        wsQuery("
            INSERT INTO rcm_work_items (
                organization_id,
                practice_id,
                claim_id,
                bucket_id,
                assigned_to,
                notes,
                next_followup_date,
                updated_by
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)

            ON DUPLICATE KEY UPDATE

                bucket_id = VALUES(bucket_id),
                assigned_to = VALUES(assigned_to),
                notes = VALUES(notes),
                next_followup_date =
                    VALUES(next_followup_date),
                updated_by = VALUES(updated_by)

        ", [
            $user['organization_id'],
            $claim['practice_id'],
            $claimId,
            $bucketId,
            $employeeId ?: null,
            $notes,
            $followup ?: null,
            $user['id']
        ]);

        wsQuery("
            INSERT INTO rcm_bucket_history (
                organization_id,
                claim_id,
                previous_bucket_id,
                new_bucket_id,
                notes,
                changed_by
            )
            VALUES (?, ?, ?, ?, ?, ?)
        ", [
            $user['organization_id'],
            $claimId,
            $previous
                ? $previous['bucket_id']
                : null,
            $bucketId,
            $notes,
            $user['id']
        ]);

        wbAudit(
            'bucket_updated',
            $claimId,
            'Claim work bucket updated.'
        );

        $pdo->commit();

    } catch (Throwable $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $ex;
    }
}

function wbHistory(int $claimId): array
{
    if (!wbClaim($claimId)) {
        return [];
    }

    $user = requireLogin();

    return wsQuery("
        SELECT
            h.*,
            oldb.bucket_name AS previous_bucket,
            newb.bucket_name AS new_bucket,
            u.full_name AS employee_name

        FROM rcm_bucket_history h

        LEFT JOIN rcm_buckets oldb
            ON oldb.id = h.previous_bucket_id

        INNER JOIN rcm_buckets newb
            ON newb.id = h.new_bucket_id

        INNER JOIN users u
            ON u.id = h.changed_by

        WHERE h.organization_id = ?
        AND h.claim_id = ?

        ORDER BY h.id DESC

        LIMIT 100

    ", [
        $user['organization_id'],
        $claimId
    ])->fetchAll();
}