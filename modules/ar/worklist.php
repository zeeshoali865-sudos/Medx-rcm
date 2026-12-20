<?php

require_once __DIR__ . '/../../config/ar-functions.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Invalid security token.');
        }

        $id = openARAccount(
            (int)($_POST['claim_id'] ?? 0)
        );

        header('Location: view.php?id=' . $id);
        exit;

    } catch (Throwable $e) {

        $error = $e instanceof PDOException
            ? 'Unable to open AR account.'
            : $e->getMessage();
    }
}

$rows = arRows();
$summary = arSummary($rows);

$pageTitle = 'Smart AR Worklist';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/ar.css">

<div class="ar-hero">

    <div>
        <span class="ar-eyebrow">SMART COLLECTION ENGINE</span>
        <h1>Smart AR Worklist</h1>
        <p>Accounts automatically ranked by recovery urgency.</p>
    </div>

    <a href="index.php" class="secondary-btn">Back to AR</a>

</div>

<?php if ($error): ?>

    <div class="module-alert error-alert"><?= e($error) ?></div>

<?php endif; ?>

<div class="ar-stats">

    <?php foreach ([
        'Outstanding Claims' => $summary['count'],
        'Critical Accounts' => $summary['critical'],
        'Overdue Follow-ups' => $summary['overdue'],
        'Outstanding Revenue' => arMoney($summary['total'])
    ] as $label => $value): ?>

        <div class="ar-stat">

            <span><?= e($label) ?></span>

            <h2><?= e($value) ?></h2>

        </div>

    <?php endforeach; ?>

</div>

<div class="ar-panel">

    <div class="ar-panel-heading">

        <h2>Prioritized Collection Queue</h2>

        <div class="ar-filters">

            <input type="search"
                   class="ar-input"
                   id="arSearch"
                   placeholder="Search patient or claim">

            <select class="ar-input" id="arPriorityFilter">

                <option value="">All Priorities</option>
                <option value="critical">Critical</option>
                <option value="high">High</option>
                <option value="medium">Medium</option>
                <option value="low">Low</option>

            </select>

        </div>

    </div>

    <div class="table-responsive">

        <table class="data-table" id="arTable">

            <thead>
                <tr>
                    <th>Claim / Patient</th>
                    <th>Payer</th>
                    <th>Outstanding</th>
                    <th>Age</th>
                    <th>Priority</th>
                    <th>Workflow</th>
                    <th>Recommendation</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($rows as $row): ?>

                    <tr data-priority="<?= e($row['live_priority']) ?>">

                        <td>

                            <strong><?= e($row['patient_name']) ?></strong>

                            <div class="ar-code">
                                <?= e($row['claim_number']) ?>
                            </div>

                        </td>

                        <td><?= e($row['payer_name'] ?? 'Unknown') ?></td>

                        <td>
                            <?= paymentMoney($row['outstanding_balance']) ?>
                        </td>

                        <td><?= (int)$row['aging_days'] ?> days</td>

                        <td>

                            <span class="ar-badge <?= e($row['live_priority']) ?>">
                                <?= (int)$row['live_score'] ?>/100
                                <?= e(arLabel($row['live_priority'])) ?>
                            </span>

                        </td>

                        <td>
                            <?= e(arLabel(
                                $row['ar_status'] ?? 'not_started'
                            )) ?>
                        </td>

                        <td class="ar-recommendation-text">
                            <?= e($row['recommendation']) ?>
                        </td>

                        <td>

                            <?php if ($row['ar_account_id']): ?>

                                <a href="view.php?id=<?= (int)$row['ar_account_id'] ?>"
                                   class="edit-btn">
                                    Open
                                </a>

                            <?php else: ?>

                                <form method="POST">

                                    <input type="hidden"
                                           name="csrf_token"
                                           value="<?= e($_SESSION['csrf_token']) ?>">

                                    <input type="hidden"
                                           name="claim_id"
                                           value="<?= (int)$row['claim_id'] ?>">

                                    <button type="submit"
                                            class="primary-btn">
                                        Start AR
                                    </button>

                                </form>

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$rows): ?>

                    <tr>
                        <td colspan="8">No outstanding claims found.</td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<script src="<?= BASE_URL ?>assets/js/ar.js"></script>

<?php require __DIR__ . '/../../includes/footer.php'; ?>