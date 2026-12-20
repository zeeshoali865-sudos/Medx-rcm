<?php

declare(strict_types=1);

require_once __DIR__
    . '/../../config/insurance-card-functions.php';

$icPatientId = (int) ($_GET['patient_id'] ?? 0);

$icPatientRecord = icPatient($icPatientId);

$icPolicyList = icPolicies($icPatientRecord);

$icInsuranceId = (int) (
    $_GET['insurance_id']
    ?? $icPolicyList[0]['id']
    ?? 0
);

$icSelectedPolicy = $icInsuranceId
    ? icPolicy($icPatientRecord, $icInsuranceId)
    : null;

if ($icInsuranceId && !$icSelectedPolicy) {
    http_response_code(404);
    exit('Insurance policy not found.');
}

$icCardList = $icSelectedPolicy
    ? icCards($icPatientRecord, $icInsuranceId)
    : ['front' => null, 'back' => null];

$icArchiveList = $icSelectedPolicy
    ? icArchivedCards(
        $icPatientRecord,
        $icInsuranceId
    )
    : [];

$icManage = docCanManage('insurance_card');

$icUploadedCount = count(
    array_filter($icCardList)
);

header('Cache-Control: no-store, private');

$pageTitle = 'Insurance Card Center';

require __DIR__ . '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= e(BASE_URL) ?>assets/css/documents.css">

<link rel="stylesheet"
      href="<?= e(BASE_URL) ?>assets/css/document-management.css">

<link rel="stylesheet"
      href="<?= e(BASE_URL) ?>assets/css/insurance-cards.css">

