<?php

declare(strict_types=1);

require_once __DIR__
    . '/../../config/document-management.php';

$docId = (int) ($_GET['id'] ?? 0);

$docRecord = dmGet($docId);

$docPatient = paPatient(
    (int) $docRecord['patient_id']
);

$docActive =
    $docRecord['status'] === 'active';

$docManage = docCanManage(
    $docRecord['category_slug']
);

$docVersion = null;

if ($docActive) {

    $docVersion = docGet($docId);

    docAudit(
        $docPatient,
        $docId,
        'preview'
    );
}

$docSuccess =
    $_SESSION['document_success'] ?? '';

$docError =
    $_SESSION['document_error'] ?? '';

unset(
    $_SESSION['document_success'],
    $_SESSION['document_error']
);

$docReturnTab = match (true) {

    $docRecord['category_slug'] === 'insurance_card'
        => 'insurance',

    in_array(
        $docRecord['category_slug'],
        paClinicalCategories(),
        true
    ) => 'medical-records',

    hasPermission('documents.view')
        => 'documents',

    default => 'overview'
};

header('Cache-Control: no-store, private');

$pageTitle = 'Patient Document Viewer';

require __DIR__ . '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= e(BASE_URL) ?>assets/css/documents.css">

<link rel="stylesheet"
      href="<?= e(BASE_URL) ?>assets/css/document-management.css">

