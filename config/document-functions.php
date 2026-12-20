<?php

declare(strict_types=1);

require_once __DIR__ . '/patient-account-functions.php';

define('MEDX_DOCUMENT_PATH', getenv('MEDX_DOCUMENT_PATH') ?: (PHP_OS_FAMILY === 'Windows' ? 'C:/xampp/medx-private/patient-documents' : dirname(__DIR__, 2) . '/medx-private/patient-documents'));

const MEDX_DOCUMENT_MAX_SIZE = 10485760;

function docCanManage(string $category): bool
{
    if (!paCanViewDocument($category)) {
        return false;
    }

    if (in_array(
        $category,
        paClinicalCategories(),
        true
    )) {
        return hasPermission('medical_records.manage');
    }

    if (!hasPermission('documents.manage')) {
        return false;
    }

    if ($category === 'authorization') {
        return hasPermission('authorizations.manage');
    }

    if ($category === 'referral') {
        return hasPermission('referrals.manage');
    }

    return true;
}

function docCategories(): array
{
    $rows = paQuery(
        "SELECT *
         FROM document_categories
         WHERE status = 'active'
         ORDER BY sort_order"
    )->fetchAll();

    return array_values(array_filter(
        $rows,
        fn($row) => docCanManage($row['category_slug'])
    ));
}

function docStorage(): string
{
    $path = MEDX_DOCUMENT_PATH;

    if (!is_dir($path) && !mkdir($path, 0700, true) && !is_dir($path)) {
        throw new RuntimeException(
            'Private document folder does not exist.'
        );
    }

    $resolved = realpath($path);
    $webroot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: realpath(dirname(__DIR__));
    if (!$resolved || ($webroot && ($resolved === $webroot || strpos($resolved, $webroot . DIRECTORY_SEPARATOR) === 0))) {
        throw new RuntimeException('Document storage must be outside the web root.');
    }
    if (!is_writable($path)) {
        throw new RuntimeException(
            'Private document folder is not writable.'
        );
    }

    return $path;
}

function docAudit(
    array $patient,
    int $documentId,
    string $action
): void {

    $user = requireLogin();

    paQuery(
        "INSERT INTO document_access_logs (
            organization_id,
            practice_id,
            patient_id,
            document_id,
            accessed_by,
            access_type,
            ip_address
        ) VALUES (?, ?, ?, ?, ?, ?, ?)",
        array_merge(
            paParams($patient),
            [
                $documentId,
                $user['id'],
                $action,
                $_SERVER['REMOTE_ADDR'] ?? null
            ]
        )
    );
}

function docGet(int $id): array
{
    $user = requireLogin();

    $document = paQuery(
        "SELECT d.*,
                c.category_name,
                c.category_slug,
                v.original_filename,
                v.stored_filename,
                v.mime_type,
                v.file_extension,
                v.file_size,
                v.file_hash,
                v.version_number
         FROM patient_documents d
         INNER JOIN document_categories c
             ON c.id = d.category_id
         INNER JOIN patient_document_versions v
             ON v.document_id = d.id
             AND v.organization_id = d.organization_id
             AND v.practice_id = d.practice_id
             AND v.patient_id = d.patient_id
         WHERE d.id = ?
         AND d.organization_id = ?
         AND d.status = 'active'
         ORDER BY v.version_number DESC
         LIMIT 1",
        [
            $id,
            $user['organization_id']
        ]
    )->fetch();

    if (!$document) {
        http_response_code(404);
        exit('Document not found.');
    }

    $patient = paPatient(
        (int) $document['patient_id']
    );

    if (
        (int) $patient['practice_id'] !==
        (int) $document['practice_id'] ||
        !paCanViewDocument($document['category_slug'])
    ) {
        http_response_code(403);
        exit('Access denied.');
    }

    return $document;
}

