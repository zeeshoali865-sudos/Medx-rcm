<?php

declare(strict_types=1);

require_once __DIR__ . '/patient-account-functions.php';

function pnTypes(): array
{
    $types = [
        'general',
        'billing',
        'insurance',
        'eligibility',
        'authorization',
        'referral',
        'coding',
        'payment',
        'denial',
        'ar',
        'documentation'
    ];

    if (
        hasPermission('payments.manage') &&
        !hasPermission('medical_records.view')
    ) {
        return ['billing', 'insurance', 'payment'];
    }

    $permissions = [
        'authorization' => 'authorizations.view',
        'referral' => 'referrals.view',
        'documentation' => 'medical_records.view'
    ];

    return array_values(array_filter(
        $types,
        function ($type) use ($permissions) {
            return !isset($permissions[$type]) ||
                hasPermission($permissions[$type]);
        }
    ));
}

function pnPriorities(): array
{
    return ['normal', 'important', 'urgent'];
}

function pnList(array $patient): array
{
    requirePermission('patient_notes.view');

    $patient = paPatient((int) $patient['id']);

    $types = pnTypes();

    $placeholders = implode(
        ',',
        array_fill(0, count($types), '?')
    );

    return paQuery(
        "SELECT n.*, u.full_name
         FROM patient_notes n
         INNER JOIN users u
             ON u.id = n.created_by
         WHERE n.organization_id = ?
         AND n.practice_id = ?
         AND n.patient_id = ?
         AND n.status = 'active'
         AND n.note_type IN ($placeholders)
         ORDER BY n.is_pinned DESC, n.id DESC
         LIMIT 200",
        [
            ...paParams($patient),
            ...$types
        ]
    )->fetchAll();
}

function pnSave(array $patient, array $input): int
{
    global $pdo;

    requirePermission('patient_notes.manage');
    requirePermission('patient_notes.view');

    $user = requireLogin();

    $patient = paPatient((int) $patient['id']);

    $type = (string) ($input['note_type'] ?? '');

    $title = trim(
        (string) ($input['note_title'] ?? '')
    );

    $content = trim(
        (string) ($input['note_content'] ?? '')
    );

    $priority = (string) (
        $input['priority'] ?? 'normal'
    );

    $pinned = isset($input['is_pinned']) ? 1 : 0;

    if (!in_array($type, pnTypes(), true)) {
        throw new RuntimeException(
            'Invalid or unauthorized note type.'
        );
    }

    if (!in_array($priority, pnPriorities(), true)) {
        throw new RuntimeException(
            'Invalid note priority.'
        );
    }

    if ($title === '' || mb_strlen($title) > 200) {
        throw new RuntimeException(
            'Enter a valid note title.'
        );
    }

    if ($content === '' || mb_strlen($content) > 10000) {
        throw new RuntimeException(
            'Note content must contain 1–10000 characters.'
        );
    }

    try {

        $pdo->beginTransaction();

        paQuery(
            "INSERT INTO patient_notes (
                organization_id,
                practice_id,
                patient_id,
                note_type,
                note_title,
                note_content,
                priority,
                is_pinned,
                status,
                created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?)",
            [
                ...paParams($patient),
                $type,
                $title,
                $content,
                $priority,
                $pinned,
                $user['id']
            ]
        );

        $id = (int) $pdo->lastInsertId();

        paTimelineAdd(
            $patient,
            'note',
            'Patient Note Added',
            'An account note was recorded.',
            'patient-notes',
            $id
        );

        paQuery(
            "INSERT INTO activity_logs (
                organization_id,
                user_id,
                action,
                module,
                record_id,
                description,
                ip_address
            ) VALUES (?, ?, ?, ?, ?, ?, ?)",
            [
                $user['organization_id'],
                $user['id'],
                'patient_note_created',
                'patient-notes',
                $id,
                'Patient note created.',
                $_SERVER['REMOTE_ADDR'] ?? null
            ]
        );

        $pdo->commit();

        return $id;

    } catch (Throwable $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $ex;
    }
}