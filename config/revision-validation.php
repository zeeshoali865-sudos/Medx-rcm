<?php

declare(strict_types=1);

require_once __DIR__ .
    '/claim-revision-functions.php';

function vvGet(
    int $claimId,
    int $revisionId,
    bool $lock = false
): array {

    $claim = getClaim($claimId, $lock);

    if (
        !$claim ||
        !canAccessPractice(
            (int)$claim['practice_id']
        )
    ) {
        throw new RuntimeException(
            'Claim unavailable.'
        );
    }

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

    $revision = claimQuery($sql, [
        $claim['organization_id'],
        $claim['practice_id'],
        $claimId,
        $revisionId
    ])->fetch();

    if (!$revision) {
        throw new RuntimeException(
            'Revision unavailable.'
        );
    }

    return $revision;
}

function vvCodeExists(
    int $org,
    string $code,
    array $types,
    string $dos
): bool {

    $marks = implode(
        ',',
        array_fill(0, count($types), '?')
    );

    return (bool)claimQuery("
        SELECT id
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
    ))->fetchColumn();
}

function vvCheck(array $revision): array
{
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

    $claim = $data['claim'];

    $org = (int)$revision['organization_id'];

    $dos = (string)$claim['service_date'];

    $rules = [];

    $add = function (
        string $name,
        bool $passed,
        string $message
    ) use (&$rules): void {

        $rules[] = [
            'name' => $name,
            'passed' => $passed,
            'message' => $message
        ];
    };

    $add(
        'Replacement Frequency',
        $revision['frequency_code'] === '7'
            && ($data['frequency_code'] ?? '') === '7',
        'Replacement frequency must be 7.'
    );

    $add(
        'Original Payer Reference',
        trim(
            $revision['original_payer_reference']
        ) !== ''
        && ($data['original_payer_reference'] ?? '')
            === $revision['original_payer_reference'],
        'Original payer reference is required.'
    );

    $add(
        'Date of Service',
        validPatientDate($dos)
            && $dos <= gmdate('Y-m-d'),
        'Valid service date is required.'
    );

    $add(
        'Place of Service',
        array_key_exists(
            $claim['place_of_service'],
            placeOfServices()
        ),
        'Valid POS code is required.'
    );

    $changed =
        $claim['service_date']
            !== $original['claim']['service_date']
        ||
        $claim['place_of_service']
            !== $original['claim']['place_of_service']
        ||
        $data['diagnoses']
            != $original['diagnoses']
        ||
        $data['lines']
            != $original['lines'];

    $add(
        'Actual Claim Correction',
        $changed,
        'At least one claim correction is required.'
    );

    $add(
        'Correction Reason',
        trim(
            $revision['correction_reason']
        ) !== '',
        'Correction reason is required.'
    );

    $insurance = claimQuery("
        SELECT *
        FROM patient_insurances
        WHERE organization_id = ?
          AND practice_id = ?
          AND patient_id = ?
          AND id = ?
          AND status = 'active'
    ", [
        $org,
        $revision['practice_id'],
        $claim['patient_id'],
        $claim['insurance_id']
    ])->fetch();

    $coverage = $insurance
        && !empty($insurance['member_id'])
        && (
            empty($insurance['effective_date'])
            || $insurance['effective_date'] <= $dos
        )
        && (
            empty($insurance['termination_date'])
            || $insurance['termination_date'] >= $dos
        );

    $add(
        'Insurance Coverage Dates',
        (bool)$coverage,
        'Review local insurance information.'
    );

    $provider = claimQuery("
        SELECT npi
        FROM providers
        WHERE organization_id = ?
          AND practice_id = ?
          AND id = ?
          AND status = 'active'
    ", [
        $org,
        $revision['practice_id'],
        $claim['provider_id']
    ])->fetch();

    $add(
        'Rendering Provider',
        $provider
            && validNpi((string)$provider['npi']),
        'Valid provider NPI format is required.'
    );

    $diagnoses = $data['diagnoses'] ?? [];

    $lines = $data['lines'] ?? [];

    $add(
        'Diagnosis Availability',
        count($diagnoses) >= 1
            && count($diagnoses) <= 12,
        'One to twelve diagnoses are required.'
    );

    $add(
        'Service Line Availability',
        count($lines) > 0,
        'At least one service line is required.'
    );

    $positions = [];

    $usedCodes = [];

    foreach ($diagnoses as $diagnosis) {

        $code = $diagnosis['code_snapshot'];

        $position = (int)$diagnosis[
            'diagnosis_position'
        ];

        $valid = vvCodeExists(
            $org,
            $code,
            ['icd10'],
            $dos
        )
        && !in_array($code, $usedCodes, true)
        && !in_array($position, $positions, true)
        && $position >= 1
        && $position <= 12;

        $add(
            'Diagnosis ' . $code,
            $valid,
            'Review diagnosis code and position.'
        );

        $positions[] = $position;

        $usedCodes[] = $code;
    }

    $total = 0;

    foreach ($lines as $line) {

        $code = $line['code_snapshot'];

        $lineNumber = (int)$line['line_number'];

        $add(
            'Procedure ' . $code,
            vvCodeExists(
                $org,
                $code,
                ['cpt', 'hcpcs'],
                $dos
            ),
            'Review procedure code availability.'
        );

        $modifiers = [];

        $validModifiers = true;

        for ($i = 1; $i <= 4; $i++) {

            $modifier = trim(
                (string)(
                    $line['modifier_' . $i]
                    ?? ''
                )
            );

            if ($modifier === '') {
                continue;
            }

            if (
                !preg_match(
                    '/^[A-Z0-9]{2}$/D',
                    $modifier
                )
                ||
                in_array(
                    $modifier,
                    $modifiers,
                    true
                )
            ) {
                $validModifiers = false;
            }

            $modifiers[] = $modifier;
        }

        $add(
            'Modifiers — Line ' . $lineNumber,
            $validModifiers,
            'Review modifier format and duplicates.'
        );

        $pointers = [];

        foreach (
            $data['pointers'] ?? [] as $pointer
        ) {

            if (
                (int)$pointer['claim_line_id']
                    === (int)$line['id']
            ) {
                $pointers[] = (int)$pointer[
                    'diagnosis_position'
                ];
            }
        }

        $add(
            'Diagnosis Pointers — Line ' .
                $lineNumber,

            count($pointers) >= 1
                && count($pointers) <= 4
                && !array_diff(
                    $pointers,
                    $positions
                ),

            'Review service line diagnosis pointers.'
        );

        $units = (float)$line['units'];

        $unitCharge = (float)$line['unit_charge'];

        $lineTotal = (float)$line['line_total'];

        $add(
            'Financial Check — Line ' .
                $lineNumber,

            $units > 0
                && $unitCharge >= 0
                && abs(
                    round($units * $unitCharge, 2)
                    - $lineTotal
                ) < 0.005,

            'Review units and charge amount.'
        );

        $total += $lineTotal;
    }

    $add(
        'Total Billed Amount',
        abs(
            $total - (float)$claim['total_billed']
        ) < 0.005,
        'Service line totals must reconcile.'
    );

    crValidateRequirements($claim, $lines, function ($category, $code, $name, $passed, $points, $blocking, $message, $recommendation) use ($add) {
        if ($blocking) $add($name, $passed, $message . ' ' . $recommendation);
    });

    $failed = count(array_filter(
        $rules,
        fn($rule) => !$rule['passed']
    ));

    return [
        'rules' => $rules,
        'failed' => $failed,
        'passed' => count($rules) - $failed,
        'score' => count($rules)
            ? round(
                (
                    (count($rules) - $failed)
                    / count($rules)
                ) * 100
            )
            : 0
    ];
}

