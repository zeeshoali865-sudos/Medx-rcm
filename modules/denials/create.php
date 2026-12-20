<?php

require_once __DIR__ . '/../../config/denial-functions.php';

$claims = paymentClaims();
$rules = denialRules();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Invalid security token.');
        }

        $id = createDenial($_POST);

        header('Location: view.php?id=' . $id);
        exit;

    } catch (Throwable $e) {

        if ($e instanceof PDOException) {

            error_log($e->getMessage());

            $error = 'Database error. Denial was not recorded.';

        } else {

            $error = $e->getMessage();
        }
    }
}

$pageTitle = 'Record Denial';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/denials.css">

<div class="denial-hero">

    <div>
        <span class="denial-eyebrow">DENIAL CLASSIFICATION</span>
        <h1>Record Claim Denial</h1>
        <p>Classify a denial and generate corrective recommendations.</p>
    </div>

    <a href="index.php" class="secondary-btn">Back to Denials</a>

</div>

<?php if ($error): ?>

    <div class="module-alert error-alert">
        <?= e($error) ?>
    </div>

<?php endif; ?>

<form method="POST">

    <input type="hidden"
           name="csrf_token"
           value="<?= e($_SESSION['csrf_token']) ?>">

    <div class="denial-panel">

        <h2>Denial Information</h2>

        <div class="denial-form-grid">

            <div class="module-field">

                <label>Claim *</label>

                <select name="claim_id" required>

                    <option value="">Select Claim</option>

                    <?php foreach ($claims as $claim): ?>

                        <option value="<?= (int)$claim['id'] ?>"
                            <?= (int)($_POST['claim_id'] ?? $_GET['claim_id'] ?? 0)
                                === (int)$claim['id'] ? 'selected' : '' ?>>

                            <?= e($claim['claim_number']) ?> |
                            <?= e($claim['patient_name']) ?> |
                            <?= paymentMoney($claim['outstanding_balance']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="module-field">

                <label>Denial Reason Code *</label>

                <select name="rule_id" id="denialRule" required>

                    <option value="">Select Denial Reason</option>

                    <?php foreach ($rules as $rule): ?>

                        <option
                            value="<?= (int)$rule['id'] ?>"
                            data-cause="<?= e($rule['root_cause']) ?>"
                            data-action="<?= e($rule['recommended_action']) ?>"
                            data-team="<?= e(denialLabel($rule['responsible_team'])) ?>"
                            data-prevention="<?= e($rule['prevention_tip']) ?>"
                            <?= (int)($_POST['rule_id'] ?? 0)
                                === (int)$rule['id'] ? 'selected' : '' ?>
                        >

                            <?= e($rule['group_code']) ?>-<?= e($rule['reason_code']) ?>
                            — <?= e($rule['rule_name']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="module-field">

                <label>Denied Amount ($) *</label>

                <input type="number"
                       name="denial_amount"
                       min="0.01"
                       step="0.01"
                       value="<?= e($_POST['denial_amount'] ?? '') ?>"
                       required>

            </div>

            <div class="module-field">

                <label>Payer Reference Number</label>

                <input type="text"
                       name="payer_reference"
                       maxlength="100"
                       value="<?= e($_POST['payer_reference'] ?? '') ?>"
                       placeholder="DEMO-DENIAL-001">

            </div>

            <div class="module-field">

                <label>Denial Date *</label>

                <input type="date"
                       name="denial_date"
                       value="<?= e($_POST['denial_date'] ?? denialToday()) ?>"
                       required>

            </div>

            <div class="module-field">

                <label>Appeal Deadline</label>

                <input type="date"
                       name="appeal_deadline"
                       value="<?= e($_POST['appeal_deadline'] ?? '') ?>">

            </div>

        </div>

        <div class="module-field denial-space">

            <label>Payer Denial Description *</label>

            <textarea name="denial_description"
                      class="denial-input"
                      maxlength="2000"
                      rows="4"
                      required><?= e($_POST['denial_description'] ?? '') ?></textarea>

        </div>

    </div>

    <div class="denial-panel denial-intelligence">

        <h2>
            <i data-lucide="brain-circuit"></i>
            Smart Denial Analysis
        </h2>

        <div class="denial-analysis-grid">

            <div>
                <span>Potential Root Cause</span>
                <p id="denialCause">Select a denial reason.</p>
            </div>

            <div>
                <span>Recommended Action</span>
                <p id="denialAction">Awaiting classification.</p>
            </div>

            <div>
                <span>Responsible Department</span>
                <p id="denialTeam">Not assigned.</p>
            </div>

            <div>
                <span>Prevention Recommendation</span>
                <p id="denialPrevention">Awaiting classification.</p>
            </div>

        </div>

        <p class="denial-muted">
            Rule-based suggestions require professional review.
            Appeal deadlines must be verified against payer requirements.
        </p>

    </div>

    <div class="denial-actions">

        <a href="index.php" class="secondary-btn">Cancel</a>

        <button type="submit" class="primary-btn">
            <i data-lucide="check-circle"></i>
            Record & Analyze Denial
        </button>

    </div>

</form>

<script src="<?= BASE_URL ?>assets/js/denials.js"></script>

<?php require __DIR__ . '/../../includes/footer.php'; ?>