function docValidateFile(array $file): array
{
    if (
        ($file['error'] ?? UPLOAD_ERR_NO_FILE)
        !== UPLOAD_ERR_OK
    ) {
        throw new RuntimeException(
            'File upload failed. Check the file size.'
        );
    }

    $temp = $file['tmp_name'] ?? '';

    if (!is_uploaded_file($temp)) {
        throw new RuntimeException(
            'Invalid uploaded file.'
        );
    }

    $size = filesize($temp);

    if (
        $size === false ||
        $size < 1 ||
        $size > MEDX_DOCUMENT_MAX_SIZE
    ) {
        throw new RuntimeException(
            'Maximum allowed file size is 10 MB.'
        );
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($temp);

    $allowed = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png'
    ];

    if (!isset($allowed[$mime])) {
        throw new RuntimeException(
            'Only PDF, JPG and PNG files are allowed.'
        );
    }

    if ($mime === 'application/pdf') {

        $signature = file_get_contents(
            $temp,
            false,
            null,
            0,
            5
        );

        if ($signature !== '%PDF-') {
            throw new RuntimeException(
                'Invalid PDF file.'
            );
        }

    } else {

        $image = @getimagesize($temp);

        if (
            !$image ||
            ($image['mime'] ?? '') !== $mime
        ) {
            throw new RuntimeException(
                'Invalid image file.'
            );
        }
    }

    $original = basename(
        str_replace('\\', '/', $file['name'])
    );

    $original = preg_replace(
        '/[\x00-\x1F\x7F]/',
        '',
        $original
    );

    $hash = hash_file('sha256', $temp);

    if ($hash === false) {
        throw new RuntimeException(
            'Unable to calculate file checksum.'
        );
    }

    return [
        'temp' => $temp,
        'original' => mb_substr($original, 0, 255),
        'mime' => $mime,
        'extension' => $allowed[$mime],
        'size' => $size,
        'hash' => $hash
    ];
}

