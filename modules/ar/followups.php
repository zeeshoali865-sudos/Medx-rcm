<?php

require_once __DIR__ . '/../../config/ar-functions.php';

$id = (int)($_GET['id'] ?? 0);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Invalid security token.');
        }

        completeARTask(
            (int)($_POST['account_id'] ?? 0),
            (int)($_POST['task_id'] ?? 0),
            $_POST
        );

        header('Location: followups.php?id=' . $id);
        exit;

    } catch (Throwable $e) {

        $error = $e instanceof PDOException
            ? 'Task update failed.'
            : $e->getMessage();
    }
}

$tasks = arTasks($id);

$pageTitle = 'Collection Follow-ups';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/ar.css">

<div class="ar-hero">

    <div>
        <span class="ar-eyebrow">COLLECTION OPERATIONS</span>
        <h1>Collection Follow-ups</h1>
        <p>Manage scheduled payer and patient collection tasks.</p>
    </div>

    <a href="worklist.php" class="primary-btn">
        Open AR Worklist
    </a>

</div>

<?php if ($error): ?>

    <div class="module-alert error-alert"><?= e($error) ?></div>

<?php endif; ?>

<div class="ar-panel">

    <h2>Follow-up Task Register</h2>

    <?php foreach ($tasks as $task): ?>

        <?php
        $pending = in_array(
            $task['status'],
            ['pending', 'in_progress'],
            true
        );

        $overdue = $pending &&
            $task['due_date'] < arToday($task['timezone']);
        ?>

        <div class="ar-task">

            <div class="ar-panel-heading">

                <div>

                    <span class="ar-code">
                        <?= e($task['task_number']) ?>
                    </span>

                    <h3><?= e($task['task_title']) ?></h3>

                </div>

                <span class="ar-badge <?= e($task['priority']) ?>">
                    <?= e(arLabel($task['priority'])) ?>
                </span>

            </div>

            <p><?= e($task['task_description']) ?></p>

            <div class="ar-form-grid">

                <div>
                    <small>Claim</small>
                    <p><?= e($task['claim_number']) ?></p>
                </div>

                <div>
                    <small>Assigned Employee</small>
                    <p><?= e($task['assigned_name'] ?? 'Unassigned') ?></p>
                </div>

                <div>
                    <small>Due Date</small>
                    <p><?= usDate($task['due_date']) ?></p>
                </div>

                <div>
                    <small>Status</small>

                    <p class="<?= $overdue ? 'ar-red' : '' ?>">
                        <?= $overdue
                            ? 'Overdue'
                            : e(arLabel($task['status'])) ?>
                    </p>
                </div>

            </div>

            <?php if ($pending): ?>

                <form method="POST">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e($_SESSION['csrf_token']) ?>">

                    <input type="hidden"
                           name="account_id"
                           value="<?= (int)$task['ar_account_id'] ?>">

                    <input type="hidden"
                           name="task_id"
                           value="<?= (int)$task['id'] ?>">

                    <div class="module-field">

                        <label>Follow-up Outcome</label>

                        <textarea name="outcome"
                                  class="ar-input"
                                  rows="3"
                                  maxlength="4000"
                                  required></textarea>

                    </div>

                    <div class="module-field ar-space">

                        <label>Payer Reference</label>

                        <input name="payer_reference"
                               maxlength="100">

                    </div>

                    <div class="ar-actions">

                        <button type="submit" class="primary-btn">
                            Complete Task
                        </button>

                    </div>

                </form>

            <?php else: ?>

                <p><?= nl2br(e($task['outcome'])) ?></p>

            <?php endif; ?>

            <a href="view.php?id=<?= (int)$task['ar_account_id'] ?>"
               class="edit-btn">
                View AR Account
            </a>

        </div>

    <?php endforeach; ?>

    <?php if (!$tasks): ?>

        <div class="ar-empty">

            <i data-lucide="calendar-check"></i>

            <h3>No scheduled tasks</h3>

            <p>Open an AR account to schedule a collection follow-up.</p>

        </div>

    <?php endif; ?>

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>