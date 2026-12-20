<?php

declare(strict_types=1);

require_once __DIR__
    . '/../../config/document-management.php';

$docId = (int) ($_GET['id'] ?? 0);

$docRecord = dmGet($docId);

$docVersions = dmVersions($docId);

$docAccessHistory =
    hasPermission('document_audit.view')
    ? dmHistory($docId)
    : [];

header('Cache-Control: no-store, private');

$pageTitle = 'Document History';

require __DIR__ . '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= e(BASE_URL) ?>assets/css/documents.css">

<link rel="stylesheet"
      href="<?= e(BASE_URL) ?>assets/css/document-management.css">

<div class="doc-workspace">

    <a class="doc-back"
       href="view.php?id=<?= $docId ?>">

        <i data-lucide="arrow-left"></i>
        Back to Document

    </a>

    <section class="doc-hero">

        <div class="doc-icon">
            <i data-lucide="history"></i>
        </div>

        <div>

            <small>DOCUMENT INTELLIGENCE</small>

            <h1>Document History</h1>

            <p>
                <?= e($docRecord['document_title']) ?>
            </p>

        </div>

    </section>

    <div class="dm-metrics">

        <article class="dm-metric">

            <i data-lucide="layers"></i>

            <small>Stored Versions</small>

            <strong>
                <?= count($docVersions) ?>
            </strong>

        </article>

        <article class="dm-metric">

            <i data-lucide="shield-check"></i>

            <small>Verification</small>

            <strong>
                <?= e(paLabel(
                    $docRecord['verification_status']
                )) ?>
            </strong>

        </article>

        <article class="dm-metric">

            <i data-lucide="folder"></i>

            <small>Document Status</small>

            <strong>
                <?= e(paLabel(
                    $docRecord['status']
                )) ?>
            </strong>

        </article>

    </div>

    <section class="doc-panel">

        <div class="dm-heading">

            <div>

                <h2>Version History</h2>

                <p>Stored document revision records</p>

            </div>

            <i data-lucide="layers"></i>

        </div>

        <div class="dm-table-wrap">

            <table class="dm-table">

                <thead>
                    <tr>
                        <th>Version</th>
                        <th>Filename</th>
                        <th>File Size</th>
                        <th>Uploaded By</th>
                        <th>Uploaded At</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach (
                    $docVersions as $version
                ): ?>

                    <tr>

                        <td>
                            <span class="dm-badge dm-blue">

                                V<?= (int) $version['version_number'] ?>

                            </span>
                        </td>

                        <td>
                            <?= e($version['original_filename']) ?>
                        </td>

                        <td>
                            <?= e(paFileSize(
                                $version['file_size']
                            )) ?>
                        </td>

                        <td>
                            <?= e($version['employee_name']) ?>
                        </td>

                        <td>
                            <?= e(dmDateTime(
                                $version['created_at']
                            )) ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </section>

    <?php if (
        hasPermission('document_audit.view')
    ): ?>

        <section class="doc-panel">

            <div class="dm-heading">

                <div>

                    <h2>Document Access Audit</h2>

                    <p>
                        Latest 200 recorded document events
                    </p>

                </div>

                <i data-lucide="shield-check"></i>

            </div>

            <?php if (!$docAccessHistory): ?>

                <div class="dm-empty">
                    No access history available.
                </div>

            <?php else: ?>

                <div class="dm-table-wrap">

                    <table class="dm-table">

                        <thead>

                            <tr>
                                <th>Employee</th>
                                <th>Action</th>
                                <th>IP Address</th>
                                <th>Date & Time</th>
                            </tr>

                        </thead>

                        <tbody>

                        <?php foreach (
                            $docAccessHistory as $log
                        ): ?>

                            <tr>

                                <td>
                                    <?= e($log['employee_name']) ?>
                                </td>

                                <td>
                                    <span class="dm-badge dm-blue">

                                        <?= e(paLabel(
                                            $log['access_type']
                                        )) ?>

                                    </span>
                                </td>

                                <td>
                                    <?= e($log['ip_address'] ?? '—') ?>
                                </td>

                                <td>
                                    <?= e(dmDateTime(
                                        $log['created_at']
                                    )) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>

    <?php endif; ?>

</div>

<?php

require __DIR__ . '/../../includes/footer.php';