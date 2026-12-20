<?php

require_once __DIR__ . '/../../config/denial-functions.php';

$rows = denialList();

$rules = denialRules();

$frequency = [];

foreach ($rows as $row) {

    $code = $row['group_code'] . '-' . $row['reason_code'];

    if (!isset($frequency[$code])) {

        $frequency[$code] = [
            'count' => 0,
            'amount' => 0,
            'category' => $row['category_name']
        ];
    }

    $frequency[$code]['count']++;

    $frequency[$code]['amount'] +=
        paymentCents($row['denial_amount']);
}

uasort($frequency, function ($a, $b) {
    return $b['count'] <=> $a['count'];
});

$pageTitle = 'Denial Prevention Intelligence';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/denials.css">

<div class="denial-hero">

    <div>
        <span class="denial-eyebrow">RULE-BASED INTELLIGENCE</span>
        <h1>Denial Prevention Center</h1>
        <p>Identify recurring denial patterns and preventive actions.</p>
    </div>

    <a href="index.php" class="secondary-btn">Back to Denials</a>

</div>

<div class="denial-panel">

    <h2>Recurring Denial Patterns</h2>

    <div class="table-responsive">

        <table class="data-table">

            <thead>
                <tr>
                    <th>Reason Code</th>
                    <th>Category</th>
                    <th>Occurrences</th>
                    <th>Denied Amount</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($frequency as $code => $item): ?>

                    <tr>

                        <td class="denial-code"><?= e($code) ?></td>

                        <td><?= e($item['category']) ?></td>

                        <td><?= (int)$item['count'] ?></td>

                        <td><?= paymentMoney($item['amount'] / 100) ?></td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$frequency): ?>

                    <tr>
                        <td colspan="4">No denial patterns recorded.</td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<div class="denial-panel">

    <h2>Intelligence Knowledge Base</h2>

    <div class="denial-knowledge-grid">

        <?php foreach ($rules as $rule): ?>

            <div class="denial-knowledge-card">

                <span class="denial-code">

                    <?= e($rule['group_code']) ?>-<?= e($rule['reason_code']) ?>

                </span>

                <h3><?= e($rule['rule_name']) ?></h3>

                <p><?= e($rule['root_cause']) ?></p>

                <strong>Prevention</strong>

                <p><?= e($rule['prevention_tip']) ?></p>

                <span class="denial-badge <?= e($rule['default_priority']) ?>">

                    <?= e(denialLabel($rule['responsible_team'])) ?>

                </span>

            </div>

        <?php endforeach; ?>

    </div>

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>