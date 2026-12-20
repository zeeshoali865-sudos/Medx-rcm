<?php

declare(strict_types=1);

require_once __DIR__ . '/document-management.php';

function icPatient(int $patientId): array
{
    requireLogin();
    requirePermission('patients.view');

    if (!paCanViewDocument('insurance_card')) {
        http_response_code(403);
        exit('Insurance card access denied.');
    }

    return paPatient($patientId);
}

function icPolicies(array $patient): array
{
    return paQuery(
        "SELECT i.*, p.payer_name, p.payer_code
         FROM patient_insurances i
         INNER JOIN payers p
             ON p.id = i.payer_id
             AND p.organization_id = i.organization_id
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

function icPolicy(
    array $patient,
    int $insuranceId
): ?array {

    foreach (icPolicies($patient) as $policy) {

        if ((int) $policy['id'] === $insuranceId) {
            return $policy;
        }
    }

    return null;
}

function icCards(
    array $patient,
    int $insuranceId
): array {

    if (!paCanViewDocument('insurance_card')) {
        http_response_code(403);
        exit('Access denied.');
    }

    if (!icPolicy($patient, $insuranceId)) {
        http_response_code(404);
        exit('Insurance policy not found.');
    }

    $rows = paQuery(
        "SELECT d.id,
                d.document_title,
                d.card_side,
                d.verification_status,
                d.created_at,
                v.mime_type,
                v.file_size,
                v.version_number,
                v.original_filename
         FROM patient_documents d
         INNER JOIN document_categories c
             ON c.id = d.category_id
         INNER JOIN patient_document_versions v
             ON v.document_id = d.id
             AND v.organization_id = d.organization_id
             AND v.practice_id = d.practice_id
             AND v.patient_id = d.patient_id
         WHERE d.organization_id = ?
         AND d.practice_id = ?
         AND d.patient_id = ?
         AND d.insurance_id = ?
         AND c.category_slug = 'insurance_card'
         AND d.status = 'active'
         AND d.card_side IN ('front', 'back')
         ORDER BY d.id DESC, v.version_number DESC",
        [
            ...paParams($patient),
            $insuranceId
        ]
    )->fetchAll();

    $cards = [
        'front' => null,
        'back' => null
    ];

    foreach ($rows as $row) {

        $side = $row['card_side'];

        if ($cards[$side] === null) {
            $cards[$side] = $row;
        }
    }

    return $cards;
}

function icArchivedCards(
    array $patient,
    int $insuranceId
): array {

    if (!docCanManage('insurance_card')) {
        return [];
    }

    if (!icPolicy($patient, $insuranceId)) {
        return [];
    }

    return paQuery(
        "SELECT d.id,
                d.document_title,
                d.card_side,
                d.verification_status,
                d.created_at
         FROM patient_documents d
         INNER JOIN document_categories c
             ON c.id = d.category_id
         WHERE d.organization_id = ?
         AND d.practice_id = ?
         AND d.patient_id = ?
         AND d.insurance_id = ?
         AND c.category_slug = 'insurance_card'
         AND d.status = 'archived'
         ORDER BY d.id DESC",
        [
            ...paParams($patient),
            $insuranceId
        ]
    )->fetchAll();
}

function icMoney($value): string
{
    return $value === null
        ? '—'
        : '$' . number_format((float) $value, 2);
}

function icUploadUrl(
    int $patientId,
    int $insuranceId,
    string $side
): string {

    return BASE_URL
        . 'modules/documents/upload.php?'
        . http_build_query([
            'patient_id' => $patientId,
            'insurance_id' => $insuranceId,
            'category' => 'insurance_card',
            'side' => $side
        ]);
}