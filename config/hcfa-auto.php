<?php

declare(strict_types=1);

require_once __DIR__ . '/hcfa-functions.php';

function hcfaAutoGenerate(int $chargeId): array
{
    global $pdo;

    $result = [
        'success' => false,
        'generated' => false,
        'form_id' => null,
        'message' => ''
    ];

    if ($chargeId <= 0) {
        $result['message'] = 'Invalid charge.';
        return $result;
    }

    if (
        !hasPermission('hcfa.view') ||
        !hasPermission('hcfa.generate') ||
        !hasPermission('patients.view')
    ) {
        $result['message'] =
            'HCFA generation permission unavailable.';

        return $result;
    }

    if ($pdo->inTransaction()) {
        $result['message'] =
            'Charge transaction must be committed first.';

        return $result;
    }

    try {

        $user = requireLogin();

        $charge = hcfaCharge($chargeId);

        if (!$charge) {
            $result['message'] =
                'HCFA is not applicable to this charge.';

            return $result;
        }

        $pdo->beginTransaction();

        $locked = wsQuery("
            SELECT id
            FROM charges
            WHERE organization_id = ?
              AND practice_id = ?
              AND id = ?
              AND billing_type = 'insurance'
              AND status <> 'void'
            FOR UPDATE
        ", [
            $user['organization_id'],
            $charge['practice_id'],
            $chargeId
        ])->fetchColumn();

        if (!$locked) {
            throw new RuntimeException(
                'Charge unavailable.'
            );
        }

        $data = hcfaBuild($chargeId);

        $json = json_encode(
            $data,
            JSON_THROW_ON_ERROR
        );

        $latest = wsQuery("
            SELECT id, form_version, form_data
            FROM hcfa_forms
            WHERE organization_id = ?
              AND practice_id = ?
              AND charge_id = ?
            ORDER BY form_version DESC
            LIMIT 1
        ", [
            $user['organization_id'],
            $charge['practice_id'],
            $chargeId
        ])->fetch();

        if ($latest) {

            $previous = json_decode(
                $latest['form_data'],
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            if ($previous == $data) {

                $pdo->commit();

                return [
                    'success' => true,
                    'generated' => false,
                    'form_id' => (int)$latest['id'],
                    'message' => 'HCFA draft is already current.'
                ];
            }
        }

        $version = $latest
            ? (int)$latest['form_version'] + 1
            : 1;

        $number = 'HCFA-' .
            $chargeId . '-V' . $version;

        wsQuery("
            INSERT INTO hcfa_forms (
                organization_id,
                practice_id,
                charge_id,
                claim_id,
                form_version,
                form_number,
                form_data,
                validation_data,
                status,
                created_by
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            $user['organization_id'],
            $charge['practice_id'],
            $chargeId,
            $data['claim_id'],
            $version,
            $number,
            $json,
            json_encode(
                $data['warnings'],
                JSON_THROW_ON_ERROR
            ),
            'needs_review',
            $user['id']
        ]);

        $formId = (int)$pdo->lastInsertId();

        wsQuery("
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
                'form_generated',
                'hcfa',
                ?, ?, ?
            )
        ", [
            $user['organization_id'],
            $user['id'],
            $formId,
            'Automatic CMS-1500 draft generated.',
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);

        $pdo->commit();

        return [
            'success' => true,
            'generated' => true,
            'form_id' => $formId,
            'message' =>
                'HCFA draft version ' .
                $version .
                ' generated successfully.'
        ];

    } catch (Throwable $exception) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log(
            'HCFA automatic generation failed.'
        );

        $result['message'] =
            'HCFA generation failed. Saved charge is unaffected.';

        return $result;
    }
}
