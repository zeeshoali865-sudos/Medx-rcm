<?php

require_once __DIR__ . '/../../config/ar-functions.php';

$error = '';
$success = $_SESSION['ar_success'] ?? '';

unset($_SESSION['ar_success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Invalid security token.');
        }

        $action = (string)($_POST['action'] ?? '');

        if ($action === 'scan') {

            $count = runARIntelligence();

            $_SESSION['ar_success'] =
                $count . ' risk conditions identified or refreshed.';

        } elseif ($action === 'update') {

            updateARAlert(
                (int)($_POST['alert_id'] ?? 0),
                $_POST
            );

            $_SESSION['ar_success'] = 'Alert review saved.';

        } else {

            throw new RuntimeException('Invalid action.');
        }

        header('Location: leakage.php');
        exit;

    } catch (Throwable $e) {

        $error = $e instanceof PDOException
            ? 'Intelligence operation failed.'
            : $e->getMessage();
    }
}

$live = arRiskCandidates();
$alerts = arAlerts();

$activeKeys = [];
$exposure = [];

foreach ($live as $risk) {

    $key = $risk['claim_id'] . ':' . $risk['code'];

    $activeKeys[$key] = true;

    $claimId = (int)$risk['claim_id'];

    $exposure[$claimId] = max(
        $exposure[$claimId] ?? 0,
        paymentCents($risk['amount'])
    );
}

$pageTitle = 'Revenue Leakage Intelligence';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/ar.css">

<div class="ar-hero">

    <div>
        <span class="ar-eyebrow">FINANCIAL RISK DETECTION</span>
        <h1>Revenue Leakage Intelligence</h1>
        <p>Identify potential revenue risks before they escalate.</p>
    </div>

    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= e($_SESSION['csrf_token']) ?>">

        <input type="hidden" name="action" value="scan">

        <button class="primary-btn" type="submit">

            <i data-lucide="scan-search"></i>

            Run Intelligence Scan

        </button>

    </form>

</div>

<?php if ($error): ?>

    <div class="module-alert error-alert"><?= e($error) ?></div>

<?php endif; ?>

<?php if ($success): ?>

    <div class="module-alert success-alert"><?= e($success) ?></div>

<?php endif; ?>

<div class="ar-notice">

    Rule-based risk detection. Exposure is not confirmed revenue loss.
    Multiple alerts for the same claim are not added together.

</div>

<div class="ar-stats">

    <?php foreach ([
        'Live Risk Conditions' => count($live),
        'Claims At Risk' => count($exposure),
        'Potential Exposure' => arMoney(array_sum($exposure)),
        'Saved Alerts' => count($alerts)
    ] as $label => $value): ?>

        <div class="ar-stat">

            <span><?= e($label) ?></span>

            <h2><?= e($value) ?></h2>

        </div>

    <?php endforeach; ?>

</div>

<div class="ar-panel">

    <h2>Live Risk Detection</h2>

    <?php foreach ($live as $risk): ?>

        <div class="ar-risk">

            <div class="ar-panel-heading">

                <strong><?= e($risk['title']) ?></strong>

                <span class="ar-badge <?= e($risk['severity']) ?>">
                    <?= e(arLabel($risk['severity'])) ?>
                </span>

            </div>

            <span class="ar-code">
                <?= e($risk['claim_number']) ?>
            </span>

            <p><?= e($risk['description']) ?></p>

            <p>
                Financial Exposure:
                <strong><?= paymentMoney($risk['amount']) ?></strong>
            </p>

            <p><?= e($risk['action']) ?></p>

            <a href="../claims/view.php?id=<?= (int)$risk['claim_id'] ?>"
               class="edit-btn">
                Review Claim
            </a>

        </div>

    <?php endforeach; ?>

    <?php if (!$live): ?>

        <div class="ar-empty">

            <i data-lucide="shield-check"></i>

            <h3>No current risk conditions detected</h3>

            <p>Based on the currently implemented detection rules.</p>

        </div>

    <?php endif; ?>

</div>

<div class="ar-panel">

    <h2>Saved Financial Risk Alerts</h2>

    <?php foreach ($alerts as $alert): ?>

        <?php
        $key = $alert['claim_id'] . ':' . $alert['rule_code'];

        $stillActive = isset($activeKeys[$key]);
        ?>

        <div class="ar-risk">

            <div class="ar-panel-heading">

                <div>

                    <span class="ar-code">
                        <?= e($alert['alert_number']) ?>
                    </span>

                    <h3><?= e($alert['alert_title']) ?></h3>

                </div>

                <span class="ar-badge <?= e($alert['severity']) ?>">
                    <?= e(arLabel($alert['severity'])) ?>
                </span>

            </div>

            <p><?= e($alert['claim_number']) ?></p>

            <p><?= e($alert['recommended_action']) ?></p>

            <p class="<?= $stillActive ? 'ar-red' : 'ar-muted' ?>">

                <?= $stillActive
                    ? 'Risk condition is still present.'
                    : 'Risk condition is no longer detected.' ?>

            </p>

            <form method="POST">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e($_SESSION['csrf_token']) ?>">

                <input type="hidden" name="action" value="update">

                <input type="hidden"
                       name="alert_id"
                       value="<?= (int)$alert['id'] ?>">

                <div class="module-field">

                    <label>Review Status</label>

                    <select name="status">

                        <?php foreach ([
                            'open',
                            'acknowledged',
                            'resolved',
                            'dismissed'
                        ] as $status): ?>

                            <option value="<?= e($status) ?>"
                                <?= $alert['status'] === $status
                                    ? 'selected' : '' ?>>

                                <?= e(arLabel($status)) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="module-field ar-space">

                    <label>Review Notes</label>

                    <textarea class="ar-input"
                              name="resolution_notes"
                              rows="3"
                              maxlength="4000"><?= e($alert['resolution_notes']) ?></textarea>

                </div>

                <div class="ar-actions">

                    <button type="submit" class="primary-btn">
                        Save Review
                    </button>

                </div>

            </form>

        </div>

    <?php endforeach; ?>

    <?php if (!$alerts): ?>

        <p class="ar-muted">
            Run an intelligence scan to save detected risks.
        </p>

    <?php endif; ?>

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>