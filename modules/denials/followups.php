<?php

require_once __DIR__ . '/../../config/denial-functions.php';

$id = (int)($_GET['id'] ?? 0);

$error = '';

$types = [
    'payer_call',
    'documentation',
    'coding_review',
    'eligibility_review',
    'appeal_review',
    'payment_review',
    'other'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Invalid security token.');
        }

        denialTransaction(function () use ($types) {

            $user = requireLogin();

            $denialId = (int)($_POST['denial_id'] ?? 0);

            $d = getDenial($denialId, true);

            if (
                !$d ||
                !canAccessPractice((int)$d['practice_id'])
            ) {
                throw new RuntimeException('Denial unavailable.');
            }

            $action = (string)($_POST['action'] ?? '');

            if ($action === 'create') {

                $type = (string)($_POST['followup_type'] ?? '');

                if (!in_array($type, $types, true)) {
                    throw new RuntimeException('Invalid task type.');
                }

                $due = denialDateField(
                    (string)($_POST['due_date'] ?? ''),
                    true
                );

                if ($due < denialToday($d['timezone'])) {
                    throw new RuntimeException(
                        'Due date cannot be in the past.'
                    );
                }

                claimQuery("
                    INSERT INTO denial_followups (
                        organization_id,
                        denial_id,
                        task_title,
                        task_description,
                        followup_type,
                        due_date,
                        priority,
                        created_by
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ", [
                    $d['organization_id'],
                    $denialId,
                    denialText($_POST['task_title'] ?? '', 200, true),
                    denialText($_POST['task_description'] ?? '', 2000),
                    $type,
                    $due,
                    $d['priority'],
                    $user['id']
                ]);

            } elseif ($action === 'complete') {

                $stmt = claimQuery("
                    UPDATE denial_followups
                    SET status = 'completed',
                        outcome = ?,
                        completed_at = UTC_TIMESTAMP(),
                        completed_by = ?
                    WHERE organization_id = ?
                      AND denial_id = ?
                      AND id = ?
                      AND status IN ('pending', 'in_progress')
                ", [
                    denialText($_POST['outcome'] ?? '', 2000, true),
                    $user['id'],
                    $d['organization_id'],
                    $denialId,
                    (int)($_POST['task_id'] ?? 0)
                ]);

                if ($stmt->rowCount() !== 1) {
                    throw new RuntimeException('Task unavailable.');
                }

            } else {

                throw new RuntimeException('Invalid action.');
            }

            denialHistory(
                $denialId,
                $d['status'],
                $d['status'],
                'followup_' . $action,
                'Denial follow-up task updated.'
            );
        });

        header('Location: followups.php?id=' . $id);
        exit;

    } catch (Throwable $e) {

        $error = $e instanceof PDOException
            ? 'Task update failed.'
            : $e->getMessage();
    }
}

[$scope, $params] = patientScope('d');

if ($id > 0) {
    $scope .= ' AND d.id = ?';
    $params[] = $id;
}

$tasks = claimQuery("
    SELECT f.*, d.denial_number
    FROM denial_followups f
    INNER JOIN denials d
        ON d.id = f.denial_id
        AND d.organization_id = f.organization_id
    WHERE $scope
    ORDER BY f.due_date ASC
    LIMIT 200
", $params)->fetchAll();

$denials = denialList();

$pageTitle = 'Denial Follow-ups';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/denials.css">

<div class="denial-hero">

    <div>
        <span class="denial-eyebrow">RECOVERY OPERATIONS</span>
        <h1>Follow-up Worklist</h1>
        <p>Schedule and complete denial recovery tasks.</p>
    </div>

    <a href="index.php" class="secondary-btn">Back to Denials</a>

</div>

<?php if ($error): ?>

    <div class="module-alert error-alert"><?= e($error) ?></div>

<?php endif; ?>

<form method="POST" class="denial-panel">

    <h2>Create Follow-up Task</h2>

    <input type="hidden"
           name="csrf_token"
           value="<?= e($_SESSION['csrf_token']) ?>">

    <input type="hidden" name="action" value="create">

    <div class="denial-form-grid">

        <div class="module-field">

            <label>Denial</label>

            <select name="denial_id" required>

                <option value="">Select Denial</option>

                <?php foreach ($denials as $d): ?>

                    <?php if (paymentCents($d['live_balance']) > 0): ?>

                        <option value="<?= (int)$d['id'] ?>"
                            <?= $id === (int)$d['id'] ? 'selected' : '' ?>>

                            <?= e($d['denial_number']) ?>

                        </option>

                    <?php endif; ?>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="module-field">

            <label>Task Title</label>

            <input name="task_title" maxlength="200" required>

        </div>

        <div class="module-field">

            <label>Follow-up Type</label>

            <select name="followup_type">

                <?php foreach ($types as $type): ?>

                    <option value="<?= e($type) ?>">
                        <?= e(denialLabel($type)) ?>
                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="module-field">

            <label>Due Date</label>

            <input type="date" name="due_date" required>

        </div>

    </div>

    <div class="module-field denial-space">

        <label>Task Description</label>

        <textarea name="task_description"
                  class="denial-input"
                  maxlength="2000"
                  rows="3"></textarea>

    </div>

    <div class="denial-actions">

        <button type="submit" class="primary-btn">
            Create Task
        </button>

    </div>

</form>

<div class="denial-panel">

    <h2>Follow-up Tasks</h2>

    <?php foreach ($tasks as $task): ?>

        <div class="denial-task">

            <strong><?= e($task['task_title']) ?></strong>

            <p><?= e($task['denial_number']) ?></p>

            <p>
                Due: <?= usDate($task['due_date']) ?> |
                <?= e(denialLabel($task['status'])) ?>
            </p>

            <p><?= e($task['task_description']) ?></p>

            <?php if (in_array(
                $task['status'],
                ['pending', 'in_progress'],
                true
            )): ?>

                <form method="POST">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e($_SESSION['csrf_token']) ?>">

                    <input type="hidden" name="action" value="complete">

                    <input type="hidden"
                           name="denial_id"
                           value="<?= (int)$task['denial_id'] ?>">

                    <input type="hidden"
                           name="task_id"
                           value="<?= (int)$task['id'] ?>">

                    <div class="module-field">

                        <label>Task Outcome</label>

                        <textarea name="outcome"
                                  class="denial-input"
                                  maxlength="2000"
                                  rows="2"
                                  required></textarea>

                    </div>

                    <div class="denial-actions">

                        <button class="primary-btn" type="submit">
                            Mark Completed
                        </button>

                    </div>

                </form>

            <?php else: ?>

                <p><?= e($task['outcome']) ?></p>

            <?php endif; ?>

        </div>

    <?php endforeach; ?>

    <?php if (!$tasks): ?>

        <p class="denial-muted">No follow-up tasks available.</p>

    <?php endif; ?>

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>