<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/revision-validation.php';

rvAccess();

$id = filter_var(
    $_GET['id'] ?? 0,
    FILTER_VALIDATE_INT
) ?: 0;

$revisionId = filter_var(
    $_GET['revision_id'] ?? 0,
    FILTER_VALIDATE_INT
) ?: 0;

try {

    $revision = vvGet($id, $revisionId);

} catch (Throwable $exception) {

    http_response_code(404);
    exit('Revision unavailable.');
}

$error = '';

$success = $_SESSION['vv_success'] ?? '';

unset($_SESSION['vv_success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf(
        $_POST['csrf_token'] ?? null
    )) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    try {

        $_SESSION['vv_success'] = vvProcess(
            $id,
            $revisionId,
            (string)($_POST['action'] ?? ''),
            ($_POST['reviewed'] ?? '') === '1'
        );

        header(
            'Location: revision-validate.php?id=' .
            $id .
            '&revision_id=' .
            $revisionId
        );

        exit;

    } catch (Throwable $exception) {

        $error = $exception instanceof PDOException
            ? 'Unable to process revision.'
            : $exception->getMessage();
    }
}

$revision = vvGet($id, $revisionId);

$result = json_decode(
    $revision['validation_data'] ?? '{}',
    true
) ?: [];

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>Replacement Claim Validation</title>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/claim-workspace.css">

<style>

* { box-sizing: border-box; }

body {
    margin: 0;
    padding: 20px;
    background: #0b1220;
    color: #f1f5f9;
    font: 13px Arial, sans-serif;
}

.vv-content {
    padding: 20px;
}

.vv-message {
    padding: 15px;
    border-radius: 8px;
    margin: 15px 0;
}

.vv-success {
    color: #2dd4bf;
    background: #2dd4bf15;
}

.vv-error {
    color: #f87171;
    background: #ef444415;
}

.vv-warning {
    color: #fbbf24;
    background: #f59e0b15;
    line-height: 1.7;
}

.vv-pass {
    color: #2dd4bf;
}

.vv-fail {
    color: #f87171;
}

.vv-score {
    font-size: 38px;
    color: #2dd4bf;
    font-weight: bold;
}

.vv-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 18px;
}

.vv-confirm {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    line-height: 1.7;
    margin-top: 15px;
}

input[type=checkbox] {
    accent-color: #2dd4bf;
}

</style>

</head>

<body>

<a href="resubmit.php?id=<?= $id ?>"
   class="clw-button">

    Back to Resubmission

</a>

<h2>Replacement Claim Validation</h2>

<p style="color:#94a3b8">

    Revision V<?= (int)$revision[
        'revision_number'
    ] ?>

    · Frequency Code 7

    · <?= e($revision['status']) ?>

</p>

<?php if ($success): ?>

    <div class="vv-message vv-success">
        <?= e($success) ?>
    </div>

<?php endif; ?>

<?php if ($error): ?>

    <div class="vv-message vv-error">
        <?= e($error) ?>
    </div>

<?php endif; ?>

<div class="vv-message vv-warning">

    Test mode only.

    Local checks do not establish payer acceptance,
    medical necessity, or production billing compliance.

</div>

<section class="clw-panel">

    <div class="clw-panel-heading">

        <h3>Validation Results</h3>

        <span>
            <?= e($revision['status']) ?>
        </span>

    </div>

    <div class="vv-content">

        <div class="vv-score">

            <?= isset($result['score'])
                ? (int)$result['score'] . '%'
                : 'Not validated' ?>

        </div>

        <?php if ($result): ?>

            <p>

                <?= (int)$result['passed'] ?>
                passed ·

                <?= (int)$result['failed'] ?>
                failed

            </p>

        <?php endif; ?>

    </div>

    <div class="clw-table-wrap">

        <table class="clw-table">

            <thead>

                <tr>

                    <th>Validation Rule</th>
                    <th>Result</th>
                    <th>Details</th>

                </tr>

            </thead>

            <tbody>

            <?php foreach (
                $result['rules'] ?? [] as $rule
            ): ?>

                <tr>

                    <td><?= e($rule['name']) ?></td>

                    <td class="<?= $rule['passed']
                        ? 'vv-pass'
                        : 'vv-fail' ?>">

                        <?= $rule['passed']
                            ? 'Passed'
                            : 'Failed' ?>

                    </td>

                    <td>

                        <?= e(
                            $rule['passed']
                                ? 'Local check passed.'
                                : $rule['message']
                        ) ?>

                    </td>

                </tr>

            <?php endforeach; ?>

            </tbody>

        </table>

    </div>

</section>

<br>

<?php if (!in_array(
    $revision['status'],
    ['submitted', 'cancelled'],
    true
)): ?>

<section class="clw-panel">

    <div class="clw-panel-heading">

        <h3>Review & Submission</h3>

    </div>

    <div class="vv-content">

        <form method="POST">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e(
                       $_SESSION['csrf_token']
                   ) ?>">

            <label class="vv-confirm">

                <input type="checkbox"
                       name="reviewed"
                       value="1"
                       required>

                <span>

                    I have reviewed medical records,
                    diagnosis and procedure accuracy,
                    modifiers, fees, payer requirements,
                    eligibility, authorizations,
                    referrals and original payer reference.

                </span>

            </label>

            <div class="vv-actions">

                <button
                    class="clw-button primary"
                    name="action"
                    value="validate"
                    type="submit">

                    Validate Corrected Claim

                </button>

                <?php if (
                    $revision['status'] === 'ready'
                    &&
                    hasPermission('claims.submit')
                ): ?>

                    <button
                        class="clw-button"
                        name="action"
                        value="submit"
                        type="submit"
                        onclick="return confirm('Record simulated submission?');">

                        Simulate Submission

                    </button>

                <?php endif; ?>

            </div>

        </form>

    </div>

</section>

<?php endif; ?>

<?php if (
    $revision['status'] === 'submitted'
): ?>

<section class="clw-panel">

    <div class="clw-panel-heading">

        <h3>Simulated Submission Receipt</h3>

    </div>

    <div class="vv-content">

        <p>

            Reference:

            <strong>

                <?= e(
                    $revision[
                        'submission_reference'
                    ]
                ) ?>

            </strong>

        </p>

        <p>

            Submitted at UTC:

            <?= e($revision['submitted_at']) ?>

        </p>

        <p class="vv-pass">

            Simulation recorded successfully.

            No claim was transmitted to a payer.

        </p>

    </div>

</section>

<?php endif; ?>

</body>

</html>
