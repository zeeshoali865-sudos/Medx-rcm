<?php

declare(strict_types=1);

require_once __DIR__ . '/patient-functions.php';

function paQuery(
    string $sql,
    array $params = []
): PDOStatement {

    global $pdo;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt;
}

function paMoney($amount): string
{
    return '$' . number_format((float) $amount, 2);
}

function paLabel(string $value): string
{
    return ucwords(str_replace('_', ' ', $value));
}

function paPatient(int $id): array
{
    requirePermission('patients.view');

    $patient = getPatient($id);

    if (
        !$patient ||
        !canAccessPractice((int) $patient['practice_id'])
    ) {
        http_response_code(404);
        exit('Patient account not found.');
    }

    return $patient;
}

function paParams(array $patient): array
{
    return [
        (int) $patient['organization_id'],
        (int) $patient['practice_id'],
        (int) $patient['id']
    ];
}

function paClinicalCategories(): array
{
    return [
        'medical_records',
        'office_notes',
        'progress_notes',
        'lab_reports',
        'radiology',
        'operative_reports',
        'prescription',
        'discharge_summary'
    ];
}

function paCanViewDocument(string $category): bool
{
    if (in_array(
        $category,
        paClinicalCategories(),
        true
    )) {
        return hasPermission('medical_records.view');
    }

    if (!hasPermission('documents.view')) {
        return false;
    }

    if ($category === 'authorization') {
        return hasPermission('authorizations.view');
    }

    if ($category === 'referral') {
        return hasPermission('referrals.view');
    }

    $financialOnly =
        hasPermission('payments.manage') &&
        !hasPermission('medical_records.view') &&
        !hasPermission('documents.manage');

    if ($financialOnly) {

        return in_array(
            $category,
            [
                'insurance_card',
                'eob',
                'remittance',
                'statements'
            ],
            true
        );
    }

    return true;
}

function paTabs(): array
{
    $tabs = [
        'overview' => [
            'Overview',
            'layout-dashboard',
            'patients.view'
        ],
        'insurance' => [
            'Insurance',
            'credit-card',
            'patients.view'
        ],
        'documents' => [
            'Documents',
            'folder-open',
            'documents.view'
        ],
        'medical-records' => [
            'Medical Records',
            'clipboard-list',
            'medical_records.view'
        ],
        'authorizations' => [
            'Authorization',
            'shield-check',
            'authorizations.view'
        ],
        'referrals' => [
            'Referrals',
            'file-check',
            'referrals.view'
        ],
        'billing' => [
            'Billing History',
            'wallet',
            'claims.view'
        ],
        'notes' => [
            'Account Notes',
            'notebook-pen',
            'patient_notes.view'
        ],
        'timeline' => [
            'Timeline',
            'history',
            'patient_timeline.view'
        ]
    ];

    return array_filter(
        $tabs,
        fn($tab) => hasPermission($tab[2])
    );
}

function paInsurance(array $patient): array
{
    return paQuery(
        "SELECT i.*, py.payer_name, py.payer_type
         FROM patient_insurances i
         INNER JOIN payers py
             ON py.id = i.payer_id
             AND py.organization_id = i.organization_id
         WHERE i.organization_id = ?
         AND i.practice_id = ?
         AND i.patient_id = ?
         ORDER BY FIELD(
             i.insurance_priority,
             'primary',
             'secondary',
             'tertiary'
         ), i.id DESC",
        paParams($patient)
    )->fetchAll();
}

function paDocuments(
    array $patient,
    bool $clinicalOnly = false
): array {

    $rows = paQuery(
        "SELECT d.*,
                dc.category_name,
                dc.category_slug,
                dc.icon,
                v.original_filename,
                v.mime_type,
                v.file_size,
                v.version_number,
                u.full_name AS uploaded_by_name

         FROM patient_documents d

         INNER JOIN document_categories dc
             ON dc.id = d.category_id

         LEFT JOIN patient_document_versions v
             ON v.document_id = d.id
             AND v.organization_id = d.organization_id
             AND v.practice_id = d.practice_id
             AND v.patient_id = d.patient_id
             AND v.version_number = (
                 SELECT MAX(v2.version_number)
                 FROM patient_document_versions v2
                 WHERE v2.document_id = d.id
                 AND v2.organization_id = d.organization_id
                 AND v2.practice_id = d.practice_id
                 AND v2.patient_id = d.patient_id
             )

         INNER JOIN users u
             ON u.id = d.uploaded_by

         WHERE d.organization_id = ?
         AND d.practice_id = ?
         AND d.patient_id = ?
         AND d.status = 'active'

         ORDER BY dc.sort_order, d.created_at DESC",

        paParams($patient)

    )->fetchAll();

    return array_values(array_filter(
        $rows,
        function ($row) use ($clinicalOnly) {

            $clinical = in_array(
                $row['category_slug'],
                paClinicalCategories(),
                true
            );

            return paCanViewDocument(
                $row['category_slug']
            ) && (!$clinicalOnly || $clinical);
        }
    ));
}

function paAuthorizations(array $patient): array
{
    requirePermission('authorizations.view');

    return paQuery(
        "SELECT a.*,
                py.payer_name,

                (
                    SELECT COUNT(DISTINCT au.claim_id)
                    FROM authorization_usage au
                    WHERE au.authorization_id = a.id
                    AND au.organization_id = a.organization_id
                    AND au.practice_id = a.practice_id
                    AND au.patient_id = a.patient_id
                    AND au.status = 'consumed'
                ) AS used_visits

         FROM patient_authorizations a

         INNER JOIN patient_insurances pi
             ON pi.id = a.insurance_id
             AND pi.organization_id = a.organization_id
             AND pi.practice_id = a.practice_id
             AND pi.patient_id = a.patient_id

         INNER JOIN payers py
             ON py.id = pi.payer_id
             AND py.organization_id = pi.organization_id

         WHERE a.organization_id = ?
         AND a.practice_id = ?
         AND a.patient_id = ?

         ORDER BY a.created_at DESC",

        paParams($patient)

    )->fetchAll();
}

