<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/charge-functions.php';

requirePermission('charges.manage');

$pageTitle = 'Charge Entry Management';

[$scope, $params] = patientScope('c');

$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_records,

        COALESCE(SUM(
            CASE WHEN status <> 'void'
                THEN total_amount ELSE 0 END
        ), 0) AS total_amount,

        COALESCE(SUM(status = 'draft'), 0)
            AS drafts,

        COALESCE(SUM(status = 'ready'), 0)
            AS ready,

        COALESCE(SUM(status = 'needs_review'), 0)
            AS review

    FROM charges c
    WHERE $scope
");

$stmt->execute($params);

$stats = $stmt->fetch();

$search = is_string($_GET['search'] ?? null)
    ? mb_substr(trim($_GET['search']), 0, 100)
    : '';

$status = is_string($_GET['status'] ?? null)
    ? $_GET['status'] : '';

$statuses = chargeStatuses();

if (isset($statuses[$status])) {

    $scope .= ' AND c.status = ?';
    $params[] = $status;
}

if ($search !== '') {

    $scope .= "
        AND (
            c.charge_number LIKE ?
            OR p.first_name LIKE ?
            OR p.last_name LIKE ?
            OR p.patient_number LIKE ?
        )
    ";

    for ($i = 0; $i < 4; $i++) {
        $params[] = '%' . $search . '%';
    }
}

$stmt = $pdo->prepare("
    SELECT
        c.*,
        p.first_name,
        p.last_name,
        p.patient_number,
        pr.practice_name

    FROM charges c

    INNER JOIN patients p
        ON p.id = c.patient_id
        AND p.organization_id = c.organization_id
        AND p.practice_id = c.practice_id

    INNER JOIN practices pr
        ON pr.id = c.practice_id
        AND pr.organization_id = c.organization_id

    WHERE $scope

    ORDER BY c.id DESC
    LIMIT 200
");

$stmt->execute($params);

$charges = $stmt->fetchAll();

require __DIR__ . '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/charges.css">

<section class="welcome-section">

    <div>

        <div class="eyebrow">
            MEDX REVENUE CYCLE
        </div>

        <h1>Charge Entry Management</h1>

        <p>
            Capture, validate and manage medical charges.
        </p>

    </div>

    <a href="create.php" class="primary-btn">

        <i data-lucide="plus"></i>
        New Charge

    </a>

</section>

<div class="charge-stats">

    <?php

    $cards = [
        [
            'Total Charges',
            chargeMoney($stats['total_amount']),
            'dollar-sign',
            'teal'
        ],
        [
            'Draft Charges',
            $stats['drafts'],
            'file-text',
            'blue'
        ],
        [
            'Ready for Claim',
            $stats['ready'],
            'shield-check',
            'green'
        ],
        [
            'Needs Review',
            $stats['review'],
            'alert-triangle',
            'amber'
        ]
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

<section class="panel">

    <div class="panel-heading">

        <div>

            <h3>Charge Register</h3>

            <p>Medical billing encounters</p>

        </div>

        <span class="record-count">

            <?= count($charges) ?> displayed

        </span>

    </div>

    <form method="GET" class="filter-bar">

        <div class="search-field">

            <i data-lucide="search"></i>

            <input
                type="search"
                name="search"
                value="<?= e($search) ?>"
                placeholder="Search patient or charge...">

        </div>

        <select name="status">

            <option value="">All Statuses</option>

            <?php foreach ($statuses as $key => $label): ?>

                <option value="<?= e($key) ?>"
                    <?= $status === $key ? 'selected' : '' ?>>

                    <?= e($label) ?>

                </option>

            <?php endforeach; ?>

        </select>

        <button class="primary-btn">Filter</button>

        <a href="index.php" class="secondary-btn">
            Reset
        </a>

    </form>

    <div class="table-responsive">

        <table class="data-table">

            <thead>

                <tr>
                    <th>Charge Number</th>
                    <th>Patient</th>
                    <th>Practice</th>
                    <th>Service Date</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>

            </thead>

            <tbody>

                <?php foreach ($charges as $charge): ?>

                    <tr>

                        <td class="charge-code">

                            <?= e($charge['charge_number']) ?>

                        </td>

                        <td>

                            <?= e(
                                $charge['first_name'] . ' ' .
                                $charge['last_name']
                            ) ?>

                            <small class="charge-subtext">

                                <?= e($charge['patient_number']) ?>

                            </small>

                        </td>

                        <td><?= e($charge['practice_name']) ?></td>

                        <td><?= e(usDate($charge['service_date'])) ?></td>

                        <td>

                            <strong>

                                <?= chargeMoney($charge['total_amount']) ?>

                            </strong>

                        </td>

                        <td>

                            <span class="charge-status <?= e($charge['status']) ?>">

                                <?= e($statuses[$charge['status']]) ?>

                            </span>

                        </td>

                        <td>

                            <a class="edit-btn"
                               href="view.php?id=<?= (int)$charge['id'] ?>">

                                <i data-lucide="eye"></i>
                                View

                            </a>

                            <?php if (!in_array(
                                $charge['status'],
                                ['claimed', 'void'],
                                true
                            )): ?>

                                <a class="edit-btn"
                                   href="edit.php?id=<?= (int)$charge['id'] ?>">

                                    <i data-lucide="pencil"></i>
                                    Edit

                                </a>

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$charges): ?>

                    <tr>

                        <td colspan="7">

                            <div class="empty-state">

                                <h4>No charges found</h4>

                                <p>Create your first billing encounter.</p>

                            </div>

                        </td>

                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>