<?php

declare(strict_types=1);

require_once __DIR__
    . '/../../config/document-management.php';

requirePermission('documents.verify');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    http_response_code(405);
    exit('Method not allowed.');
}

if (!verifyCsrf($_POST['csrf_token'] ?? '')) {

    http_response_code(403);
    exit('Invalid security token.');
}

$id = (int) ($_POST['document_id'] ?? 0);

$action = (string) ($_POST['action'] ?? '');

if (!in_array(
    $action,
    ['verify', 'reject'],
    true
)) {
    http_response_code(400);
    exit('Invalid verification action.');
}

$record = dmGet($id);

if (!dmCanVerify($record)) {

    http_response_code(403);
    exit('Verification access denied.');
}

try {

    dmAction($id, $action);

    $_SESSION['document_success'] =
        $action === 'verify'
        ? 'Document verified successfully.'
        : 'Document rejected successfully.';

} catch (PDOException $ex) {

    error_log($ex->getMessage());

    $_SESSION['document_error'] =
        'Unable to update document.';

} catch (RuntimeException $ex) {

    $_SESSION['document_error'] =
        $ex->getMessage();

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    $_SESSION['document_error'] =
        'Document verification failed.';
}

header('Location: view.php?id=' . $id);
exit;