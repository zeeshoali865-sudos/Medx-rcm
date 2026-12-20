<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/bucket-functions.php';

wbAccess();

requirePermission('workstation.manage');

header('Cache-Control: no-store');

$claimId = (int)($_GET['id'] ?? 0);

$claim = wbClaim($claimId);

if (!$claim) {
    http_response_code(404);
    exit('Claim not found.');
}

$pageTitle = 'Manage Work Bucket';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
            throw new InvalidArgumentException(
                'Session expired. Refresh the page.'
            );
        }

        $input = $_POST;
        $input['claim_id'] = $claimId;

        wbSave($input);

        header(
            'Location: history.php?id=' .
            $claimId . '&saved=1'
        );

        exit;

    } catch (InvalidArgumentException $ex) {

        $error = $ex->getMessage();

    } catch (Throwable $ex) {

        error_log($ex->getMessage());

        $error = 'Unable to update work bucket.';
    }
}

$buckets = wbBuckets();

$employees = wbEmployees(
    (int)$claim['practice_id']
);

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet"
href="<?= BASE_URL ?>assets/css/workstation.css">

<link rel="stylesheet"
href="<?= BASE_URL ?>assets/css/buckets.css">

<div class="ws-workspace">

    <section class="ws-hero">

        <div class="ws-eyebrow">
            CLAIM WORKFLOW MANAGEMENT
        </div>

        <h1>Manage Work Bucket</h1>

        <p>
            <?= e($claim['claim_number']) ?>
            —
            <?= e($claim['patient_name']) ?>
        </p>

        <a class="ws-button"
           href="buckets.php">
            Back to Work Buckets
        </a>

    </section>

    <div class="wb-metrics">

        <div class="wb-metric">

            <span>Current Bucket</span>

            <strong class="wb-small-value">
                <?= e($claim['bucket_name'] ?? '-') ?>
            </strong>

        </div>

        <div class="wb-metric">

            <span>Claim Status</span>

            <strong class="wb-small-value">
                <?= e(wsLabel($claim['claim_status'])) ?>
            </strong>

        </div>

        <div class="wb-metric">

            <span>Outstanding Balance</span>

            <strong>
                <?= e(wsMoney(
                    $claim['outstanding_balance']
                )) ?>
            </strong>

        </div>

    </div>

    <section class="ws-panel">

        <div class="ws-heading">
            <h2>Update Claim Workflow</h2>
        </div>

        <?php if ($error): ?>

            <div class="ws-error">
                <?= e($error) ?>
            </div>

        <?php endif; ?>

        <form method="post"
              class="wb-assignment-form">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e($_SESSION['csrf_token']) ?>">

            <div class="ws-field">

                <label>Work Bucket</label>

                <select name="bucket_id" required>

                    <?php foreach ($buckets as $bucket): ?>

                        <option
                            value="<?= (int)$bucket['id'] ?>"
                            <?= (int)($_POST['bucket_id']
                                ?? $claim['bucket_id'])
                                === (int)$bucket['id']
                                ? 'selected' : '' ?>>

                            <?= e($bucket['bucket_group']) ?>
                            —
                            <?= e($bucket['bucket_name']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="ws-field">

                <label>Assign Employee</label>

                <select name="assigned_to">

                    <option value="0">
                        Unassigned
                    </option>

                    <?php foreach ($employees as $employee): ?>

                        <option
                            value="<?= (int)$employee['id'] ?>"
                            <?= (int)($_POST['assigned_to']
                                ?? $claim['assigned_to'])
                                === (int)$employee['id']
                                ? 'selected' : '' ?>>

                            <?= e($employee['full_name']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="ws-field">

                <label>Next Follow-up Date</label>

                <input type="date"
                       name="next_followup_date"
                       value="<?= e(
                           $_POST['next_followup_date']
                           ?? $claim['next_followup_date']
                           ?? ''
                       ) ?>">

            </div>

            <div class="ws-field wb-full">

                <label>Work Notes / Action Taken</label>

                <textarea
                    name="notes"
                    rows="6"
                    maxlength="5000"
                    placeholder="Document the issue, payer response, action taken and next steps..."
                    required><?= e($_POST['notes'] ?? '') ?></textarea>

            </div>

            <div class="wb-full wb-notice">

                Updating a work bucket does not
                modify the financial claim status,
                payment amounts or outstanding balance.

            </div>

            <div class="wb-full">

                <button class="ws-button"
                        type="submit">

                    Save Work Bucket

                </button>

                <a class="wb-secondary"
                   href="buckets.php">

                    Cancel

                </a>

            </div>

        </form>

    </section>

</div>

<?php
require __DIR__ . '/../../includes/footer.php';
?>