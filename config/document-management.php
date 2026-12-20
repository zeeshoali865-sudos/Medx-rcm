<?php

declare(strict_types=1);

require_once __DIR__ . '/document-functions.php';

function dmGet(int $id, bool $lock = false): array
{
    $user = requireLogin();

    $sql = "
        SELECT d.*,
               c.category_name,
               c.category_slug,
               u.full_name AS uploader_name,
               verifier.full_name AS verifier_name
        FROM patient_documents d
        INNER JOIN document_categories c
            ON c.id = d.category_id
        INNER JOIN users u
            ON u.id = d.uploaded_by
        LEFT JOIN users verifier
            ON verifier.id = d.verified_by
        WHERE d.id = ?
        AND d.organization_id = ?
    ";

    if ($lock) {
        $sql .= " FOR UPDATE";
    }

    $record = paQuery(
        $sql,
        [$id, $user['organization_id']]
    )->fetch();

    if (!$record) {
        http_response_code(404);
        exit('Document not found.');
    }

    $patient = paPatient(
        (int) $record['patient_id']
    );

    if (
        (int) $patient['practice_id'] !==
        (int) $record['practice_id'] ||
        !paCanViewDocument($record['category_slug'])
    ) {
        http_response_code(403);
        exit('Access denied.');
    }

    if (
        $record['status'] === 'archived' &&
        !docCanManage($record['category_slug'])
    ) {
        http_response_code(404);
        exit('Document unavailable.');
    }

    return $record;
}

function dmCanVerify(array $record): bool
{
    return
        hasPermission('documents.verify') &&
        docCanManage($record['category_slug']) &&
        $record['status'] === 'active';
}

function dmAction(int $id, string $action): void
{
    global $pdo;

    $user = requireLogin();

    if (!in_array(
        $action,
        ['verify', 'reject', 'archive', 'restore'],
        true
    )) {
        throw new RuntimeException(
            'Invalid document action.'
        );
    }

    // Authorize before acquiring database locks.
    dmGet($id);

    try {

        $pdo->beginTransaction();

        $record = dmGet($id, true);

        $patient = paPatient(
            (int) $record['patient_id']
        );

        if (in_array(
            $action,
            ['verify', 'reject'],
            true
        )) {

            if (!dmCanVerify($record)) {
                throw new RuntimeException(
                    'Verification access denied.'
                );
            }

            $status = $action === 'verify'
                ? 'verified'
                : 'rejected';

            if (
                $record['verification_status'] === $status
            ) {
                throw new RuntimeException(
                    'Document already has this status.'
                );
            }

            paQuery(
                "UPDATE patient_documents
                 SET verification_status = ?,
                     verified_by = ?,
                     verified_at = UTC_TIMESTAMP()
                 WHERE id = ?
                 AND organization_id = ?
                 AND practice_id = ?
                 AND patient_id = ?",
                [
                    $status,
                    $user['id'],
                    $id,
                    ...paParams($patient)
                ]
            );

            $title = 'Document ' . ucfirst($status);

        } else {

            if (!docCanManage(
                $record['category_slug']
            )) {
                throw new RuntimeException(
                    'Document management access denied.'
                );
            }

            $status = $action === 'archive'
                ? 'archived'
                : 'active';

            if ($record['status'] === $status) {
                throw new RuntimeException(
                    'Document already has this status.'
                );
            }

            paQuery(
                "UPDATE patient_documents
                 SET status = ?
                 WHERE id = ?
                 AND organization_id = ?
                 AND practice_id = ?
                 AND patient_id = ?",
                [
                    $status,
                    $id,
                    ...paParams($patient)
                ]
            );

            $title = $action === 'archive'
                ? 'Document Archived'
                : 'Document Restored';
        }

        docAudit(
            $patient,
            $id,
            $action
        );

        paTimelineAdd(
            $patient,
            'document',
            $title,
            $record['category_name']
                . ' status updated.',
            'documents',
            $id
        );

        $pdo->commit();

    } catch (Throwable $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $ex;
    }
}

function dmVersions(int $id): array
{
    $record = dmGet($id);

    return paQuery(
        "SELECT v.version_number,
                v.original_filename,
                v.mime_type,
                v.file_size,
                v.version_notes,
                v.created_at,
                u.full_name AS employee_name
         FROM patient_document_versions v
         INNER JOIN users u
             ON u.id = v.uploaded_by
         WHERE v.document_id = ?
         AND v.organization_id = ?
         AND v.practice_id = ?
         AND v.patient_id = ?
         ORDER BY v.version_number DESC",
        [
            $id,
            $record['organization_id'],
            $record['practice_id'],
            $record['patient_id']
        ]
    )->fetchAll();
}

function dmHistory(int $id): array
{
    requirePermission('document_audit.view');

    $record = dmGet($id);

    return paQuery(
        "SELECT l.access_type,
                l.ip_address,
                l.created_at,
                u.full_name AS employee_name
         FROM document_access_logs l
         INNER JOIN users u
             ON u.id = l.accessed_by
         WHERE l.document_id = ?
         AND l.organization_id = ?
         AND l.practice_id = ?
         AND l.patient_id = ?
         ORDER BY l.created_at DESC, l.id DESC
         LIMIT 200",
        [
            $id,
            $record['organization_id'],
            $record['practice_id'],
            $record['patient_id']
        ]
    )->fetchAll();
}

function dmStatus(string $status): string
{
    $class = match ($status) {

        'verified', 'active' => 'green',

        'pending' => 'amber',

        'rejected', 'archived' => 'red',

        default => 'blue'
    };

    return '<span class="dm-badge dm-'
        . e($class) . '">'
        . e(paLabel($status))
        . '</span>';
}

function dmDateTime(?string $value): string
{
    if (!$value) {
        return '—';
    }

    return (new DateTimeImmutable(
        $value,
        new DateTimeZone('UTC')
    ))->format('m/d/Y h:i A') . ' UTC';
}