function docUpload(
    array $patient,
    array $input,
    array $file
): int {

    global $pdo;

    $user = requireLogin();

    $patient = paPatient((int) $patient['id']);

    $categoryId = (int) ($input['category_id'] ?? 0);

    $category = paQuery(
        "SELECT *
         FROM document_categories
         WHERE id = ?
         AND status = 'active'",
        [$categoryId]
    )->fetch();

    if (
        !$category ||
        !docCanManage($category['category_slug'])
    ) {
        throw new RuntimeException(
            'Invalid or unauthorized category.'
        );
    }

    $title = trim(
        (string) ($input['document_title'] ?? '')
    );

    $description = trim(
        (string) ($input['description'] ?? '')
    );

    $date = trim(
        (string) ($input['document_date'] ?? '')
    );

    if ($title === '' || mb_strlen($title) > 200) {
        throw new RuntimeException(
            'Enter a valid document title.'
        );
    }

    if (mb_strlen($description) > 5000) {
        throw new RuntimeException(
            'Description is too long.'
        );
    }

    if ($date !== '' && !validPatientDate($date)) {
        throw new RuntimeException(
            'Invalid document date.'
        );
    }

    $insuranceId = null;
    $side = 'not_applicable';

    if ($category['category_slug'] === 'insurance_card') {

        $insuranceId = (int) (
            $input['insurance_id'] ?? 0
        );

        $side = (string) (
            $input['card_side'] ?? ''
        );

        if (!in_array($side, ['front', 'back'], true)) {
            throw new RuntimeException(
                'Select front or back card side.'
            );
        }

        $policy = paQuery(
            "SELECT id
             FROM patient_insurances
             WHERE organization_id = ?
             AND practice_id = ?
             AND patient_id = ?
             AND id = ?",
            array_merge(
                paParams($patient),
                [$insuranceId]
            )
        )->fetch();

        if (!$policy) {
            throw new RuntimeException(
                'Invalid patient insurance policy.'
            );
        }
    }

    $validated = docValidateFile($file);

    $stored = bin2hex(random_bytes(32))
        . '.' . $validated['extension'];

    $destination = docStorage() . '/' . $stored;

    $moved = false;

    try {

        $pdo->beginTransaction();

        paQuery(
            "SELECT id FROM patients
             WHERE organization_id = ?
             AND practice_id = ?
             AND id = ?
             FOR UPDATE",
            paParams($patient)
        )->fetch();

        $duplicate = paQuery(
            "SELECT v.id
             FROM patient_document_versions v
             INNER JOIN patient_documents d
                 ON d.id = v.document_id
                 AND d.organization_id = v.organization_id
                 AND d.practice_id = v.practice_id
                 AND d.patient_id = v.patient_id
             WHERE v.organization_id = ?
             AND v.practice_id = ?
             AND v.patient_id = ?
             AND v.file_hash = ?
             AND d.category_id = ?
             AND d.insurance_id <=> ?
             AND d.card_side = ?
             AND d.status = 'active'
             LIMIT 1",
            array_merge(
                paParams($patient),
                [
                    $validated['hash'],
                    $categoryId,
                    $insuranceId,
                    $side
                ]
            )
        )->fetch();

        if ($duplicate) {
            throw new RuntimeException(
                'This document already exists.'
            );
        }

        if (!move_uploaded_file(
            $validated['temp'],
            $destination
        )) {
            throw new RuntimeException(
                'Unable to save document.'
            );
        }

        $moved = true;

        $number = 'DOC-' .
            strtoupper(bin2hex(random_bytes(8)));

        paQuery(
            "INSERT INTO patient_documents (
                organization_id,
                practice_id,
                patient_id,
                insurance_id,
                category_id,
                document_number,
                document_title,
                document_date,
                description,
                card_side,
                verification_status,
                status,
                uploaded_by
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                'pending', 'active', ?
            )",
            array_merge(
                paParams($patient),
                [
                    $insuranceId,
                    $categoryId,
                    $number,
                    $title,
                    $date ?: null,
                    $description ?: null,
                    $side,
                    $user['id']
                ]
            )
        );

        $documentId = (int) $pdo->lastInsertId();

        paQuery(
            "INSERT INTO patient_document_versions (
                organization_id,
                practice_id,
                patient_id,
                document_id,
                version_number,
                original_filename,
                stored_filename,
                mime_type,
                file_extension,
                file_size,
                file_hash,
                uploaded_by
            ) VALUES (?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?)",
            array_merge(
                paParams($patient),
                [
                    $documentId,
                    $validated['original'],
                    $stored,
                    $validated['mime'],
                    $validated['extension'],
                    $validated['size'],
                    $validated['hash'],
                    $user['id']
                ]
            )
        );

        docAudit($patient, $documentId, 'upload');

        paTimelineAdd(
            $patient,
            'document',
            'Patient Document Uploaded',
            $category['category_name'] . ' uploaded.',
            'documents',
            $documentId
        );

        $pdo->commit();

        return $documentId;

    } catch (Throwable $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($moved && is_file($destination)) {
            unlink($destination);
        }

        throw $ex;
    }
}

function docServe(int $id, bool $download): void
{
    $document = docGet($id);

    $patient = paPatient(
        (int) $document['patient_id']
    );

    if (!preg_match(
        '/^[a-f0-9]{64}\.(pdf|jpg|png)$/D',
        $document['stored_filename']
    )) {
        http_response_code(404);
        exit('Invalid document path.');
    }

    $root = realpath(MEDX_DOCUMENT_PATH);

    $path = realpath(
        MEDX_DOCUMENT_PATH . '/' .
        $document['stored_filename']
    );

    if (
        !$root ||
        !$path ||
        dirname($path) !== $root ||
        !is_file($path) ||
        !is_readable($path)
    ) {
        http_response_code(404);
        exit('Document file unavailable.');
    }

    if (!hash_equals(
        $document['file_hash'],
        (string) hash_file('sha256', $path)
    )) {
        http_response_code(409);
        exit('Document integrity check failed.');
    }

    docAudit(
        $patient,
        $id,
        $download ? 'download' : 'preview'
    );

    $filename = 'MEDX-' . $id . '.'
        . $document['file_extension'];

    // PDFs are downloaded rather than rendered inline.
    // This reduces exposure to active PDF content.
    $attachment = $download ||
        $document['mime_type'] === 'application/pdf';

    session_write_close();

    header('Content-Type: ' . $document['mime_type']);
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'none'; sandbox");

    header(
        'Content-Disposition: ' .
        ($attachment ? 'attachment' : 'inline') .
        '; filename="' . $filename . '"'
    );

    readfile($path);
    exit;
}