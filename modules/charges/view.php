<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/claim-functions.php';

requirePermission('charges.manage');

$id = filter_var(
    $_GET['id'] ?? 0,
    FILTER_VALIDATE_INT
) ?: 0;

$details = chargeDetails($id);

if (!$details) {

    http_response_code(404);
    exit('Charge not found.');
}

$charge = $details['charge'];

$statuses = chargeStatuses();
$generationError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePermission('claims.manage');
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) { http_response_code(403); exit('Invalid security token.'); }
    try { $newClaim = generateClaim($id); header('Location: ../claims/view.php?id=' . $newClaim); exit; }
    catch (Throwable $ex) { error_log($ex->getMessage()); $generationError = $ex instanceof PDOException ? 'Unable to generate claim.' : $ex->getMessage(); }
}
$existingClaim = claimQuery('SELECT id FROM claims WHERE organization_id = ? AND practice_id = ? AND charge_id = ?', [$charge['organization_id'], $charge['practice_id'], $id])->fetchColumn();

$pageTitle = 'Charge Details';

$success = $_SESSION['charge_success'] ?? '';

unset($_SESSION['charge_success']);

$failedRules = 0;

foreach ($details['validations'] as $rule) {

    if (
        $rule['result'] === 'failed' &&
        $rule['severity'] !== 'info'
    ) {

        $failedRules++;
    }
}

require __DIR__ . '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/charges.css">

<section class="welcome-section">

    <div>

        <div class="eyebrow">
            BILLING ENCOUNTER
        </div>

        <h1><?= e($charge['charge_number']) ?></h1>

        <p>Charge details and validation report</p>

    </div>

    <div class="charge-actions">
<?php if ($existingClaim && hasPermission('claims.view')): ?>
<a class="primary-btn" href="../claims/view.php?id=<?= (int)$existingClaim ?>">Open Claim</a>
<?php elseif ($charge['status'] === 'ready' && $charge['billing_type'] === 'insurance' && hasPermission('claims.manage')): ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>"><button class="primary-btn" type="submit">Generate Claim</button></form>
<?php endif; ?>

        <a href="index.php" class="secondary-btn">

            <i data-lucide="arrow-left"></i>
            Charge Register

        </a>

        <?php if (!in_array(
            $charge['status'],
            ['claimed', 'void'],
            true
        )): ?>

            <a href="edit.php?id=<?= $id ?>"
               class="primary-btn">

                <i data-lucide="pencil"></i>
                Edit Charge

            </a>

        <?php endif; ?>

    </div>

</section>

<?php if ($generationError): ?><p role="alert" style="color:#f87171"><?= e($generationError) ?></p><?php endif; ?>
<?php if ($success): ?>

    <div class="module-alert success-alert">

        <?= e($success) ?>

    </div>

<?php endif; ?>

<div class="charge-stats">

    <article class="metric-card">

        <div class="feature-icon teal">

            <i data-lucide="dollar-sign"></i>

        </div>

        <p>Total Charge</p>

        <h2><?= chargeMoney($charge['total_amount']) ?></h2>

    </article>

    <article class="metric-card">

        <div class="feature-icon blue">

            <i data-lucide="clipboard-list"></i>

        </div>

        <p>Diagnoses</p>

        <h2><?= count($details['diagnoses']) ?></h2>

    </article>

    <article class="metric-card">

        <div class="feature-icon purple">

            <i data-lucide="list-plus"></i>

        </div>

        <p>Service Lines</p>

        <h2><?= count($details['lines']) ?></h2>

    </article>

    <article class="metric-card">

        <div class="feature-icon amber">

            <i data-lucide="shield-check"></i>

        </div>

        <p>Review Issues</p>

        <h2><?= $failedRules ?></h2>

    </article>

</div>

