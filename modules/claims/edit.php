<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/claim-functions.php';

requirePermission('claims.view');
requirePermission('claims.correct');

$user = requireLogin();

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

$org = (int)$claim['organization_id'];

$practice = (int)$claim['practice_id'];

$chargeId = (int)$claim['charge_id'];

function ceEditable(array $claim): bool
{
    return in_array(
        $claim['status'],
        ['draft', 'needs_review', 'ready'],
        true
    )
    && (float)$claim['total_paid'] == 0
    && (float)$claim['total_adjustment'] == 0
    && (float)$claim['patient_responsibility'] == 0;
}

function ceLines(int $org, int $id): array
{
    return claimQuery("
        SELECT *
        FROM claim_lines
        WHERE organization_id = ?
          AND claim_id = ?
        ORDER BY line_number
    ", [$org, $id])->fetchAll();
}

function ceSubmitted(int $org, int $id): bool
{
    return (bool)claimQuery("
        SELECT id
        FROM claim_submissions
        WHERE organization_id = ?
          AND claim_id = ?
        LIMIT 1
    ", [$org, $id])->fetchColumn();
}

$error = '';

$success = $_SESSION['ce_success'] ?? '';

unset($_SESSION['ce_success']);

$editable = ceEditable($claim)
    && !ceSubmitted($org, $id);

$places = placeOfServices();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    try {

        $pos = $_POST['place_of_service'] ?? '';

        $reason = trim(
            (string)($_POST['reason'] ?? '')
        );

        if (
            !is_string($pos) ||
            !array_key_exists($pos, $places)
        ) {
            throw new RuntimeException(
                'Invalid place of service.'
            );
        }

        if (
            $reason === '' ||
            strlen($reason) > 1000
        ) {
            throw new RuntimeException(
                'Correction reason is required.'
            );
        }

        $pdo->beginTransaction();

        $locked = getClaim($id, true);

        if (
            !$locked ||
            !canAccessPractice(
                (int)$locked['practice_id']
            ) ||
            !ceEditable($locked) ||
            ceSubmitted($org, $id)
        ) {
            throw new RuntimeException(
                'Claim is locked for direct editing.'
            );
        }

        $sourceCharge = claimQuery("
            SELECT *
            FROM charges
            WHERE organization_id = ?
              AND practice_id = ?
              AND id = ?
            FOR UPDATE
        ", [
            $org,
            $practice,
            $chargeId
        ])->fetch();

        if (
            !$sourceCharge ||
            $sourceCharge['status'] !== 'claimed'
        ) {
            throw new RuntimeException(
                'Source charge requires reconciliation.'
            );
        }

        $lines = ceLines($org, $id);

        $submittedLines = $_POST['lines'] ?? [];

        if (!is_array($submittedLines)) {
            throw new RuntimeException(
                'Invalid service lines.'
            );
        }

        $changes = [];

        if ($locked['place_of_service'] !== $pos) {
            $changes[] =
                'POS: ' .
                $locked['place_of_service'] .
                ' to ' . $pos;
        }

        foreach ($lines as $line) {

            $lineId = (int)$line['id'];

            $input = $submittedLines[$lineId] ?? null;

            if (!is_array($input)) {
                throw new RuntimeException(
                    'Missing service line.'
                );
            }

            $modifiers = [];

            for ($i = 1; $i <= 4; $i++) {

                $value = strtoupper(trim(
                    (string)($input['modifier_' . $i] ?? '')
                ));

                if (
                    $value !== '' &&
                    !preg_match('/^[A-Z0-9]{2}$/D', $value)
                ) {
                    throw new RuntimeException(
                        'Invalid modifier on line ' .
                        $line['line_number']
                    );
                }

                if (
                    $value !== '' &&
                    in_array($value, $modifiers, true)
                ) {
                    throw new RuntimeException(
                        'Duplicate modifier.'
                    );
                }

                $modifiers[] = $value === ''
                    ? null
                    : $value;
            }

            $sourceLine = claimQuery("
                SELECT *
                FROM charge_lines
                WHERE organization_id = ?
                  AND charge_id = ?
                  AND line_number = ?
                FOR UPDATE
            ", [
                $org,
                $chargeId,
                $line['line_number']
            ])->fetch();

            if (
                !$sourceLine ||
                $sourceLine['code_snapshot']
                    !== $line['code_snapshot'] ||
                (int)$sourceLine['procedure_code_id']
                    !== (int)$line['procedure_code_id']
            ) {
                throw new RuntimeException(
                    'Source service line mismatch.'
                );
            }

            $oldModifiers = [];

            for ($i = 1; $i <= 4; $i++) {
                $oldModifiers[] =
                    $line['modifier_' . $i] ?: null;
            }

            if ($oldModifiers !== $modifiers) {

                $changes[] =
                    'Line ' . $line['line_number'] .
                    ' modifiers: ' .
                    implode(',', array_filter($oldModifiers)) .
                    ' to ' .
                    implode(',', array_filter($modifiers));
            }

            claimQuery("
                UPDATE claim_lines
                SET modifier_1 = ?,
                    modifier_2 = ?,
                    modifier_3 = ?,
                    modifier_4 = ?
                WHERE organization_id = ?
                  AND claim_id = ?
                  AND id = ?
            ", array_merge(
                $modifiers,
                [$org, $id, $lineId]
            ));

            claimQuery("
                UPDATE charge_lines
                SET modifier_1 = ?,
                    modifier_2 = ?,
                    modifier_3 = ?,
                    modifier_4 = ?
                WHERE organization_id = ?
                  AND charge_id = ?
                  AND id = ?
            ", array_merge(
                $modifiers,
                [
                    $org,
                    $chargeId,
                    $sourceLine['id']
                ]
            ));
        }

        if (!$changes) {

            $pdo->rollBack();

            $_SESSION['ce_success'] =
                'No claim changes detected.';

            header('Location: edit.php?id=' . $id);
            exit;
        }

        claimQuery("
            UPDATE charges
            SET place_of_service = ?
            WHERE organization_id = ?
              AND practice_id = ?
              AND id = ?
        ", [
            $pos,
            $org,
            $practice,
            $chargeId
        ]);

        claimQuery("
            UPDATE claims
            SET place_of_service = ?,
                status = 'needs_review',
                readiness_score = 0,
                risk_level = 'critical',
                scrubbed_at = NULL
            WHERE organization_id = ?
              AND practice_id = ?
              AND id = ?
        ", [
            $pos,
            $org,
            $practice,
            $id
        ]);

        // Remove stale manual work bucket assignment.
        // The automatic Needs Review bucket will apply.

        $workItem = claimQuery("
            SELECT bucket_id
            FROM rcm_work_items
            WHERE organization_id = ?
              AND claim_id = ?
            FOR UPDATE
        ", [$org, $id])->fetch();

        if ($workItem) {

            $reviewBucket = claimQuery("
                SELECT id
                FROM rcm_buckets
                WHERE bucket_name = 'Needs Review'
                  AND status = 'active'
                LIMIT 1
            ")->fetchColumn();

            if (!$reviewBucket) {
                throw new RuntimeException(
                    'Needs Review bucket is not configured.'
                );
            }

            claimQuery("
                UPDATE rcm_work_items
                SET bucket_id = ?,
                    updated_by = ?
                WHERE organization_id = ?
                  AND claim_id = ?
            ", [
                $reviewBucket,
                $user['id'],
                $org,
                $id
            ]);

            claimQuery("
                INSERT INTO rcm_bucket_history (
                    organization_id,
                    claim_id,
                    previous_bucket_id,
                    new_bucket_id,
                    notes,
                    changed_by
                )
                VALUES (?, ?, ?, ?, ?, ?)
            ", [
                $org,
                $id,
                $workItem['bucket_id'],
                $reviewBucket,
                'Claim corrected; validation required.',
                $user['id']
            ]);
        }

        $remarks = implode('; ', $changes) .
            '. Reason: ' . $reason;

        claimHistory(
            $id,
            $locked['status'],
            'needs_review',
            'claim_corrected',
            $remarks
        );

        claimQuery("
            INSERT INTO activity_logs (
                organization_id,
                user_id,
                action,
                module,
                record_id,
                description,
                ip_address
            )
            VALUES (
                ?, ?,
                'claim_corrected',
                'claims',
                ?, ?, ?
            )
        ", [
            $org,
            $user['id'],
            $id,
            $remarks,
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);

        $pdo->commit();

        $_SESSION['ce_success'] =
            'Claim updated. Validation is required before submission.';

        header('Location: edit.php?id=' . $id);
        exit;

    } catch (Throwable $exception) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $exception instanceof PDOException
            ? 'Unable to save claim correction.'
            : $exception->getMessage();
    }
}

