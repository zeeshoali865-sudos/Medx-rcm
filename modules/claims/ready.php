<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/claim-functions.php';

require_once __DIR__ .
    '/../../config/workstation-functions.php';

requirePermission('claims.view');
requirePermission('claims.correct');
requirePermission('workstation.manage');

[$scope, $params] = wsScope('c');

$rows = claimQuery("
    SELECT
        r.id AS revision_id,
        r.revision_number,
        r.frequency_code,
        r.original_payer_reference,
        r.validated_at,
        c.id AS claim_id,
        c.claim_number,
        c.total_billed,
        p.first_name,
        p.last_name,
        py.payer_name

    FROM claim_revisions r

    INNER JOIN claims c
        ON c.id = r.claim_id
        AND c.organization_id =
            r.organization_id
        AND c.practice_id =
            r.practice_id

    INNER JOIN patients p
        ON p.id = c.patient_id
        AND p.organization_id =
            c.organization_id
        AND p.practice_id =
            c.practice_id

    LEFT JOIN patient_insurances pi
        ON pi.id = c.insurance_id
        AND pi.organization_id =
            c.organization_id
        AND pi.practice_id =
            c.practice_id

    LEFT JOIN payers py
        ON py.id = pi.payer_id
        AND py.organization_id =
            c.organization_id

    WHERE ($scope)
      AND r.status = 'ready'

    ORDER BY r.validated_at ASC

", $params)->fetchAll();

$pageTitle = 'Ready to Submit';

require __DIR__ .
    '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/claim-workspace.css">

<div class="clw-page">

    <div class="clw-header">

        <div>

            <a href="index.php"
               class="clw-back">

                Back to Claims

            </a>

            <h1>Ready to Submit</h1>

            <p>

                Corrected Claim Queue · Code 7
                · Test Mode

            </p>

        </div>

    </div>

    <section class="clw-panel">

        <div class="clw-panel-heading">

            <h3>Replacement Claims</h3>

            <span>
                <?= count($rows) ?> ready
            </span>

        </div>

        <div class="clw-table-wrap">

            <table class="clw-table">

                <thead>

                    <tr>

                        <th>Claim Number</th>
                        <th>Patient</th>
                        <th>Insurance</th>
                        <th>Revision</th>
                        <th>Frequency</th>
                        <th>Original Reference</th>
                        <th>Billed</th>
                        <th>Action</th>

                    </tr>

                </thead>

                <tbody>

                <?php if (!$rows): ?>

                    <tr>

                        <td colspan="8">

                            No corrected claims
                            ready for submission.

                        </td>

                    </tr>

                <?php endif; ?>

                <?php foreach ($rows as $row): ?>

                    <tr>

                        <td class="clw-accent">

                            <?= e($row['claim_number']) ?>

                        </td>

                        <td>

                            <?= e(
                                $row['first_name'] .
                                ' ' .
                                $row['last_name']
                            ) ?>

                        </td>

                        <td>

                            <?= e(
                                $row['payer_name'] ?? '—'
                            ) ?>

                        </td>

                        <td>

                            V<?= (int)$row[
                                'revision_number'
                            ] ?>

                        </td>

                        <td>

                            <?= e($row['frequency_code']) ?>

                        </td>

                        <td>

                            <?= e(
                                $row[
                                    'original_payer_reference'
                                ]
                            ) ?>

                        </td>

                        <td>

                            $<?= number_format(
                                (float)$row['total_billed'],
                                2
                            ) ?>

                        </td>

                        <td>

                            <a class="clw-button primary"
                               href="view.php?id=<?= (int)$row['claim_id'] ?>&tab=resubmit">

                                Open Claim

                            </a>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </section>

</div>

<?php require __DIR__ .
    '/../../includes/footer.php'; ?>