<section class="panel charge-section">

    <div class="panel-heading">

        <h3>Encounter Information</h3>

        <span class="charge-status <?= e($charge['status']) ?>">

            <?= e($statuses[$charge['status']]) ?>

        </span>

    </div>

    <div class="charge-detail-grid">

        <?php

        $fields = [
            'Patient' =>
                $charge['first_name'] . ' ' .
                $charge['last_name'],

            'Patient Number' =>
                $charge['patient_number'],

            'Practice' =>
                $charge['practice_name'],

            'Rendering Provider' =>
                $charge['provider_name'],

            'Insurance' =>
                $charge['payer_name'] ?: 'Self Pay',

            'Service Date' =>
                usDate($charge['service_date']),

            'Place of Service' =>
                $charge['place_of_service'],

            'Billing Type' =>
                ucwords(str_replace(
                    '_',
                    ' ',
                    $charge['billing_type']
                ))
        ];

        ?>

        <?php foreach ($fields as $label => $value): ?>

            <div class="charge-detail-item">

                <span><?= e($label) ?></span>

                <strong><?= e($value) ?></strong>

            </div>

        <?php endforeach; ?>

    </div>

</section>

<section class="panel charge-section">

    <div class="panel-heading">

        <h3>Diagnosis Codes</h3>

    </div>

    <div class="table-responsive">

        <table class="data-table">

            <thead>

                <tr>
                    <th>Pointer</th>
                    <th>Code</th>
                    <th>Description</th>
                </tr>

            </thead>

            <tbody>

                <?php foreach ($details['diagnoses'] as $diagnosis): ?>

                    <tr>

                        <td>

                            <?= chr(
                                64 + (int)$diagnosis['diagnosis_position']
                            ) ?>

                        </td>

                        <td class="charge-code">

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

<section class="panel charge-section">

    <div class="panel-heading">

        <h3>Procedure & Service Lines</h3>

    </div>

    <div class="table-responsive">

        <table class="data-table">

            <thead>

                <tr>
                    <th>Procedure</th>
                    <th>Modifiers</th>
                    <th>Pointers</th>
                    <th>Units</th>
                    <th>Rate</th>
                    <th>Total</th>
                </tr>

            </thead>

            <tbody>

                <?php foreach ($details['lines'] as $line): ?>

                    <tr>

                        <td>

                            <strong class="charge-code">

                                <?= e($line['code_snapshot']) ?>

                            </strong>

                            <small class="charge-subtext">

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

                        <td>

                            <?= e(implode(', ', array_map(
                                fn($position) => chr(64 + $position),
                                $line['pointers']
                            ))) ?>

                        </td>

                        <td><?= e($line['units']) ?></td>

                        <td><?= chargeMoney($line['unit_charge']) ?></td>

                        <td>

                            <strong>

                                <?= chargeMoney($line['line_total']) ?>

                            </strong>

                        </td>

                    </tr>

                <?php endforeach; ?>

            </tbody>

        </table>

    </div>

</section>

<section class="panel charge-section">

    <div class="panel-heading">

        <div>

            <h3>Smart Charge Validation Report</h3>

            <p>Latest local rule-based validation results</p>

        </div>

        <i data-lucide="shield-check"></i>

    </div>

    <?php foreach ($details['validations'] as $rule): ?>

        <?php

        $class = $rule['result'] === 'passed'
            ? 'passed'
            : $rule['severity'];

        ?>

        <div class="charge-rule <?= e($class) ?>">

            <i data-lucide="<?= $class === 'passed'
                ? 'check-circle'
                : (
                    $class === 'info'
                    ? 'info'
                    : 'alert-triangle'
                ) ?>"></i>

            <div>

                <strong><?= e($rule['rule_name']) ?></strong>

                <p><?= e($rule['message']) ?></p>

            </div>

        </div>

    <?php endforeach; ?>

    <p class="charge-subtext">

        Local validation only. Not an official
        payer acceptance or medical necessity determination.

    </p>

</section>

<section class="panel charge-section">

    <div class="panel-heading">

        <h3>Billing Notes</h3>

    </div>

    <p><?= e($charge['notes'] ?: 'No billing notes.') ?></p>

</section>

<div class="charge-summary">

    <div>

        <div class="eyebrow">TOTAL BILLED AMOUNT</div>

        <h2><?= chargeMoney($charge['total_amount']) ?></h2>

        <p>USD · Professional billing encounter</p>

    </div>

    <span class="charge-status <?= e($charge['status']) ?>">

        <?= e($statuses[$charge['status']]) ?>

    </span>

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>