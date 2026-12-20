<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/claim-revision-functions.php';

rvAccess();

$user = requireLogin();

$id = filter_var(
    $_GET['id'] ?? 0,
    FILTER_VALIDATE_INT
) ?: 0;

$revisionId = filter_var(
    $_GET['revision_id'] ?? 0,
    FILTER_VALIDATE_INT
) ?: 0;

$claim = rvClaim($id);

$org = (int)$claim['organization_id'];
$practice = (int)$claim['practice_id'];

function reLoad(
    int $org,
    int $practice,
    int $claimId,
    int $revisionId,
    bool $lock = false
): array {

    $sql = "
        SELECT *
        FROM claim_revisions
        WHERE organization_id = ?
          AND practice_id = ?
          AND claim_id = ?
          AND id = ?
    ";

    if ($lock) {
        $sql .= ' FOR UPDATE';
    }

    $row = claimQuery($sql, [
        $org,
        $practice,
        $claimId,
        $revisionId
    ])->fetch();

    if (!$row) {
        throw new RuntimeException(
            'Revision unavailable.'
        );
    }

    return $row;
}

function reCode(
    int $org,
    string $code,
    array $types,
    string $dos
): array {

    $marks = implode(
        ',',
        array_fill(0, count($types), '?')
    );

    $row = claimQuery("
        SELECT *
        FROM medical_codes
        WHERE organization_id = ?
          AND code = ?
          AND code_type IN ($marks)
          AND status = 'active'
          AND (
              effective_date IS NULL
              OR effective_date <= ?
          )
          AND (
              termination_date IS NULL
              OR termination_date >= ?
          )
        LIMIT 1
    ", array_merge(
        [$org, $code],
        $types,
        [$dos, $dos]
    ))->fetch();

    if (!$row) {
        throw new RuntimeException(
            'Invalid or inactive code: ' . $code
        );
    }

    return $row;
}

function reAudit(
    int $org,
    int $claimId,
    int $userId,
    string $action,
    string $description
): void {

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
        VALUES (?, ?, ?, 'claims', ?, ?, ?)
    ", [
        $org,
        $userId,
        $action,
        $claimId,
        $description,
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}

try {

    $revision = reLoad(
        $org,
        $practice,
        $id,
        $revisionId
    );

} catch (Throwable $exception) {

    http_response_code(404);
    exit('Revision unavailable.');
}

$error = '';

$success = $_SESSION['re_success'] ?? '';

unset($_SESSION['re_success']);

