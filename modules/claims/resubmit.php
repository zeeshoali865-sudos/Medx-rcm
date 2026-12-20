<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/claim-revision-functions.php';

rvAccess();

$id = filter_var(
    $_GET['id'] ?? 0,
    FILTER_VALIDATE_INT
) ?: 0;

$claim = rvClaim($id);

$error = '';

$success = $_SESSION['rv_success'] ?? '';

unset($_SESSION['rv_success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf(
        $_POST['csrf_token'] ?? null
    )) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    try {

        $requestId = filter_var(
            $_POST['request_id'] ?? 0,
            FILTER_VALIDATE_INT
        ) ?: 0;

        rvCreate($id, $requestId);

        $_SESSION['rv_success'] =
            'Corrected claim draft created successfully.';

        header(
            'Location: resubmit.php?id=' . $id
        );

        exit;

    } catch (Throwable $exception) {

        $error = $exception instanceof PDOException
            ? 'Unable to create corrected claim.'
            : $exception->getMessage();
    }
}

$requests = rvRequests($id);

$revisions = rvList($id);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Claim Resubmission</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/claim-workspace.css">

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 18px;
            background: #0b1220;
            color: #f1f5f9;
            font-family: Arial, sans-serif;
            font-size: 13px;
        }

        .rv-section {
            padding: 20px;
        }

        .rv-banner {
            background: #2dd4bf10;
            border: 1px solid #2dd4bf30;
            padding: 18px;
            border-radius: 9px;
            margin-bottom: 18px;
            color: #2dd4bf;
        }

        .rv-banner h2 {
            margin: 0 0 8px;
            font-size: 19px;
        }

        .rv-banner p {
            color: #94a3b8;
            line-height: 1.6;
            margin: 0;
        }

        .rv-grid {
            display: grid;
            grid-template-columns:
                repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
        }

        .rv-form {
            display: grid;
            gap: 15px;
        }

        .rv-form label {
            display: grid;
            gap: 8px;
            color: #94a3b8;
        }

        .rv-form select {
            padding: 12px;
            background: #0b1220;
            border: 1px solid #26364a;
            color: #f1f5f9;
            border-radius: 7px;
            width: 100%;
        }

        .rv-message {
            padding: 14px;
            border-radius: 7px;
            margin-bottom: 18px;
        }

        .rv-success {
            background: #2dd4bf15;
            color: #2dd4bf;
        }

        .rv-error {
            background: #ef444415;
            color: #f87171;
        }

        .rv-warning {
            background: #f59e0b15;
            color: #fbbf24;
        }

        .rv-history {
            margin-top: 18px;
        }

    </style>

</head>

<body>
<a class="clw-button primary" href="actions.php?id=<?= $id ?>&replacement=1">+ Request Code 7 Replacement</a>

<div class="rv-banner">

    <h2>Corrected Claim / Resubmission</h2>

    <p>
        Prepare a replacement claim while preserving
        the original claim and financial history.
        Test mode only.
    </p>

</div>

<?php if ($success): ?>

    <div class="rv-message rv-success">
        <?= e($success) ?>
    </div>

<?php endif; ?>

<?php if ($error): ?>

    <div class="rv-message rv-error">
        <?= e($error) ?>
    </div>

<?php endif; ?>

<section class="clw-panel">

    <div class="clw-panel-heading">

        <h3>Original Claim</h3>

        <span>
            <?= e($claim['claim_number']) ?>
        </span>

    </div>

    <div class="rv-section rv-grid">

        <?php foreach ([
            'Claim Number' =>
                $claim['claim_number'],

            'Date of Service' =>
                usDate($claim['service_date']),

            'Insurance' =>
                $claim['payer_name'] ?? '—',

            'Original Status' =>
                ucfirst($claim['status']),

            'Total Billed' =>
                '$' . number_format(
                    (float)$claim['total_billed'], 2
                ),

            'Outstanding Balance' =>
                '$' . number_format(
                    (float)$claim['outstanding_balance'], 2
                ),

            'Frequency Code' =>
                '7 — Replacement'
        ] as $label => $value): ?>

            <div class="clw-field">

                <span><?= e($label) ?></span>

                <strong><?= e($value) ?></strong>

            </div>

        <?php endforeach; ?>

    </div>