$lines = ceLines($org, $id);

$diagnoses = claimQuery("
    SELECT *
    FROM claim_diagnoses
    WHERE organization_id = ?
      AND claim_id = ?
    ORDER BY diagnosis_position
", [$org, $id])->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Edit Claim</title>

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

        .ce-form {
            display: grid;
            gap: 18px;
        }

        .ce-section {
            padding: 20px;
        }

        .ce-grid {
            display: grid;
            grid-template-columns:
                repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
        }

        .ce-field {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .ce-field label {
            color: #94a3b8;
            font-size: 12px;
        }

        input, select, textarea {
            width: 100%;
            padding: 11px;
            color: #f1f5f9;
            background: #0b1220;
            border: 1px solid #26364a;
            border-radius: 6px;
            outline: none;
        }

        input:focus,
        select:focus,
        textarea:focus {
            border-color: #2dd4bf;
        }

        input:disabled,
        select:disabled {
            opacity: .65;
        }

        .ce-modifier {
            width: 55px;
            text-align: center;
            text-transform: uppercase;
        }

        .ce-message {
            padding: 14px;
            border-radius: 7px;
            margin-bottom: 18px;
        }

        .ce-success {
            background: #2dd4bf15;
            color: #2dd4bf;
        }

        .ce-error {
            background: #ef444415;
            color: #f87171;
        }

        .ce-warning {
            background: #f59e0b15;
            color: #fbbf24;
        }

        .ce-footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding: 18px;
        }

    </style>

</head>

<body>

<?php if ($success): ?>

    <div class="ce-message ce-success">
        <?= e($success) ?>
    </div>

<?php endif; ?>

<?php if ($error): ?>

    <div class="ce-message ce-error">
        <?= e($error) ?>
    </div>

<?php endif; ?>

<?php if (!$editable): ?>

    <div class="ce-message ce-warning">

        This claim is locked. Previously submitted
        or financially processed claims require
        a corrected claim revision.

    </div>

<?php endif; ?>

<form method="POST" class="ce-form">

    <input type="hidden"
           name="csrf_token"
           value="<?= e($_SESSION['csrf_token']) ?>">

    <section class="clw-panel">

        <div class="clw-panel-heading">

            <h3>Encounter Information</h3>

            <span><?= e($claim['claim_number']) ?></span>

        </div>

        <div class="ce-section ce-grid">

            <div class="ce-field">

                <label>Claim Number</label>

                <input value="<?= e($claim['claim_number']) ?>"
                       readonly>

            </div>

            <div class="ce-field">

                <label>Date of Service</label>

                <input value="<?= e(usDate($claim['service_date'])) ?>"
                       readonly>

            </div>

            <div class="ce-field">

                <label>Place of Service</label>

                <select name="place_of_service"
                    <?= !$editable ? 'disabled' : '' ?>>

                    <?php foreach ($places as $code => $label): ?>

                        <option value="<?= e($code) ?>"
                            <?= (string)$claim['place_of_service']
                                === (string)$code
                                ? 'selected' : '' ?>>

                            <?= e($code . ' - ' . $label) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

        </div>

    </section>

    <section class="clw-panel">

        <div class="clw-panel-heading">

            <h3>Diagnosis Codes</h3>

            <span>Current diagnoses</span>

        </div>

        <div class="clw-table-wrap">

            <table class="clw-table">

                <thead>

                    <tr>
                        <th>Pointer</th>
                        <th>ICD-10</th>
                        <th>Description</th>
                    </tr>

                </thead>

                <tbody>

                <?php foreach ($diagnoses as $row): ?>

                    <tr>

                        <td>
                            <?= e(chr(
                                64 + (int)$row['diagnosis_position']
                            )) ?>
                        </td>

                        <td>
                            <?= e($row['code_snapshot']) ?>
                        </td>

                        <td>
                            <?= e($row['description_snapshot']) ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </section>

    <section class="clw-panel">

        <div class="clw-panel-heading">

            <h3>Procedure & Modifier Correction</h3>

        </div>

        <div class="clw-table-wrap">

            <table class="clw-table">

                <thead>

                    <tr>

                        <th>Line</th>
                        <th>CPT / HCPCS</th>
                        <th>Description</th>
                        <th>Mod 1</th>
                        <th>Mod 2</th>
                        <th>Mod 3</th>
                        <th>Mod 4</th>
                        <th>Units</th>
                        <th>Amount</th>

                    </tr>

                </thead>

                <tbody>

                <?php foreach ($lines as $row): ?>

                    <tr>

                        <td>
                            <?= (int)$row['line_number'] ?>
                        </td>

                        <td class="clw-accent">
                            <?= e($row['code_snapshot']) ?>
                        </td>

                        <td>
                            <?= e($row['description_snapshot']) ?>
                        </td>

                        <?php for ($i = 1; $i <= 4; $i++): ?>

                            <td>

                                <input
                                    class="ce-modifier"
                                    name="lines[<?= (int)$row['id'] ?>][modifier_<?= $i ?>]"
                                    value="<?= e($row['modifier_' . $i] ?? '') ?>"
                                    maxlength="2"
                                    pattern="[A-Za-z0-9]{2}"
                                    <?= !$editable ? 'disabled' : '' ?>>

                            </td>

                        <?php endfor; ?>

                        <td><?= e($row['units']) ?></td>

                        <td>

                            $<?= number_format(
                                (float)$row['line_total'],
                                2
                            ) ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </section>

    <?php if ($editable): ?>

        <section class="clw-panel">

            <div class="clw-panel-heading">

                <h3>Correction Notes</h3>

            </div>

            <div class="ce-section ce-field">

                <label>Reason for correction</label>

                <textarea
                    name="reason"
                    rows="4"
                    maxlength="1000"
                    required
                    placeholder="Explain why this claim is being corrected..."></textarea>

            </div>

            <div class="ce-footer">

                <button type="submit"
                        class="clw-button primary">

                    Save Claim Changes

                </button>

            </div>

        </section>

    <?php endif; ?>

</form>

</body>
</html>
