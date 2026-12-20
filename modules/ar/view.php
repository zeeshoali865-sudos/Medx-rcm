<?php

require_once __DIR__ . '/../../config/ar-functions.php';

$id = (int)($_GET['id'] ?? 0);

$a = getARAccount($id);

if (!$a) {
    http_response_code(404);
    exit('AR account not found.');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Invalid security token.');
        }

        $action = (string)($_POST['action'] ?? '');

        if ($action === 'update') {

            updateARAccount($id, $_POST);

        } elseif ($action === 'note') {

            addARNote($id, $_POST);

        } elseif ($action === 'task') {

            createARTask($id, $_POST);

        } else {

            throw new RuntimeException('Invalid action.');
        }

        header('Location: view.php?id=' . $id);
        exit;

    } catch (Throwable $e) {

        $error = $e instanceof PDOException
            ? 'AR account update failed.'
            : $e->getMessage();
    }
}

$employees = arEmployees((int)$a['practice_id']);

$notes = claimQuery("
    SELECT n.*, u.full_name
    FROM ar_notes n
    INNER JOIN users u
        ON u.id = n.created_by
    WHERE n.organization_id = ?
      AND n.ar_account_id = ?
    ORDER BY n.id DESC
    LIMIT 100
", [$a['organization_id'], $id])->fetchAll();

$history = claimQuery("
    SELECT h.*, u.full_name
    FROM ar_history h
    INNER JOIN users u
        ON u.id = h.changed_by
    WHERE h.organization_id = ?
      AND h.ar_account_id = ?
    ORDER BY h.id DESC
    LIMIT 100
", [$a['organization_id'], $id])->fetchAll();

$days = arAge($a['service_date'], $a['timezone']);

$live = null;

foreach (arRows() as $row) {

    if ((int)$row['claim_id'] === (int)$a['claim_id']) {
        $live = $row;
        break;
    }
}

$score = $live['live_score'] ?? 0;
$priority = $live['live_priority'] ?? 'low';

$pageTitle = 'AR Account Details';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/ar.css">

<div class="ar-hero">

    <div>

        <span class="ar-eyebrow">COLLECTION ACCOUNT PROFILE</span>

        <h1><?= e($a['ar_number']) ?></h1>

        <p>
            <?= e($a['patient_name']) ?> |
            <?= e($a['claim_number']) ?>
        </p>

    </div>

    <a href="worklist.php" class="secondary-btn">Back to Worklist</a>

</div>

<?php if ($error): ?>

    <div class="module-alert error-alert"><?= e($error) ?></div>

<?php endif; ?>

<div class="ar-stats">

    <?php foreach ([
        'Total Billed' => paymentMoney($a['total_billed']),
        'Total Paid' => paymentMoney($a['total_paid']),
        'Adjustments' => paymentMoney($a['total_adjustment']),
        'Outstanding' => paymentMoney($a['outstanding_balance'])
    ] as $label => $value): ?>

        <div class="ar-stat">

            <span><?= e($label) ?></span>

            <h2><?= e($value) ?></h2>

        </div>

    <?php endforeach; ?>

</div>

<div class="ar-panel">

    <h2>Smart AR Priority Assessment</h2>

    <div class="ar-score-layout">

        <div class="ar-score-ring"
             style="--score:<?= (int)$score ?>">

            <div>

                <strong><?= (int)$score ?></strong>

                <small>PRIORITY</small>

            </div>

        </div>

        <div>

            <span class="ar-badge <?= e($priority) ?>">
                <?= e(arLabel($priority)) ?> Priority
            </span>

            <p>Account Age: <?= $days ?> days</p>

            <p>
                Patient Balance:
                <?= paymentMoney($a['patient_responsibility']) ?>
            </p>

            <p>
                <?= e($live['recommendation'] ??
                    'Review account financial status.') ?>
            </p>

        </div>

    </div>

    <?php if (
        $a['status'] === 'resolved' &&
        paymentCents($a['outstanding_balance']) > 0
    ): ?>

        <div class="ar-notice">
            Balance reopened. Update the collection workflow.
        </div>

    <?php endif; ?>

</div>

<form method="POST" class="ar-panel">

    <h2>Collection Workflow</h2>

    <input type="hidden"
           name="csrf_token"
           value="<?= e($_SESSION['csrf_token']) ?>">

    <input type="hidden" name="action" value="update">

    <div class="ar-form-grid">

        <div class="module-field">

            <label>Workflow Status</label>

            <select name="status">

                <?php foreach ([
                    'open',
                    'in_progress',
                    'payer_review',
                    'patient_followup',
                    'escalated',
                    'resolved'
                ] as $status): ?>

                    <option value="<?= e($status) ?>"
                        <?= $a['status'] === $status ? 'selected' : '' ?>>

                        <?= e(arLabel($status)) ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="module-field">

            <label>Assigned Employee</label>

            <select name="assigned_to">

                <option value="0">Unassigned</option>

                <?php foreach ($employees as $employee): ?>

                    <option value="<?= (int)$employee['id'] ?>"
                        <?= (int)$a['assigned_to'] ===
                            (int)$employee['id'] ? 'selected' : '' ?>>

                        <?= e($employee['full_name']) ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="module-field">

            <label>Next Follow-up Date</label>

            <input type="date"
                   name="next_followup_date"
                   value="<?= e($a['next_followup_date']) ?>">

        </div>

    </div>

    <div class="module-field ar-space">

        <label>Resolution Notes</label>

        <textarea class="ar-input"
                  name="resolution_notes"
                  maxlength="4000"
                  rows="4"><?= e($a['resolution_notes']) ?></textarea>

    </div>

    <div class="ar-actions">

        <button class="primary-btn" type="submit">
            Save Workflow
        </button>

    </div>

</form>

<form method="POST" class="ar-panel">

    <h2>Add Collection Note</h2>

    <input type="hidden"
           name="csrf_token"
           value="<?= e($_SESSION['csrf_token']) ?>">

    <input type="hidden" name="action" value="note">

    <div class="ar-form-grid">

        <div class="module-field">

            <label>Note Type</label>

            <select name="note_type">

                <?php foreach ([
                    'general',
                    'payer_communication',
                    'patient_communication',
                    'payment_review',
                    'denial_review',
                    'escalation',
                    'resolution'
                ] as $type): ?>

                    <option value="<?= e($type) ?>">
                        <?= e(arLabel($type)) ?>
                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="module-field">

            <label>Note Title</label>

            <input name="note_title"
                   maxlength="200"
                   required>

        </div>

        <div class="module-field">

            <label>Contact Reference</label>

            <input name="contact_reference" maxlength="100">

        </div>

    </div>

    <div class="module-field ar-space">

        <label>Collection Note</label>

        <textarea class="ar-input"
                  name="note_content"
                  rows="4"
                  maxlength="5000"
                  required></textarea>

    </div>

    <div class="ar-actions">

        <button class="primary-btn" type="submit">
            Add Note
        </button>

    </div>

</form>

<?php if (paymentCents($a['outstanding_balance']) > 0): ?>

<form method="POST" class="ar-panel">

    <h2>Schedule Follow-up Task</h2>

    <input type="hidden"
           name="csrf_token"
           value="<?= e($_SESSION['csrf_token']) ?>">

    <input type="hidden" name="action" value="task">

    <div class="ar-form-grid">

        <div class="module-field">

            <label>Task Title</label>

            <input name="task_title"
                   maxlength="200"
                   required>

        </div>

        <div class="module-field">

            <label>Follow-up Type</label>

            <select name="followup_type">

                <?php foreach (arTaskTypes() as $type): ?>

                    <option value="<?= e($type) ?>">
                        <?= e(arLabel($type)) ?>
                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="module-field">

            <label>Due Date</label>

            <input type="date"
                   name="due_date"
                   min="<?= arToday($a['timezone']) ?>"
                   required>

        </div>

        <div class="module-field">

            <label>Priority</label>

            <select name="priority">

                <?php foreach ([
                    'low', 'medium', 'high', 'critical'
                ] as $p): ?>

                    <option value="<?= e($p) ?>"
                        <?= $p === $priority ? 'selected' : '' ?>>

                        <?= e(arLabel($p)) ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="module-field">

            <label>Assign To</label>

            <select name="assigned_to">

                <option value="0">Unassigned</option>

                <?php foreach ($employees as $employee): ?>

                    <option value="<?= (int)$employee['id'] ?>">
                        <?= e($employee['full_name']) ?>
                    </option>

                <?php endforeach; ?>

            </select>

        </div>

    </div>

    <div class="module-field ar-space">

        <label>Task Description</label>

        <textarea class="ar-input"
                  name="task_description"
                  rows="3"
                  maxlength="4000"></textarea>

    </div>

    <div class="ar-actions">

        <button class="primary-btn" type="submit">
            Schedule Follow-up
        </button>

    </div>

</form>

<?php endif; ?>

<div class="ar-panel">

    <h2>Related Operations</h2>

    <div class="ar-actions">

        <a href="../claims/view.php?id=<?= (int)$a['claim_id'] ?>"
           class="secondary-btn">
            View Claim
        </a>

        <a href="followups.php?id=<?= $id ?>"
           class="secondary-btn">
            View Follow-ups
        </a>

        <?php if (hasPermission('payments.manage')): ?>

            <a href="../payments/create.php"
               class="primary-btn">
                Post Payment
            </a>

        <?php endif; ?>

        <?php if (hasPermission('denials.manage')): ?>

            <a href="../denials/"
               class="secondary-btn">
                Denial Management
            </a>

        <?php endif; ?>

    </div>

</div>

<div class="ar-panel">

    <h2>Collection Notes</h2>

    <?php foreach ($notes as $note): ?>

        <div class="ar-timeline">

            <strong><?= e($note['note_title']) ?></strong>

            <p><?= nl2br(e($note['note_content'])) ?></p>

            <small>
                <?= e($note['full_name']) ?> |
                <?= e($note['created_at']) ?> UTC
            </small>

        </div>

    <?php endforeach; ?>

    <?php if (!$notes): ?>

        <p class="ar-muted">No collection notes recorded.</p>

    <?php endif; ?>

</div>

<div class="ar-panel">

    <h2>Activity Timeline</h2>

    <?php foreach ($history as $event): ?>

        <div class="ar-timeline">

            <strong><?= e(arLabel($event['action'])) ?></strong>

            <p><?= e($event['remarks']) ?></p>

            <small>
                <?= e($event['full_name']) ?> |
                <?= e($event['created_at']) ?> UTC
            </small>

        </div>

    <?php endforeach; ?>

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>