$places = placeOfServices();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf(
        $_POST['csrf_token'] ?? null
    )) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    try {

        $pdo->beginTransaction();

        $lockedClaim = getClaim($id, true);

        if (
            !$lockedClaim ||
            !canAccessPractice($practice)
        ) {
            throw new RuntimeException(
                'Claim unavailable.'
            );
        }

        $revision = reLoad(
            $org,
            $practice,
            $id,
            $revisionId,
            true
        );

        if (!in_array(
            $revision['status'],
            ['draft', 'needs_review'],
            true
        )) {
            throw new RuntimeException(
                'This revision is locked.'
            );
        }

        $data = json_decode(
            $revision['corrected_snapshot'],
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $original = json_decode(
            $revision['original_snapshot'],
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $dos = trim(
            (string)($_POST['dos'] ?? '')
        );

        $pos = trim(
            (string)($_POST['pos'] ?? '')
        );

        $reason = trim(
            (string)($_POST['reason'] ?? '')
        );

        if (
            !validPatientDate($dos) ||
            $dos > gmdate('Y-m-d')
        ) {
            throw new RuntimeException(
                'Invalid date of service.'
            );
        }

        if (!array_key_exists($pos, $places)) {
            throw new RuntimeException(
                'Invalid place of service.'
            );
        }

        if (
            $reason === '' ||
            strlen($reason) > 2000
        ) {
            throw new RuntimeException(
                'Correction reason is required.'
            );
        }

        $data['claim']['service_date'] = $dos;
        $data['claim']['place_of_service'] = $pos;

        $diagnosisInput =
            $_POST['diagnoses'] ?? [];

        $lineInput =
            $_POST['lines'] ?? [];

        if (
            !is_array($diagnosisInput) ||
            !is_array($lineInput)
        ) {
            throw new RuntimeException(
                'Invalid coding input.'
            );
        }

        $usedDiagnoses = [];

        foreach (
            $data['diagnoses'] as &$diagnosis
        ) {

            $key = (int)$diagnosis[
                'diagnosis_position'
            ];

            $code = strtoupper(trim(
                (string)(
                    $diagnosisInput[$key] ?? ''
                )
            ));

            if (
                in_array(
                    $code,
                    $usedDiagnoses,
                    true
                )
            ) {
                throw new RuntimeException(
                    'Duplicate diagnosis code.'
                );
            }

            $catalog = reCode(
                $org,
                $code,
                ['icd10'],
                $dos
            );

            $diagnosis['diagnosis_code_id'] =
                (int)$catalog['id'];

            $diagnosis['code_snapshot'] =
                $catalog['code'];

            $diagnosis['description_snapshot'] =
                $catalog['description'];

            $usedDiagnoses[] = $code;
        }

        unset($diagnosis);

        foreach ($data['lines'] as &$line) {

            $key = (int)$line['line_number'];

            $input = $lineInput[$key] ?? null;

            if (!is_array($input)) {
                throw new RuntimeException(
                    'Missing service line.'
                );
            }

            $code = strtoupper(trim(
                (string)($input['code'] ?? '')
            ));

            $catalog = reCode(
                $org,
                $code,
                ['cpt', 'hcpcs'],
                $dos
            );

            $line['procedure_code_id'] =
                (int)$catalog['id'];

            $line['code_snapshot'] =
                $catalog['code'];

            $line['description_snapshot'] =
                $catalog['description'];

            $usedModifiers = [];

            for ($i = 1; $i <= 4; $i++) {

                $modifier = strtoupper(trim(
                    (string)(
                        $input['modifier_' . $i]
                        ?? ''
                    )
                ));

                if (
                    $modifier !== '' &&
                    !preg_match(
                        '/^[A-Z0-9]{2}$/D',
                        $modifier
                    )
                ) {
                    throw new RuntimeException(
                        'Invalid modifier format.'
                    );
                }

                if (
                    $modifier !== '' &&
                    in_array(
                        $modifier,
                        $usedModifiers,
                        true
                    )
                ) {
                    throw new RuntimeException(
                        'Duplicate modifier.'
                    );
                }

                if ($modifier !== '') {
                    $usedModifiers[] = $modifier;
                }

                $line['modifier_' . $i] =
                    $modifier === ''
                        ? null
                        : $modifier;
            }
        }

        unset($line);

        $data['frequency_code'] = '7';

        $data['original_payer_reference'] =
            $revision['original_payer_reference'];

        $changed =
            $data['claim']['service_date']
                !== $original['claim']['service_date']
            ||
            $data['claim']['place_of_service']
                !== $original['claim']['place_of_service']
            ||
            $data['diagnoses']
                != $original['diagnoses']
            ||
            $data['lines']
                != $original['lines'];

        if (!$changed) {
            throw new RuntimeException(
                'No correction detected.'
            );
        }

        claimQuery("
            UPDATE claim_revisions
            SET corrected_snapshot = ?,
                correction_reason = ?,
                status = 'needs_review', validation_data = NULL, validated_at = NULL, validated_by = NULL
            WHERE organization_id = ?
              AND practice_id = ?
              AND claim_id = ?
              AND id = ?
        ", [
            json_encode(
                $data,
                JSON_THROW_ON_ERROR
            ),
            $reason,
            $org,
            $practice,
            $id,
            $revisionId
        ]);

        reAudit(
            $org,
            $id,
            (int)$user['id'],
            'claim_revision_updated',
            'Corrected claim revision saved.'
        );

        $pdo->commit();

        $_SESSION['re_success'] =
            'Correction saved. Validation required.';

        header(
            'Location: revision-edit.php?id=' .
            $id .
            '&revision_id=' .
            $revisionId
        );

        exit;

    } catch (Throwable $exception) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $exception instanceof PDOException
            ? 'Unable to save revision.'
            : $exception->getMessage();
    }
}

$revision = reLoad(
    $org,
    $practice,
    $id,
    $revisionId
);

$data = json_decode(
    $revision['corrected_snapshot'],
    true,
    512,
    JSON_THROW_ON_ERROR
);

$editable = in_array(
    $revision['status'],
    ['draft', 'needs_review'],
    true
);

?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>Corrected Claim Editor</title>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/claim-workspace.css">

<style>

* { box-sizing: border-box; }

body {
    background: #0b1220;
    color: #f1f5f9;
    margin: 0;
    padding: 20px;
    font: 13px Arial, sans-serif;
}

form {
    display: grid;
    gap: 18px;
}

input, select, textarea {
    background: #0b1220;
    border: 1px solid #26364a;
    border-radius: 6px;
    padding: 11px;
    color: #f1f5f9;
    width: 100%;
    color-scheme: dark;
}

input:focus, textarea:focus, select:focus {
    outline: 1px solid #2dd4bf;
}

.re-code { min-width: 95px; }
.re-mod { width: 55px; }

