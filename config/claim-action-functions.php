<?php

declare(strict_types=1);

require_once __DIR__ . '/claim-functions.php';

function caCanWork(): bool
{
    return hasPermission('claims.view')
        && hasPermission('workstation.manage');
}

function caBuckets(): array
{
    return claimQuery("
        SELECT id, bucket_name
        FROM rcm_buckets
        WHERE status = 'active'
        ORDER BY bucket_name
    ")->fetchAll();
}

function caHistory(int $claimId): array
{
    $claim = getClaim($claimId);

    if (
        !$claim ||
        !canAccessPractice((int)$claim['practice_id'])
    ) {
        return [];
    }

    return claimQuery("
        SELECT a.*, u.full_name

        FROM claim_work_actions a

        LEFT JOIN users u
            ON u.id = a.created_by

        WHERE a.organization_id = ?
          AND a.practice_id = ?
          AND a.claim_id = ?

        ORDER BY a.id DESC

    ", [
        $claim['organization_id'],
        $claim['practice_id'],
        $claimId
    ])->fetchAll();
}

function caSave(int $claimId, array $input): string
{
    global $pdo;

    if (!caCanWork()) {
        throw new RuntimeException(
            'Permission denied.'
        );
    }

    $user = requireLogin();

    $action = $input['work_action'] ?? '';

    $notes = trim(
        (string)($input['working_notes'] ?? '')
    );

    $reference = trim(
        (string)($input['payer_reference'] ?? '')
    );

    $bucketId = filter_var(
        $input['bucket_id'] ?? 0,
        FILTER_VALIDATE_INT
    ) ?: 0;

    if (!in_array($action, [
        'bucket_change',
        'replacement_request',
        'working_note'
    ], true)) {
        throw new RuntimeException(
            'Invalid claim action.'
        );
    }

    if ($notes === '' || strlen($notes) > 5000) {
        throw new RuntimeException(
            'Enter valid working notes.'
        );
    }

    $pdo->beginTransaction();

    try {

        $claim = getClaim($claimId, true);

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

        $org = (int)$claim['organization_id'];

        $practice = (int)$claim['practice_id'];

        $previous = claimQuery("
            SELECT wi.bucket_id, b.bucket_name

            FROM rcm_work_items wi

            INNER JOIN rcm_buckets b
                ON b.id = wi.bucket_id

            WHERE wi.organization_id = ?
              AND wi.practice_id = ?
              AND wi.claim_id = ?

            FOR UPDATE

        ", [
            $org,
            $practice,
            $claimId
        ])->fetch();

        $oldBucket = $previous['bucket_name']
            ?? null;

        $newBucket = null;

        $frequency = null;

        $actionStatus = 'recorded';

        if ($action === 'bucket_change') {

            if (in_array(
                $claim['status'],
                ['paid', 'void'],
                true
            )) {
                throw new RuntimeException(
                    'Closed claims cannot be moved.'
                );
            }

            $bucket = claimQuery("
                SELECT id, bucket_name
                FROM rcm_buckets
                WHERE id = ?
                  AND status = 'active'
            ", [$bucketId])->fetch();

            if (!$bucket) {
                throw new RuntimeException(
                    'Select a valid bucket.'
                );
            }

            $newBucket = $bucket['bucket_name'];

            if (
                stripos($newBucket, 'ready') !== false &&
                $claim['status'] !== 'ready'
            ) {
                throw new RuntimeException(
                    'Claim must pass validation first.'
                );
            }

            claimQuery("
                INSERT INTO rcm_work_items (
                    organization_id,
                    practice_id,
                    claim_id,
                    bucket_id,
                    notes,
                    updated_by
                )
                VALUES (?, ?, ?, ?, ?, ?)

                ON DUPLICATE KEY UPDATE
                    bucket_id = VALUES(bucket_id),
                    notes = VALUES(notes),
                    updated_by = VALUES(updated_by)

            ", [
                $org,
                $practice,
                $claimId,
                $bucketId,
                $notes,
                $user['id']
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
                $claimId,
                $previous['bucket_id'] ?? null,
                $bucketId,
                $notes,
                $user['id']
            ]);
        }

        if ($action === 'replacement_request') {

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
                    'This claim is not eligible for a replacement request.'
                );
            }

            if (
                $reference === '' ||
                strlen($reference) > 100
            ) {
                throw new RuntimeException(
                    'Original payer claim reference is required.'
                );
            }

            $existing = claimQuery("
                SELECT id
                FROM claim_work_actions
                WHERE organization_id = ?
                  AND claim_id = ?
                  AND action_type = 'replacement_request'
                  AND action_status = 'pending_review'
                LIMIT 1
            ", [
                $org,
                $claimId
            ])->fetchColumn();

            if ($existing) {
                throw new RuntimeException(
                    'A replacement request is already pending.'
                );
            }

            $frequency = '7';

            $actionStatus = 'pending_review';
        }

        claimQuery("
            INSERT INTO claim_work_actions (
                organization_id,
                practice_id,
                claim_id,
                action_type,
                frequency_code,
                original_payer_reference,
                previous_bucket,
                new_bucket,
                notes,
                action_status,
                created_by
            )
            VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
            )
        ", [
            $org,
            $practice,
            $claimId,
            $action,
            $frequency,
            $frequency ? $reference : null,
            $oldBucket,
            $newBucket,
            $notes,
            $actionStatus,
            $user['id']
        ]);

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
            $action,
            $claimId,
            'Claim workspace action recorded.',
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);

        $pdo->commit();

        if ($action === 'replacement_request') {
            return 'Code 7 replacement request saved for review.';
        }

        if ($action === 'bucket_change') {
            return 'Claim moved to ' . $newBucket . '.';
        }

        return 'Working notes saved successfully.';

    } catch (Throwable $exception) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }
}