function vvProcess(
    int $claimId,
    int $revisionId,
    string $action,
    bool $reviewed
): string {

    global $pdo;

    rvAccess();

    $user = requireLogin();

    if (!in_array(
        $action,
        ['validate', 'submit'],
        true
    )) {
        throw new RuntimeException(
            'Invalid action.'
        );
    }

    if ($action === 'submit') {
        requirePermission('claims.submit');
    }

    $pdo->beginTransaction();

    try {

        $revision = vvGet(
            $claimId,
            $revisionId,
            true
        );

        $currentClaim = getClaim($claimId);

        if (
            !$currentClaim ||
            !in_array(
                $currentClaim['status'],
                [
                    'accepted',
                    'denied',
                    'partially_paid'
                ],
                true
            )
        ) {
            throw new RuntimeException(
                'Original claim requires review.'
            );
        }

        if (in_array(
            $revision['status'],
            ['submitted', 'cancelled'],
            true
        )) {
            throw new RuntimeException(
                'Revision is closed.'
            );
        }

        if (
            $action === 'submit'
            && $revision['status'] !== 'ready'
        ) {
            throw new RuntimeException(
                'Validate the revision first.'
            );
        }

        if (!$reviewed) {
            throw new RuntimeException(
                'Manual review confirmation is required.'
            );
        }

        $result = vvCheck($revision);

        $result['manual_review_confirmed'] = true;

        $result['reviewed_by'] = $user['id'];

        $status = $result['failed'] === 0
            ? 'ready'
            : 'needs_review';

        $org = (int)$revision['organization_id'];

        claimQuery("
            UPDATE claim_revisions
            SET status = ?,
                validation_data = ?,
                validated_at = UTC_TIMESTAMP(),
                validated_by = ?
            WHERE id = ?
              AND organization_id = ?
              AND claim_id = ?
        ", [
            $status,
            json_encode(
                $result,
                JSON_THROW_ON_ERROR
            ),
            $user['id'],
            $revisionId,
            $org,
            $claimId
        ]);

        $message = $status === 'ready'
            ? 'Revision passed local checks and is ready for simulation.'
            : 'Revision requires further correction.';

        $auditAction = 'revision_validated';

        if (
            $action === 'submit'
            && $status === 'ready'
        ) {

            $reference = 'SIM-R7-' .
                strtoupper(
                    bin2hex(random_bytes(8))
                );

            claimQuery("
                UPDATE claim_revisions
                SET status = 'submitted',
                    submitted_at = UTC_TIMESTAMP(),
                    submitted_by = ?,
                    submission_reference = ?
                WHERE id = ?
                  AND organization_id = ?
                  AND claim_id = ?
            ", [
                $user['id'],
                $reference,
                $revisionId,
                $org,
                $claimId
            ]);

            claimQuery("
                UPDATE claim_work_actions
                SET action_status = 'approved'
                WHERE id = ?
                  AND organization_id = ?
                  AND claim_id = ?
            ", [
                $revision['request_id'],
                $org,
                $claimId
            ]);

            $auditAction =
                'revision_simulated_submission';

            $message =
                'Simulated submission recorded: ' .
                $reference;
        }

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
            $user['id'],
            $auditAction,
            $claimId,
            $message,
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);

        $pdo->commit();

        return $message;

    } catch (Throwable $exception) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }
}
