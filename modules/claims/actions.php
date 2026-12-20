<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/claim-action-functions.php';

requirePermission('claims.view');

$id = filter_var(
    $_GET['id'] ?? 0,
    FILTER_VALIDATE_INT
) ?: 0;

$claim = getClaim($id);

if (
    !$claim ||
    !canAccessPractice((int)$claim['practice_id'])
) {
    http_response_code(404);
    exit('Claim unavailable.');
}

$error = '';

$success = $_SESSION['ca_success'] ?? '';

unset($_SESSION['ca_success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    try {

        $_SESSION['ca_success'] = caSave(
            $id,
            $_POST
        );

        header('Location: actions.php?id=' . $id);
        exit;

    } catch (RuntimeException $exception) {

        $error = $exception instanceof PDOException
            ? 'Unable to save claim action.'
            : $exception->getMessage();

    } catch (Throwable $exception) {

        $error = 'Unable to save claim action.';
    }
}

$availableBuckets = caCanWork()
    ? caBuckets()
    : [];

$workHistory = caHistory($id);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Claim Action Center</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/claim-workspace.css">

    <style>

        * { box-sizing: border-box; }

        body {
            margin: 0;
            padding: 18px;
            background: #0b1220;
            color: #f1f5f9;
            font-family: Arial, sans-serif;
            font-size: 13px;
        }

        .ca-form {
            padding: 20px;
            display: grid;
            gap: 16px;
        }

        .ca-form label {
            display: flex;
            flex-direction: column;
            gap: 8px;
            color: #94a3b8;
        }

        .ca-form input,
        .ca-form select,
        .ca-form textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #26364a;
            border-radius: 7px;
            background: #0b1220;
            color: #f1f5f9;
            font: inherit;
            outline: none;
        }

        .ca-form input:focus,
        .ca-form select:focus,
        .ca-form textarea:focus {
            border-color: #2dd4bf;
        }

        .ca-message {
            padding: 14px;
            border-radius: 7px;
            margin-bottom: 15px;
        }

        .ca-success {
            color: #2dd4bf;
            background: #2dd4bf15;
        }

        .ca-error {
            color: #f87171;
            background: #ef444415;
        }

        .ca-history {
            margin-top: 20px;
        }

        .ca-note {
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        [hidden] {
            display: none !important;
        }

    </style>

</head>

<body>

<?php if ($success): ?>

    <div class="ca-message ca-success">
        <?= e($success) ?>
    </div>

<?php endif; ?>

<?php if ($error): ?>

    <div class="ca-message ca-error">
        <?= e($error) ?>
    </div>

<?php endif; ?>

<?php if (caCanWork()): ?>

<section class="clw-panel">

    <div class="clw-panel-heading">

        <h3>Claim Action Center</h3>

        <span>
            <?= e($claim['claim_number']) ?>
        </span>

    </div>

    <form method="POST" class="ca-form">

        <input type="hidden"
               name="csrf_token"
               value="<?= e($_SESSION['csrf_token']) ?>">

        <label>

            Select Action

            <select name="work_action"
                    id="workAction">

                <option value="working_note">
                    Add Working Notes
                </option>

                <option value="bucket_change">
                    Change Work Bucket
                </option>

                <option value="replacement_request" <?= isset($_GET['replacement']) ? 'selected' : '' ?>>
                    Corrected Claim — Code 7
                </option>

            </select>

        </label>

        <div id="bucketSection" hidden>

            <label>

                Select Work Bucket

                <select name="bucket_id"
                        id="bucketId">

                    <option value="">
                        Select Bucket
                    </option>

                    <?php foreach ($availableBuckets as $bucket): ?>

                        <option value="<?= (int)$bucket['id'] ?>">

                            <?= e($bucket['bucket_name']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </label>

        </div>

        <div id="replacementSection" hidden>

            <label>

                Claim Frequency Code

                <input value="7 — Replacement of Prior Claim"
                       readonly>

            </label>

            <br>

            <label>

                Original Payer Claim Control Number

                <input name="payer_reference"
                       id="payerReference"
                       maxlength="100"
                       placeholder="Original payer claim reference">

            </label>

            <p style="color:#fbbf24">

                Replacement requests require correction
                and validation before simulated submission.

            </p>

        </div>

        <label>

            Working Notes

            <textarea name="working_notes"
                      rows="5"
                      maxlength="5000"
                      required
                      placeholder="Enter claim correction or payer follow-up details..."></textarea>

        </label>

        <button type="submit"
                class="clw-button primary">

            Save Claim Action

        </button>

    </form>

</section>

<?php endif; ?>

<section class="clw-panel ca-history">

    <div class="clw-panel-heading">

        <h3>Claim Working History</h3>

        <span>
            <?= count($workHistory) ?> records
        </span>

    </div>

    <div class="clw-table-wrap">

        <table class="clw-table">

            <thead>

                <tr>

                    <th>Date / Time UTC</th>
                    <th>Employee</th>
                    <th>Action</th>
                    <th>Bucket</th>
                    <th>Code</th>
                    <th>Payer Reference</th>
                    <th>Notes</th>
                    <th>Status</th>

                </tr>

            </thead>

            <tbody>

            <?php if (!$workHistory): ?>

                <tr>

                    <td colspan="8">

                        No working history available.

                    </td>

                </tr>

            <?php endif; ?>

            <?php foreach ($workHistory as $item): ?>

                <tr>

                    <td><?= e($item['created_at']) ?></td>

                    <td><?= e($item['full_name'] ?? '—') ?></td>

                    <td>

                        <?= e(ucwords(str_replace(
                            '_',
                            ' ',
                            $item['action_type']
                        ))) ?>

                    </td>

                    <td>

                        <?= e($item['new_bucket'] ?? '—') ?>

                    </td>

                    <td>

                        <?= e($item['frequency_code'] ?? '—') ?>

                    </td>

                    <td>

                        <?= e($item['original_payer_reference'] ?? '—') ?>

                    </td>

                    <td class="ca-note">

                        <?= e($item['notes']) ?>

                    </td>

                    <td>

                        <?= e(ucwords(str_replace(
                            '_',
                            ' ',
                            $item['action_status']
                        ))) ?>

                    </td>

                </tr>

            <?php endforeach; ?>

            </tbody>

        </table>

    </div>

</section>

<script>

const action = document.getElementById('workAction');

if (action) {

    function updateAction() {

        const bucket =
            action.value === 'bucket_change';

        const replacement =
            action.value === 'replacement_request';

        document.getElementById(
            'bucketSection'
        ).hidden = !bucket;

        document.getElementById(
            'replacementSection'
        ).hidden = !replacement;

        document.getElementById(
            'bucketId'
        ).required = bucket;

        document.getElementById(
            'payerReference'
        ).required = replacement;
    }

    action.addEventListener(
        'change',
        updateAction
    );

    updateAction();
}

</script>

</body>

</html>
