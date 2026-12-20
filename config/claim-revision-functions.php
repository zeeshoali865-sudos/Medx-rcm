<?php

declare(strict_types=1);

require_once __DIR__ .
    '/claim-action-functions.php';

function rvAccess(): void
{
    requirePermission('claims.view');
    requirePermission('claims.correct');
    requirePermission('workstation.manage');
}

function rvClaim(int $id): array
{
    $claim = getClaim($id);

    if (
        !$claim ||
        !canAccessPractice(
            (int)$claim['practice_id']
        )
    ) {
        http_response_code(404);
        exit('Claim unavailable.');
    }

    return $claim;
}

function rvRequests(int $id): array
{
    rvAccess();

    $claim = rvClaim($id);

    return claimQuery("
        SELECT a.*

        FROM claim_work_actions a

        LEFT JOIN claim_revisions r
            ON r.request_id = a.id

        WHERE a.organization_id = ?
          AND a.practice_id = ?
          AND a.claim_id = ?
          AND a.action_type = 'replacement_request'
          AND a.action_status = 'pending_review'
          AND r.id IS NULL

        ORDER BY a.id DESC

    ", [
        $claim['organization_id'],
        $claim['practice_id'],
        $id
    ])->fetchAll();
}

function rvList(int $id): array
{
    rvAccess();

    $claim = rvClaim($id);

    return claimQuery("
        SELECT r.*, u.full_name

        FROM claim_revisions r

        LEFT JOIN users u
            ON u.id = r.created_by

        WHERE r.organization_id = ?
          AND r.practice_id = ?
          AND r.claim_id = ?

        ORDER BY r.revision_number DESC

    ", [
        $claim['organization_id'],
        $claim['practice_id'],
        $id
    ])->fetchAll();
}

function rvCreate(
    int $id,
    int $requestId
): int {

    global $pdo;

    rvAccess();

    $user = requireLogin();

    $pdo->beginTransaction();

    try {

        $claim = getClaim($id, true);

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

        if (!in_array(
            $claim['status'],
            [
                'accepted',
                'denied',
                'partially_paid'
            ],
            true
        )) {
            throw new RuntimeException(
                'Claim is not eligible for replacement.'
            );
        }

        $org = (int)$claim['organization_id'];

        $practice = (int)$claim['practice_id'];

        $request = claimQuery("
            SELECT *

            FROM claim_work_actions

            WHERE id = ?
              AND organization_id = ?
              AND practice_id = ?
              AND claim_id = ?
              AND action_type = 'replacement_request'
              AND action_status = 'pending_review'

            FOR UPDATE

        ", [
            $requestId,
            $org,
            $practice,
            $id
        ])->fetch();

        if (
            !$request ||
            $request['frequency_code'] !== '7' ||
            trim((string)$request[
                'original_payer_reference'
            ]) === ''
        ) {
            throw new RuntimeException(
                'Valid Code 7 request required.'
            );
        }

        $existing = claimQuery("
            SELECT id
            FROM claim_revisions
            WHERE request_id = ?
              AND organization_id = ?
              AND claim_id = ?
        ", [
            $requestId,
            $org,
            $id
        ])->fetchColumn();

        if ($existing) {

            $pdo->commit();

            return (int)$existing;
        }

        $active = claimQuery("
            SELECT id
            FROM claim_revisions
            WHERE organization_id = ?
              AND claim_id = ?
              AND status IN (
                  'draft',
                  'needs_review',
                  'ready'
              )
            LIMIT 1
        ", [$org, $id])->fetchColumn();

        if ($active) {
            throw new RuntimeException(
                'An active revision already exists.'
            );
        }

        $diagnoses = claimQuery("
            SELECT *
            FROM claim_diagnoses
            WHERE organization_id = ?
              AND claim_id = ?
            ORDER BY diagnosis_position
        ", [$org, $id])->fetchAll();

        $lines = claimQuery("
            SELECT *
            FROM claim_lines
            WHERE organization_id = ?
              AND claim_id = ?
            ORDER BY line_number
        ", [$org, $id])->fetchAll();

        $pointers = claimQuery("
            SELECT *
            FROM claim_line_diagnoses
            WHERE organization_id = ?
              AND claim_id = ?
        ", [$org, $id])->fetchAll();

        if (!$diagnoses || !$lines) {
            throw new RuntimeException(
                'Claim has incomplete coding.'
            );
        }

        $snapshot = [
            'claim' => $claim,
            'diagnoses' => $diagnoses,
            'lines' => $lines,
            'pointers' => $pointers
        ];

        $corrected = $snapshot;

        $corrected['frequency_code'] = '7';

        $corrected['original_payer_reference'] =
            $request['original_payer_reference'];

        $version = (int)claimQuery("
            SELECT COALESCE(
                MAX(revision_number), 0
            ) + 1

            FROM claim_revisions

            WHERE organization_id = ?
              AND claim_id = ?

        ", [$org, $id])->fetchColumn();

        claimQuery("
            INSERT INTO claim_revisions (
                organization_id,
                practice_id,
                claim_id,
                revision_number,
                request_id,
                frequency_code,
                original_payer_reference,
                original_snapshot,
                corrected_snapshot,
                correction_reason,
                status,
                created_by
            )

            VALUES (
                ?, ?, ?, ?, ?,
                '7', ?, ?, ?, ?,
                'draft', ?
            )

        ", [
            $org,
            $practice,
            $id,
            $version,
            $requestId,
            $request['original_payer_reference'],
            json_encode(
                $snapshot,
                JSON_THROW_ON_ERROR
            ),
            json_encode(
                $corrected,
                JSON_THROW_ON_ERROR
            ),
            $request['notes'],
            $user['id']
        ]);

        $revisionId = (int)$pdo->lastInsertId();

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
                'claim_revision_created',
                'claims',
                ?, ?, ?
            )

        ", [
            $org,
            $user['id'],
            $id,
            'Code 7 revision V' .
                $version . ' created.',
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);

        $pdo->commit();

        return $revisionId;

    } catch (Throwable $exception) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }
}