<div class="doc-workspace">

    <a class="doc-back"
       href="../patients/view.php?id=<?= $icPatientId ?>&tab=insurance">

        <i data-lucide="arrow-left"></i>
        Back to Patient Account

    </a>

    <section class="doc-hero">

        <div class="doc-icon">
            <i data-lucide="credit-card"></i>
        </div>

        <div class="dm-hero-info">

            <small>PATIENT ACCOUNT 360°</small>

            <h1>Insurance Card Center</h1>

            <p>
                <?= e(
                    $icPatientRecord['first_name']
                    . ' '
                    . $icPatientRecord['last_name']
                ) ?>

                ·

                <?= e(
                    $icPatientRecord['patient_number']
                ) ?>
            </p>

        </div>

        <span class="dm-badge dm-blue">
            <?= $icUploadedCount ?>/2 Card Sides
        </span>

    </section>

    <?php if (!$icPolicyList): ?>

        <section class="doc-panel ic-empty">

            <i data-lucide="shield-alert"></i>

            <h3>No Insurance Policy Found</h3>

            <p>
                Add an insurance policy before
                uploading insurance cards.
            </p>

            <?php if (
                hasPermission('insurance.manage')
            ): ?>

                <a class="doc-btn doc-primary"
                   href="create.php?patient_id=<?= $icPatientId ?>">

                    <i data-lucide="plus"></i>
                    Add Insurance

                </a>

            <?php endif; ?>

        </section>

    <?php else: ?>

        <section class="doc-panel">

            <div class="dm-heading">

                <div>
                    <h2>Select Insurance Policy</h2>
                    <p>Patient coverage information</p>
                </div>

                <i data-lucide="shield-check"></i>

            </div>

            <form method="GET">

                <input type="hidden"
                       name="patient_id"
                       value="<?= $icPatientId ?>">

                <div class="doc-field">

                    <select name="insurance_id"
                            onchange="this.form.submit()"
                            aria-label="Insurance policy">

                        <?php foreach (
                            $icPolicyList as $policy
                        ): ?>

                            <option
                                value="<?= (int) $policy['id'] ?>"
                                <?= (int) $policy['id']
                                    === $icInsuranceId
                                    ? 'selected' : '' ?>>

                                <?= e(
                                    ucfirst(
                                        $policy['insurance_priority']
                                    )
                                    . ' — '
                                    . $policy['payer_name']
                                    . ' — '
                                    . $policy['member_id']
                                ) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <noscript>
                    <button type="submit"
                            class="doc-btn">
                        Select Policy
                    </button>
                </noscript>

            </form>

        </section>

        <section class="doc-panel">

            <div class="ic-policy-heading">

                <div>

                    <small>INSURANCE COVERAGE</small>

                    <h2>
                        <?= e(
                            $icSelectedPolicy['payer_name']
                        ) ?>
                    </h2>

                    <p>
                        <?= e(
                            $icSelectedPolicy['plan_name']
                            ?? 'Insurance Plan'
                        ) ?>
                    </p>

                </div>

                <?= dmStatus(
                    $icSelectedPolicy['status']
                ) ?>

            </div>

            <div class="ic-policy-grid">

                <?php

                $icDetails = [

                    'Member ID' =>
                        $icSelectedPolicy['member_id'],

                    'Group Number' =>
                        $icSelectedPolicy['group_number'],

                    'Payer ID' =>
                        $icSelectedPolicy['payer_code'],

                    'Priority' =>
                        ucfirst(
                            $icSelectedPolicy['insurance_priority']
                        ),

                    'Effective Date' =>
                        usDate(
                            $icSelectedPolicy['effective_date']
                        ),

                    'Termination Date' =>
                        usDate(
                            $icSelectedPolicy['termination_date']
                        ),

                    'Copay' =>
                        icMoney(
                            $icSelectedPolicy['copay']
                        ),

                    'Deductible' =>
                        icMoney(
                            $icSelectedPolicy['deductible']
                        ),

                    'Coinsurance' =>
                        $icSelectedPolicy['coinsurance'] === null
                        ? '—'
                        : $icSelectedPolicy['coinsurance'] . '%',

                    'Eligibility Status' =>
                        paLabel(
                            $icSelectedPolicy['eligibility_status']
                        )

                ];

                foreach ($icDetails as $label => $value):
                ?>

                    <div class="ic-policy-item">

                        <small><?= e($label) ?></small>

                        <strong>
                            <?= e($value ?? '—') ?>
                        </strong>

                    </div>

                <?php endforeach; ?>

            </div>

        </section>

        <div class="ic-card-grid">

            <?php foreach (
                $icCardList as $side => $card
            ): ?>

                <section class="doc-panel ic-card">

                    <div class="ic-card-heading">

                        <div>

                            <small>INSURANCE CARD</small>

                            <h2>
                                <?= e(ucfirst($side)) ?> Side
                            </h2>

                        </div>

                        <?php if ($card): ?>

                            <?= dmStatus(
                                $card['verification_status']
                            ) ?>

                        <?php else: ?>

                            <span class="dm-badge dm-amber">
                                Missing
                            </span>

                        <?php endif; ?>

                    </div>

                    <?php if ($card): ?>

                        <?php if (
                            in_array(
                                $card['mime_type'],
                                ['image/jpeg', 'image/png'],
                                true
                            )
                        ): ?>

                            <button
                                type="button"
                                class="ic-image-preview"
                                data-card-preview="<?= e(
                                    BASE_URL
                                    . 'modules/documents/preview.php?id='
                                    . (int) $card['id']
                                ) ?>"
                                data-card-title="<?= e(
                                    ucfirst($side)
                                    . ' Insurance Card'
                                ) ?>">

                                <img
                                    src="<?= e(
                                        BASE_URL
                                        . 'modules/documents/preview.php?id='
                                        . (int) $card['id']
                                    ) ?>"
                                    alt="<?= e(
                                        ucfirst($side)
                                        . ' insurance card'
                                    ) ?>">

                                <span class="ic-expand">

                                    <i data-lucide="maximize"></i>
                                    Expand

                                </span>

                            </button>

                        <?php else: ?>

                            <div class="ic-placeholder">

                                <i data-lucide="file-text"></i>

                                <h3>PDF Insurance Card</h3>

                                <p>Download to view PDF.</p>

                            </div>

                        <?php endif; ?>

                        <div class="ic-file-meta">

                            <span>
                                Version
                                <?= (int) $card['version_number'] ?>
                            </span>

                            <span>
                                <?= e(paFileSize(
                                    $card['file_size']
                                )) ?>
                            </span>

                        </div>

                        <div class="ic-actions">

                            <a class="doc-btn"
                               href="../documents/view.php?id=<?= (int) $card['id'] ?>">

                                <i data-lucide="eye"></i>
                                View

                            </a>

                            <a class="doc-btn"
                               href="../documents/download.php?id=<?= (int) $card['id'] ?>">

                                <i data-lucide="download"></i>
                                Download

                            </a>

                            <a class="doc-btn"
                               href="../documents/history.php?id=<?= (int) $card['id'] ?>">

                                <i data-lucide="history"></i>
                                History

                            </a>

                            <?php if ($icManage): ?>

                                <a class="doc-btn ic-replace"
                                   href="<?= e(icUploadUrl(
                                       $icPatientId,
                                       $icInsuranceId,
                                       $side
                                   )) ?>">

                                    <i data-lucide="refresh-cw"></i>
                                    Upload New Card

                                </a>

                            <?php endif; ?>

                        </div>

                    <?php else: ?>

                        <div class="ic-placeholder">

                            <i data-lucide="credit-card"></i>

                            <h3>No Card Uploaded</h3>

                            <p>
                                Upload the
                                <?= e($side) ?>
                                side of the insurance card.
                            </p>

                        </div>

                        <?php if ($icManage): ?>

                            <a class="doc-btn doc-primary"
                               href="<?= e(icUploadUrl(
                                   $icPatientId,
                                   $icInsuranceId,
                                   $side
                               )) ?>">

                                <i data-lucide="upload"></i>

                                Upload
                                <?= e(ucfirst($side)) ?>
                                Card

                            </a>

                        <?php endif; ?>

                    <?php endif; ?>

                </section>

            <?php endforeach; ?>

        </div>

        <?php if ($icUploadedCount < 2): ?>

            <div class="ic-warning">

                <i data-lucide="alert-triangle"></i>

                <div>

                    <strong>
                        Incomplete Insurance Documentation
                    </strong>

                    <p>
                        One or more insurance card sides
                        are missing from this policy.
                    </p>

                </div>

            </div>

        <?php endif; ?>

        <?php if ($icArchiveList): ?>

            <section class="doc-panel">

                <div class="dm-heading">

                    <div>
                        <h2>Archived Insurance Cards</h2>
                        <p>Previously archived documents</p>
                    </div>

                    <i data-lucide="archive"></i>

                </div>

                <div class="dm-table-wrap">

                    <table class="dm-table">

                        <thead>

                            <tr>
                                <th>Document</th>
                                <th>Side</th>
                                <th>Verification</th>
                                <th>Action</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach (
                                $icArchiveList as $archivedCard
                            ): ?>

                                <tr>

                                    <td>
                                        <?= e(
                                            $archivedCard['document_title']
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= e(ucfirst(
                                            $archivedCard['card_side']
                                        )) ?>
                                    </td>

                                    <td>
                                        <?= dmStatus(
                                            $archivedCard['verification_status']
                                        ) ?>
                                    </td>

                                    <td>

                                        <a class="doc-btn"
                                           href="../documents/view.php?id=<?= (int) $archivedCard['id'] ?>">

                                            Manage

                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            </section>

        <?php endif; ?>

    <?php endif; ?>

    <div class="doc-security">

        <i data-lucide="shield-check"></i>

        Insurance documents are permission-controlled.
        Test mode only.

    </div>

</div>

<!-- Full-screen Card Viewer -->

<dialog id="icViewer" class="ic-viewer">

    <div class="ic-viewer-header">

        <div>

            <small>MEDX SOFT</small>

            <h3 id="icViewerTitle">
                Insurance Card
            </h3>

        </div>

        <button type="button"
                id="icClose"
                class="doc-btn"
                aria-label="Close viewer">

            <i data-lucide="x"></i>

        </button>

    </div>

    <div class="ic-viewer-body">

        <img id="icViewerImage"
             alt="Expanded insurance card">

    </div>

    <div class="ic-viewer-toolbar">

        <button type="button"
                id="icZoomOut"
                class="doc-btn"
                aria-label="Zoom out">

            <i data-lucide="zoom-out"></i>

        </button>

        <span id="icZoomValue">100%</span>

        <button type="button"
                id="icZoomIn"
                class="doc-btn"
                aria-label="Zoom in">

            <i data-lucide="zoom-in"></i>

        </button>

        <button type="button"
                id="icRotate"
                class="doc-btn">

            <i data-lucide="rotate-cw"></i>
            Rotate

        </button>

        <button type="button"
                id="icReset"
                class="doc-btn">

            <i data-lucide="refresh-cw"></i>
            Reset

        </button>

    </div>

</dialog>

<script src="<?= e(BASE_URL) ?>assets/js/insurance-cards.js"></script>

<?php

require __DIR__ . '/../../includes/footer.php';