function paReferrals(array $patient): array
{
    requirePermission('referrals.view');

    return paQuery(
        "SELECT r.*,

                (
                    SELECT COALESCE(SUM(ru.used_visits), 0)
                    FROM referral_usage ru
                    WHERE ru.referral_id = r.id
                    AND ru.organization_id = r.organization_id
                    AND ru.practice_id = r.practice_id
                    AND ru.patient_id = r.patient_id
                    AND ru.status = 'consumed'
                ) AS used_visits

         FROM patient_referrals r

         WHERE r.organization_id = ?
         AND r.practice_id = ?
         AND r.patient_id = ?

         ORDER BY r.created_at DESC",

        paParams($patient)

    )->fetchAll();
}

function paFinancialSummary(array $patient): array
{
    requirePermission('claims.view');

    return paQuery(
        "SELECT
            COUNT(*) AS total_claims,
            COALESCE(SUM(total_billed), 0) AS billed,
            COALESCE(SUM(total_paid), 0) AS paid,
            COALESCE(SUM(total_adjustment), 0) AS adjustments,
            COALESCE(SUM(outstanding_balance), 0) AS balance

         FROM claims

         WHERE organization_id = ?
         AND practice_id = ?
         AND patient_id = ?
         AND status IN (
             'submitted',
             'accepted',
             'rejected',
             'denied',
             'partially_paid',
             'paid'
         )",

        paParams($patient)

    )->fetch();
}

function paClaims(array $patient): array
{
    requirePermission('claims.view');

    return paQuery(
        "SELECT c.id,
                c.claim_number,
                c.service_date,
                c.total_billed,
                c.total_paid,
                c.total_adjustment,
                c.outstanding_balance,
                c.status,
                CONCAT(
                    pv.first_name,
                    ' ',
                    pv.last_name
                ) AS provider_name

         FROM claims c

         INNER JOIN providers pv
             ON pv.id = c.provider_id
             AND pv.organization_id = c.organization_id
             AND pv.practice_id = c.practice_id

         WHERE c.organization_id = ?
         AND c.practice_id = ?
         AND c.patient_id = ?

         ORDER BY c.service_date DESC, c.id DESC

         LIMIT 200",

        paParams($patient)

    )->fetchAll();
}

function paNotes(array $patient): array
{
    requirePermission('patient_notes.view');

    $rows = paQuery(
        "SELECT n.*, u.full_name AS author_name
         FROM patient_notes n
         INNER JOIN users u
             ON u.id = n.created_by
         WHERE n.organization_id = ?
         AND n.practice_id = ?
         AND n.patient_id = ?
         AND n.status = 'active'
         ORDER BY n.is_pinned DESC, n.created_at DESC
         LIMIT 100",

        paParams($patient)

    )->fetchAll();

    if (!hasPermission('medical_records.view')) {

        $rows = array_filter(
            $rows,
            fn($row) => in_array(
                $row['note_type'],
                [
                    'billing',
                    'insurance',
                    'payment'
                ],
                true
            )
        );
    }

    return array_values($rows);
}

function paTimeline(array $patient): array
{
    requirePermission('patient_timeline.view');

    $rows = paQuery(
        "SELECT t.*, u.full_name AS employee_name
         FROM patient_activity_timeline t
         LEFT JOIN users u
             ON u.id = t.performed_by
         WHERE t.organization_id = ?
         AND t.practice_id = ?
         AND t.patient_id = ?
         ORDER BY t.created_at DESC
         LIMIT 100",

        paParams($patient)

    )->fetchAll();

    return array_values(array_filter(
        $rows,
        function ($row) {

            $permissions = [
                'document' => 'medical_records.view',
                'authorization' => 'authorizations.view',
                'referral' => 'referrals.view',
                'note' => 'medical_records.view',
                'coding' => 'coding.manage',
                'charge' => 'charges.manage',
                'claim' => 'claims.view',
                'payment' => 'payments.manage',
                'denial' => 'denials.manage',
                'ar' => 'ar.manage'
            ];

            $type = $row['activity_type'];

            return isset($permissions[$type])
                ? hasPermission($permissions[$type])
                : hasPermission('patients.view');
        }
    ));
}

function paTimelineAdd(
    array $patient,
    string $type,
    string $title,
    string $description,
    ?string $module = null,
    ?int $recordId = null
): void {

    $user = requireLogin();

    paPatient((int) $patient['id']);

    paQuery(
        "INSERT INTO patient_activity_timeline (
            organization_id,
            practice_id,
            patient_id,
            activity_type,
            activity_title,
            activity_description,
            source_module,
            source_record_id,
            performed_by
         ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",

        array_merge(
            paParams($patient),
            [
                $type,
                $title,
                $description,
                $module,
                $recordId,
                $user['id']
            ]
        )
    );
}

function paFileSize($bytes): string
{
    $bytes = (float) $bytes;

    if ($bytes >= 1048576) {
        return number_format(
            $bytes / 1048576,
            2
        ) . ' MB';
    }

    return number_format(
        $bytes / 1024,
        1
    ) . ' KB';
}