<div class="doc-workspace">

    <a class="doc-back"
       href="../patients/view.php?id=<?= (int) $docPatient['id'] ?>&tab=<?= e($docReturnTab) ?>">

        <i data-lucide="arrow-left"></i>
        Back to Patient Account

    </a>

    <?php if ($docSuccess): ?>

        <div class="dm-success">
            <?= e($docSuccess) ?>
        </div>

    <?php endif; ?>

    <?php if ($docError): ?>

        <div class="doc-error">
            <?= e($docError) ?>
        </div>

    <?php endif; ?>

    <section class="doc-hero">

        <div class="doc-icon">
            <i data-lucide="file-check"></i>
        </div>

        <div class="dm-hero-info">

            <small>PATIENT DOCUMENT VIEWER</small>

            <h1>
                <?= e($docRecord['document_title']) ?>
            </h1>

            <p>
                <?= e($docRecord['document_number']) ?>
            </p>

        </div>

        <div class="dm-status-group">

            <?= dmStatus(
                $docRecord['verification_status']
            ) ?>

            <?= dmStatus(
                $docRecord['status']
            ) ?>

        </div>

    </section>

    <section class="doc-panel doc-details">

        <?php

        $docDetails = [

            'Patient' =>
                $docPatient['first_name'] . ' ' .
                $docPatient['last_name'],

            'Patient Number' =>
                $docPatient['patient_number'],

            'Document Category' =>
                $docRecord['category_name'],

            'Document Date' =>
                usDate($docRecord['document_date']),

            'Uploaded By' =>
                $docRecord['uploader_name'],

            'Uploaded At' =>
                dmDateTime($docRecord['created_at']),

            'Reviewed By' =>
                $docRecord['verifier_name'] ?? 'Not reviewed',

            'Reviewed At' =>
                dmDateTime($docRecord['verified_at'])

        ];

        if ($docVersion) {

            $docDetails['Filename'] =
                $docVersion['original_filename'];

            $docDetails['File Size'] =
                paFileSize($docVersion['file_size']);

            $docDetails['Version'] =
                $docVersion['version_number'];
        }

        foreach ($docDetails as $label => $value):
        ?>

            <div>

                <small><?= e($label) ?></small>

                <strong><?= e($value) ?></strong>

            </div>

        <?php endforeach; ?>

    </section>

    <!-- Document Management -->

    <section class="doc-panel">

        <div class="dm-heading">

            <div>

                <h2>Document Management</h2>

                <p>
                    Verification, history and lifecycle
                </p>

            </div>

            <i data-lucide="settings"></i>

        </div>

        <div class="dm-actions">

            <?php if ($docActive): ?>

                <a class="doc-btn doc-primary"
                   href="download.php?id=<?= $docId ?>">

                    <i data-lucide="download"></i>
                    Download

                </a>

            <?php endif; ?>

            <a class="doc-btn"
               href="history.php?id=<?= $docId ?>">

                <i data-lucide="history"></i>
                History

            </a>

            <?php if (dmCanVerify($docRecord)): ?>

                <?php if (
                    $docRecord['verification_status']
                    !== 'verified'
                ): ?>

                    <form method="POST"
                          action="verify.php"
                          onsubmit="return confirm('Have you reviewed this document?');">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= e($_SESSION['csrf_token']) ?>">

                        <input type="hidden"
                               name="document_id"
                               value="<?= $docId ?>">

                        <input type="hidden"
                               name="action"
                               value="verify">

                        <button class="doc-btn dm-verify"
                                type="submit">

                            <i data-lucide="shield-check"></i>
                            Verify Document

                        </button>

                    </form>

                <?php endif; ?>

                <?php if (
                    $docRecord['verification_status']
                    !== 'rejected'
                ): ?>

                    <form method="POST"
                          action="verify.php"
                          onsubmit="return confirm('Reject this document?');">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= e($_SESSION['csrf_token']) ?>">

                        <input type="hidden"
                               name="document_id"
                               value="<?= $docId ?>">

                        <input type="hidden"
                               name="action"
                               value="reject">

                        <button class="doc-btn dm-reject"
                                type="submit">

                            <i data-lucide="x-circle"></i>
                            Reject

                        </button>

                    </form>

                <?php endif; ?>

            <?php endif; ?>

            <?php if ($docManage): ?>

                <form method="POST"
                      action="archive.php"
                      onsubmit="return confirm('Change document archive status?');">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e($_SESSION['csrf_token']) ?>">

                    <input type="hidden"
                           name="document_id"
                           value="<?= $docId ?>">

                    <input type="hidden"
                           name="action"
                           value="<?= $docActive
                               ? 'archive'
                               : 'restore' ?>">

                    <button type="submit"
                            class="doc-btn <?= $docActive
                                ? 'dm-archive'
                                : 'dm-verify' ?>">

                        <i data-lucide="<?= $docActive
                            ? 'archive'
                            : 'archive-restore' ?>"></i>

                        <?= $docActive
                            ? 'Archive Document'
                            : 'Restore Document' ?>

                    </button>

                </form>

            <?php endif; ?>

        </div>

    </section>

    <!-- Preview -->

    <section class="doc-panel doc-preview">

        <div class="doc-preview-heading">

            <h2>Document Preview</h2>

            <?= dmStatus(
                $docRecord['verification_status']
            ) ?>

        </div>

        <?php if (!$docActive): ?>

            <div class="doc-pdf">

                <i data-lucide="archive"></i>

                <h3>Archived Document</h3>

                <p>
                    Restore this document to access its file.
                </p>

            </div>

        <?php elseif (
            in_array(
                $docVersion['mime_type'],
                ['image/jpeg', 'image/png'],
                true
            )
        ): ?>

            <div class="doc-image-container">

                <img
                    src="preview.php?id=<?= $docId ?>"
                    alt="Patient document preview">

            </div>

        <?php else: ?>

            <div class="doc-pdf">

                <i data-lucide="file-text"></i>

                <h3>PDF Document</h3>

                <p>
                    Download the PDF to review it
                    in your PDF reader.
                </p>

                <a class="doc-btn doc-primary"
                   href="download.php?id=<?= $docId ?>">

                    <i data-lucide="download"></i>
                    Download PDF

                </a>

            </div>

        <?php endif; ?>

    </section>

    <?php if ($docRecord['description']): ?>

        <section class="doc-panel doc-description">

            <h3>Document Description</h3>

            <p>
                <?= nl2br(e(
                    $docRecord['description']
                )) ?>
            </p>

        </section>

    <?php endif; ?>

    <div class="doc-security">

        <i data-lucide="shield-check"></i>

        Document actions are recorded in the audit log.
        Test mode only.

    </div>

</div>

<?php

require __DIR__ . '/../../includes/footer.php';