<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/claim-functions.php';

requirePermission('claims.view');

$user = requireLogin();

$id = filter_var(
    $_GET['id'] ?? 0,
    FILTER_VALIDATE_INT
) ?: 0;

$claim = getClaim($id);

if (!$claim) {
    http_response_code(404);
    exit('Claim not found.');
}

$error = '';

$success = $_SESSION['claim_success'] ?? '';
unset($_SESSION['claim_success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'scrub') {
        requirePermission('claims.manage');
    } elseif ($action === 'submit') {
        requirePermission('claims.submit');
    } elseif ($action === 'return_charge') {
        requirePermission('claims.manage');
    } else {
        http_response_code(400);
        exit('Invalid action.');
    }

    try {

        $pdo->beginTransaction();

        $claim = getClaim($id, true);

        if (
            !$claim ||
            !canAccessPractice((int)$claim['practice_id'])
        ) {
            throw new RuntimeException('Access denied.');
        }

        $org = (int)$claim['organization_id'];

        if ($action === 'scrub') {

            runClaimScrubber($id);

            $_SESSION['claim_success'] =
                'Claim validation completed.';

        } elseif ($action === 'submit') {

            if ($claim['status'] !== 'ready') {
                throw new RuntimeException(
                    'Only ready claims can be submitted.'
                );
            }

            // Revalidate before submission.

            $result = runClaimScrubber($id);

            if ($result['status'] !== 'ready') {

                $_SESSION['claim_success'] =
                    'Submission blocked by the latest validation.';

            } else {

                $submissionNumber =
                    'SIM-' . strtoupper(bin2hex(random_bytes(8)));

                claimQuery("
                    INSERT INTO claim_submissions (
                        organization_id,
                        claim_id,
                        scrub_run_id,
                        submission_number,
                        transmission_status,
                        response_status,
                        response_code,
                        response_message,
                        submitted_by,
                        responded_at
                    )
                    VALUES (
                        ?, ?, ?, ?,
                        'sent',
                        'accepted',
                        'DEMO-200',
                        'Accepted by local simulation only.',
                        ?,
                        UTC_TIMESTAMP()
                    )
                ", [
                    $org,
                    $id,
                    $result['run_id'],
                    $submissionNumber,
                    $user['id']
                ]);

                claimQuery("
                    UPDATE claims
                    SET status = 'submitted',
                        submitted_at = UTC_TIMESTAMP()
                    WHERE organization_id = ?
                      AND id = ?
                ", [$org, $id]);

                claimHistory(
                    $id,
                    'ready',
                    'submitted',
                    'simulation_submitted',
                    'Claim submitted to local simulation.'
                );

                claimQuery("
                    UPDATE claims
                    SET status = 'accepted'
                    WHERE organization_id = ?
                      AND id = ?
                ", [$org, $id]);

                claimHistory(
                    $id,
                    'submitted',
                    'accepted',
                    'simulation_accepted',
                    'Local simulation accepted the claim. No external transmission.'
                );

                $_SESSION['claim_success'] =
                    'Simulation completed. No real claim was transmitted.';
            }

        } elseif ($action === 'return_charge') {

            if (!hasPermission('charges.manage')) {
                throw new RuntimeException(
                    'Charge management permission required.'
                );
            }

            if (!in_array(
                $claim['status'],
                ['draft', 'needs_review', 'ready'],
                true
            )) {
                throw new RuntimeException(
                    'Submitted claims cannot use this correction workflow.'
                );
            }

            $submissionCount = (int)claimQuery("
                SELECT COUNT(*)
                FROM claim_submissions
                WHERE organization_id = ?
                  AND claim_id = ?
            ", [$org, $id])->fetchColumn();

            if ($submissionCount > 0) {
                throw new RuntimeException(
                    'Claim already has submission history.'
                );
            }

            // Preserve claim and scrub history.
            // Refresh the existing claim after charge correction.

            claimQuery("
                UPDATE charges
                SET status = 'needs_review'
                WHERE organization_id = ?
                  AND id = ?
                  AND status = 'claimed'
            ", [$org, $claim['charge_id']]);

            claimQuery("
                UPDATE claims
                SET status = 'needs_review',
                    readiness_score = 0,
                    risk_level = 'critical',
                    scrubbed_at = NULL
                WHERE organization_id = ?
                  AND id = ?
            ", [$org, $id]);

            claimHistory(
                $id,
                $claim['status'],
                'needs_review',
                'charge_returned',
                'Charge returned for correction.'
            );

            $pdo->commit();

            header(
                'Location: ../charges/edit.php?id=' .
                (int)$claim['charge_id']
            );

            exit;
        }

        $pdo->commit();

        header('Location: report.php?id=' . $id);
        exit;

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log($e->getMessage());

        $error = $e instanceof PDOException
            ? 'Database operation failed. Check server logs.'
            : (
                $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Unable to complete claim action.'
            );
    }
}

$claim = getClaim($id);
$org = (int)$claim['organization_id'];

$run = claimQuery("
    SELECT *
    FROM claim_scrub_runs
    WHERE organization_id = ?
      AND claim_id = ?
    ORDER BY id DESC
    LIMIT 1
", [$org, $id])->fetch();

$rules = $run ? claimQuery("
    SELECT *
    FROM claim_scrub_results
    WHERE organization_id = ?
      AND claim_id = ?
      AND scrub_run_id = ?
    ORDER BY id
", [$org, $id, $run['id']])->fetchAll() : [];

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

$history = claimQuery("
    SELECT *
    FROM claim_status_history
    WHERE organization_id = ?
      AND claim_id = ?
    ORDER BY id DESC
", [$org, $id])->fetchAll();

$submissions = claimQuery("
    SELECT *
    FROM claim_submissions
    WHERE organization_id = ?
      AND claim_id = ?
    ORDER BY id DESC
", [$org, $id])->fetchAll();

$categories = [
    'patient' => ['Patient Demographics', 20, 0],
    'insurance' => ['Insurance & Eligibility', 20, 0],
    'coding' => ['Medical Coding', 20, 0],
    'provider' => ['Provider Information', 15, 0],
    'financial' => ['Financial Validation', 15, 0],
    'duplicate' => ['Duplicate Detection', 10, 0]
];

foreach ($rules as $rule) {

    $categories[$rule['category']][2] +=
        (int)$rule['earned_points'];
}

$score = max(0, min(100, (int)$claim['readiness_score']));

$statuses = claimStatuses();

$editable = in_array(
    $claim['status'],
    ['draft', 'needs_review', 'ready'],
    true
);

$pageTitle = 'Claim Intelligence Report';

require __DIR__ . '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/claims.css">

<section class="welcome-section">

    <div>

        <div class="eyebrow">
            CLAIM INTELLIGENCE REPORT
        </div>

        <h1><?= e($claim['claim_number']) ?></h1>

        <p>Professional claim · Simulation environment</p>

    </div>

    <a href="index.php" class="secondary-btn">

        <i data-lucide="arrow-left"></i>
        Claim Register

    </a>

</section>

<?php if ($error): ?>

    <div class="module-alert error-alert">
        <?= e($error) ?>
    </div>

<?php endif; ?>

<?php if ($success): ?>

    <div class="module-alert success-alert">
        <?= e($success) ?>
    </div>

<?php endif; ?>

<div class="claim-stats">

    <?php

    $cards = [
        ['Total Billed', chargeMoney($claim['total_billed']), 'dollar-sign', 'teal'],
        ['Total Paid', chargeMoney($claim['total_paid']), 'wallet', 'green'],
        ['Outstanding', chargeMoney($claim['outstanding_balance']), 'clock', 'amber'],
        ['Claim Status', $statuses[$claim['status']], 'activity', 'blue']
    ];

    ?>

    <?php foreach ($cards as $card): ?>

        <article class="metric-card">

            <div class="feature-icon <?= e($card[3]) ?>">
                <i data-lucide="<?= e($card[2]) ?>"></i>
            </div>

            <p><?= e($card[0]) ?></p>
            <h2><?= e($card[1]) ?></h2>

        </article>

    <?php endforeach; ?>

</div>

<div class="claim-report-grid">

    <section class="panel claim-section">

        <div class="panel-heading">

            <div>
                <h3>Claim Readiness Score</h3>
                <p>Local rule-based assessment</p>
            </div>

            <i data-lucide="shield-check"></i>

        </div>

        <div class="claim-score-area">

            <div class="claim-score-ring"
                 style="--score: <?= $score ?>%">

                <div class="claim-score-inner">

                    <strong><?= $score ?></strong>

                    <span>OUT OF 100</span>

                </div>

            </div>

            <div class="claim-risk-details">

                <h2 class="claim-risk <?= e($claim['risk_level']) ?>">

                    <?= e(ucfirst($claim['risk_level'])) ?> Risk

                </h2>

                <p>
                    <?= (int)($run['passed_rules'] ?? 0) ?>
                    rules passed
                </p>

                <p>
                    <?= (int)($run['warning_count'] ?? 0) ?>
                    warnings
                </p>

                <p>
                    <?= (int)($run['blocking_errors'] ?? 0) ?>
                    blocking errors
                </p>

            </div>

        </div>

        <?php foreach ($categories as $category): ?>

            <div class="claim-category">

                <div class="claim-category-label">

                    <span><?= e($category[0]) ?></span>

                    <strong>
                        <?= $category[2] ?>/<?= $category[1] ?>
                    </strong>

                </div>

                <div class="claim-progress">

                    <div style="width: <?= (int)(
                        $category[2] / $category[1] * 100
                    ) ?>%"></div>

                </div>

            </div>

        <?php endforeach; ?>

        <p class="claim-muted">
            This score is not a prediction of payer acceptance.
        </p>

    </section>

    <section class="panel claim-section">

        <div class="panel-heading">

            <h3>Claim Information</h3>

        </div>

        <?php

        $fields = [
            'Patient' =>
                $claim['first_name'] . ' ' . $claim['last_name'],

            'Patient Number' => $claim['patient_number'],

            'Practice' => $claim['practice_name'],

            'Provider' => $claim['provider_name'],

            'Provider NPI' => $claim['npi'],

            'Payer' => $claim['payer_name'] ?? '—',

            'Date of Service' => usDate($claim['service_date']),

            'Place of Service' => $claim['place_of_service'],

            'Claim Type' => 'Professional',

            'Currency' => 'USD'
        ];

        ?>

        <?php foreach ($fields as $label => $value): ?>

            <div class="claim-info-row">

                <span><?= e($label) ?></span>

                <strong><?= e($value) ?></strong>

            </div>

        <?php endforeach; ?>

    </section>

</div>

<section class="panel claim-section">

    <div class="panel-heading">

        <div>

            <h3>Smart Correction Suggestions</h3>

            <p>Review issues before claim submission.</p>

        </div>

        <i data-lucide="lightbulb"></i>

    </div>

    <?php

    $failedRules = array_filter(
        $rules,
        fn($r) => $r['result'] === 'failed'
    );

    ?>

    <?php if (!$claim['scrubbed_at']): ?>

        <p class="claim-muted">
            Current validation is unavailable.
        </p>

    <?php elseif (!$failedRules): ?>

        <div class="claim-rule passed">

            <i data-lucide="check-circle"></i>

            <div>

                <strong>No local validation issues detected</strong>

                <p>All configured rules passed.</p>

            </div>

        </div>

    <?php else: ?>

        <?php foreach ($failedRules as $rule): ?>

            <div class="claim-rule <?= e($rule['severity']) ?>">

                <i data-lucide="alert-triangle"></i>

                <div>

                    <strong><?= e($rule['rule_name']) ?></strong>

                    <p><?= e($rule['message']) ?></p>

                    <p class="claim-recommendation">

                        Suggested action:
                        <?= e($rule['recommendation']) ?>

                    </p>

                </div>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</section>

<section class="panel claim-section">

    <div class="panel-heading">
        <h3>Detailed Validation Report</h3>
    </div>

    <?php foreach ($rules as $rule): ?>

        <div class="claim-rule <?= $rule['result'] === 'passed'
            ? 'passed'
            : e($rule['severity']) ?>">

            <i data-lucide="<?= $rule['result'] === 'passed'
                ? 'check-circle'
                : 'alert-triangle' ?>"></i>

            <div class="claim-rule-content">

                <strong><?= e($rule['rule_name']) ?></strong>

                <p><?= e($rule['message']) ?></p>

            </div>

            <strong>

                <?= (int)$rule['earned_points'] ?>/
                <?= (int)$rule['max_points'] ?>

            </strong>

        </div>

    <?php endforeach; ?>

</section>

<section class="panel claim-section">

    <div class="panel-heading">
        <h3>Claim Diagnoses</h3>
    </div>

    <div class="table-responsive">

        <table class="data-table">

            <thead>
                <tr>
                    <th>Pointer</th>
                    <th>ICD-10-CM</th>
                    <th>Description</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($diagnoses as $diagnosis): ?>

                    <tr>

                        <td>
                            <?= chr(
                                64 + (int)$diagnosis['diagnosis_position']
                            ) ?>
                        </td>

                        <td class="claim-code">
                            <?= e($diagnosis['code_snapshot']) ?>
                        </td>

                        <td>
                            <?= e($diagnosis['description_snapshot']) ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

            </tbody>

        </table>

    </div>

</section>

<section class="panel claim-section">

    <div class="panel-heading">
        <h3>Claim Service Lines</h3>
    </div>

    <div class="table-responsive">

        <table class="data-table">

            <thead>

                <tr>
                    <th>Line</th>
                    <th>Procedure</th>
                    <th>Modifiers</th>
                    <th>Units</th>
                    <th>Unit Charge</th>
                    <th>Total</th>
                </tr>

            </thead>

            <tbody>

                <?php foreach ($lines as $line): ?>

                    <tr>

                        <td><?= (int)$line['line_number'] ?></td>

                        <td>

                            <strong class="claim-code">
                                <?= e($line['code_snapshot']) ?>
                            </strong>

                            <small class="claim-muted">
                                <?= e($line['description_snapshot']) ?>
                            </small>

                        </td>

                        <td>

                            <?= e(implode(', ', array_filter([
                                $line['modifier_1'],
                                $line['modifier_2'],
                                $line['modifier_3'],
                                $line['modifier_4']
                            ])) ?: '—') ?>

                        </td>

                        <td><?= e($line['units']) ?></td>

                        <td>
                            <?= chargeMoney($line['unit_charge']) ?>
                        </td>

                        <td>
                            <?= chargeMoney($line['line_total']) ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

            </tbody>

        </table>

    </div>

</section>

<section class="panel claim-section">

    <div class="panel-heading">

        <div>

            <h3>Simulated Clearinghouse</h3>

            <p>No real insurance transmission takes place.</p>

        </div>

        <span class="claim-simulation">DEMO ONLY</span>

    </div>

    <?php foreach ($submissions as $submission): ?>

        <div class="claim-rule passed">

            <i data-lucide="send"></i>

            <div>

                <strong>
                    <?= e($submission['submission_number']) ?>
                </strong>

                <p>
                    <?= e($submission['response_message']) ?>
                </p>

                <p>
                    <?= e($submission['submitted_at']) ?> UTC
                </p>

            </div>

        </div>

    <?php endforeach; ?>

    <?php if (!$submissions): ?>

        <p class="claim-muted">
            No simulated submissions recorded.
        </p>

    <?php endif; ?>

    <div class="claim-action-bar">

        <?php if ($editable && hasPermission('claims.manage')): ?>

            <form method="POST">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e($_SESSION['csrf_token']) ?>">

                <button name="action"
                        value="scrub"
                        class="secondary-btn">

                    <i data-lucide="refresh-cw"></i>
                    Run Scrubber Again

                </button>

            </form>

        <?php endif; ?>

        <?php if (
            $claim['status'] === 'ready' &&
            hasPermission('claims.submit')
        ): ?>

            <form method="POST">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e($_SESSION['csrf_token']) ?>">

                <button name="action"
                        value="submit"
                        class="primary-btn">

                    <i data-lucide="send"></i>
                    Simulate Submission

                </button>

            </form>

        <?php endif; ?>

    </div>

</section>

<section class="panel claim-section">

    <div class="panel-heading">

        <div>
            <h3>Claim Lifecycle Timeline</h3>
            <p>Complete claim activity history</p>
        </div>

        <i data-lucide="history"></i>

    </div>

    <div class="claim-timeline">

        <?php foreach ($history as $event): ?>

            <div class="claim-timeline-item">

                <div class="claim-timeline-dot"></div>

                <div>

                    <strong>

                        <?= e(ucwords(str_replace(
                            '_',
                            ' ',
                            $event['action']
                        ))) ?>

                    </strong>

                    <p><?= e($event['remarks']) ?></p>

                    <small>
                        <?= e($event['created_at']) ?> UTC
                    </small>

                </div>

            </div>

        <?php endforeach; ?>

    </div>

</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>