.re-content {
    padding: 18px;
    display: grid;
    gap: 15px;
}

.re-content label {
    display: grid;
    gap: 8px;
    color: #94a3b8;
}

.re-message {
    padding: 15px;
    border-radius: 7px;
    margin: 15px 0;
}

.re-error {
    color: #f87171;
    background: #ef444415;
}

.re-success {
    color: #2dd4bf;
    background: #2dd4bf15;
}

</style>

</head>

<body>

<a class="clw-button"
   href="resubmit.php?id=<?= $id ?>">

    Back to Resubmission

</a>

<h2>
    Corrected Claim V<?= (int)$revision[
        'revision_number'
    ] ?>
</h2>

<p style="color:#94a3b8">
    <?= e($claim['claim_number']) ?>
    · Frequency Code 7
    · <?= e($revision['status']) ?>
</p>

<?php if ($error): ?>

    <div class="re-message re-error">
        <?= e($error) ?>
    </div>

<?php endif; ?>

<?php if ($success): ?>

    <div class="re-message re-success">
        <?= e($success) ?>
    </div>

<?php endif; ?>

<form method="POST">

<input type="hidden"
       name="csrf_token"
       value="<?= e($_SESSION['csrf_token']) ?>">

<section class="clw-panel">

    <div class="clw-panel-heading">
        <h3>Replacement Claim Information</h3>
    </div>

    <div class="re-content">

        <label>

            Original Payer Claim Control Number

            <input readonly
                   value="<?= e($revision[
                       'original_payer_reference'
                   ]) ?>">

        </label>

        <label>

            Date of Service

            <input type="date"
                   name="dos"
                   required
                   value="<?= e($data['claim'][
                       'service_date'
                   ]) ?>"
                   <?= !$editable ? 'disabled' : '' ?>>

        </label>

        <label>

            Place of Service

            <select name="pos"
                <?= !$editable ? 'disabled' : '' ?>>

                <?php foreach (
                    $places as $code => $label
                ): ?>

                    <option
                        value="<?= e($code) ?>"
                        <?= (string)$code ===
                            (string)$data['claim'][
                                'place_of_service'
                            ]
                            ? 'selected' : '' ?>>

                        <?= e($code . ' - ' . $label) ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </label>

    </div>

</section>

<section class="clw-panel">

    <div class="clw-panel-heading">
        <h3>Diagnosis Correction</h3>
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

            <?php foreach (
                $data['diagnoses'] as $row
            ): ?>

                <tr>

                    <td>
                        <?= e(chr(
                            64 +
                            (int)$row[
                                'diagnosis_position'
                            ]
                        )) ?>
                    </td>

                    <td>

                        <input
                            class="re-code"
                            name="diagnoses[<?= (int)$row['diagnosis_position'] ?>]"
                            value="<?= e($row['code_snapshot']) ?>"
                            required
                            <?= !$editable ? 'disabled' : '' ?>>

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
        <h3>Procedure Correction</h3>
    </div>

    <div class="clw-table-wrap">

        <table class="clw-table">

            <thead>

                <tr>
                    <th>Line</th>
                    <th>CPT / HCPCS</th>
                    <th>Mod 1</th>
                    <th>Mod 2</th>
                    <th>Mod 3</th>
                    <th>Mod 4</th>
                    <th>Units</th>
                    <th>Charge</th>
                </tr>

            </thead>

            <tbody>

            <?php foreach (
                $data['lines'] as $row
            ): ?>

                <?php $line = (int)$row['line_number']; ?>

                <tr>

                    <td><?= $line ?></td>

                    <td>

                        <input
                            class="re-code"
                            name="lines[<?= $line ?>][code]"
                            value="<?= e($row['code_snapshot']) ?>"
                            required
                            <?= !$editable ? 'disabled' : '' ?>>

                    </td>

                    <?php for ($i = 1; $i <= 4; $i++): ?>

                        <td>

                            <input
                                class="re-mod"
                                name="lines[<?= $line ?>][modifier_<?= $i ?>]"
                                value="<?= e($row['modifier_' . $i] ?? '') ?>"
                                maxlength="2"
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

<section class="clw-panel">

    <div class="clw-panel-heading">
        <h3>Correction Reason</h3>
    </div>

    <div class="re-content">

        <textarea
            name="reason"
            rows="4"
            maxlength="2000"
            required
            <?= !$editable ? 'disabled' : '' ?>><?= e(
                $revision['correction_reason']
            ) ?></textarea>

        <?php if ($editable): ?>

            <button type="submit"
                    class="clw-button primary">

                Save Corrected Claim

            </button>

        <?php endif; ?>

    </div>

</section>

</form>

</body>
</html>