</section>

<br>

<section class="clw-panel">

    <div class="clw-panel-heading">

        <h3>Prepare Replacement Claim</h3>

    </div>

    <div class="rv-section">

        <?php if (!$requests): ?>

            <div class="rv-message rv-warning">

                No unused replacement request found.

                Create a Code 7 request from
                the Claim Actions tab first.

            </div>

            <a href="actions.php?id=<?= $id ?>"
               class="clw-button primary">

                Open Claim Actions

            </a>

        <?php else: ?>

            <form method="POST" class="rv-form">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e(
                           $_SESSION['csrf_token']
                       ) ?>">

                <label>

                    Select Replacement Request

                    <select name="request_id" required>

                        <option value="">
                            Select Request
                        </option>

                        <?php foreach (
                            $requests as $request
                        ): ?>

                            <option value="<?= (int)$request['id'] ?>">

                                <?= e(
                                    $request[
                                        'original_payer_reference'
                                    ] .
                                    ' — ' .
                                    $request['created_at']
                                ) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </label>

                <button type="submit"
                        class="clw-button primary">

                    Create Corrected Claim Draft

                </button>

            </form>

        <?php endif; ?>

    </div>

</section>

<section class="clw-panel rv-history">

    <div class="clw-panel-heading">

        <h3>Corrected Claim History</h3>

        <span>
            <?= count($revisions) ?> revisions
        </span>

    </div>

    <div class="clw-table-wrap">

        <table class="clw-table">

            <thead>

                <tr>

                    <th>Version</th>
                    <th>Frequency</th>
                    <th>Payer Reference</th>
                    <th>Created By</th>
                    <th>Date / Time UTC</th>
                    
<th>Status</th>
<th>Action</th>


                </tr>

            </thead>

            <tbody>

            <?php if (!$revisions): ?>

                <tr>

                    <td colspan="7">

                        No corrected claim revisions.

                    </td>

                </tr>

            <?php endif; ?>

            <?php foreach ($revisions as $revision): ?>

                <tr>

                    <td class="clw-accent">

                        V<?= (int)$revision['revision_number'] ?>

                    </td>

                    <td>
                        <?= e($revision['frequency_code']) ?>
                    </td>

                    <td>

                        <?= e(
                            $revision[
                                'original_payer_reference'
                            ]
                        ) ?>

                    </td>

                    <td>

                        <?= e(
                            $revision['full_name'] ?? '—'
                        ) ?>

                    </td>

                    <td>
                        <?= e($revision['created_at']) ?>
                    </td>

                    <td>

                        <span class="clw-status">

                            <?= e(ucwords(str_replace(
                                '_',
                                ' ',
                                $revision['status']
                            ))) ?>

                        </span>

                    </td>

                
<!-- MEDX_REVISION_EDITOR -->

<td>

    <a class="clw-button primary"
       href="revision-edit.php?id=<?= $id ?>&revision_id=<?= (int)$revision['id'] ?>">

        <?= in_array(
            $revision['status'],
            ['draft', 'needs_review'],
            true
        ) ? 'Edit Revision' : 'View Revision' ?>

    </a>



<!-- MEDX_CORRECTED_HCFA -->

<?php if (
    hasPermission('hcfa.view') &&
    hasPermission('patients.view')
): ?>

    <a class="clw-button"
       href="revision-hcfa.php?id=<?= $id ?>&revision_id=<?= (int)$revision['id'] ?>">

        Corrected HCFA

    </a>

<?php endif; ?>

<!-- MEDX_REVISION_VALIDATION -->


<a class="clw-button"
   href="revision-validate.php?id=<?= $id ?>&revision_id=<?= (int)$revision['id'] ?>">

    <?= $revision['status'] === 'submitted'
        ? 'Submission Receipt'
        : 'Validate / Submit' ?>

</a>
</td>
</tr>

            <?php endforeach; ?>

            </tbody>

        </table>

    </div>

</section>

</body>

</html>
