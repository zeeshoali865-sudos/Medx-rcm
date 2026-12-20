<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/insurance-functions.php';

requirePermission('insurance.manage');

$pageTitle = 'Insurance Management';

[$scope, $params] = patientScope('i');

$search = is_string($_GET['search'] ?? null)
    ? mb_substr(trim($_GET['search']), 0, 100)
    : '';

$where = $scope;
$queryParams = $params;

if ($search !== '') {

    $where .= "
        AND (
            CONCAT(p.first_name, ' ', p.last_name) LIKE ?
            OR i.member_id LIKE ?
            OR py.payer_name LIKE ?
            OR p.patient_number LIKE ?
        )
    ";

    for ($x = 0; $x < 4; $x++) {
        $queryParams[] = '%' . $search . '%';
    }
}

$stmt = $pdo->prepare("
    SELECT
        i.*,
        p.first_name,
        p.last_name,
        p.patient_number,
        py.payer_name

    FROM patient_insurances i

    INNER JOIN patients p
        ON p.id = i.patient_id
        AND p.organization_id = i.organization_id
        AND p.practice_id = i.practice_id

    INNER JOIN payers py
        ON py.id = i.payer_id
        AND py.organization_id = i.organization_id

    WHERE $where
    ORDER BY i.id DESC
    LIMIT 200
");

$stmt->execute($queryParams);

$policies = $stmt->fetchAll();

$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,

        COALESCE(SUM(
            i.status = 'active'
        ), 0) AS active,

        COALESCE(SUM(
            i.eligibility_status = 'not_verified'
        ), 0) AS pending

    FROM patient_insurances i
    WHERE $scope
");

$stmt->execute($params);

$stats = $stmt->fetch();

$success = $_SESSION['insurance_success'] ?? '';

unset($_SESSION['insurance_success']);

require __DIR__ . '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/insurance.css">

<section class="welcome-section">

    <div>

        <div class="eyebrow">
            COVERAGE MANAGEMENT
        </div>

        <h1>Insurance Management</h1>

        <p>
            Manage patient insurance and payer information.
        </p>

    </div>

    <div class="insurance-actions">

        <a href="payers.php" class="secondary-btn">
            <i data-lucide="building-2"></i>
            Payer Directory
        </a>

        <a href="create.php" class="primary-btn">
            <i data-lucide="plus"></i>
            Add Insurance
        </a>

    </div>

</section>

<div class="directory-stats">

    <?php

    $cards = [
        ['Total Policies', 'total', 'shield', 'blue'],
        ['Active Records', 'active', 'shield-check', 'green'],
        ['Not Verified', 'pending', 'alert-circle', 'amber']
    ];

    ?>

    <?php foreach ($cards as $card): ?>

        <article class="metric-card">

            <div class="feature-icon <?= e($card[3]) ?>">
                <i data-lucide="<?= e($card[2]) ?>"></i>
            </div>

            <p><?= e($card[0]) ?></p>

            <h2><?= (int) $stats[$card[1]] ?></h2>

        </article>

    <?php endforeach; ?>

</div>

<?php if ($success): ?>

    <div class="module-alert success-alert">
        <?= e($success) ?>
    </div>

<?php endif; ?>

<section class="panel">

    <div class="panel-heading">

        <div>
            <h3>Insurance Policies</h3>
            <p>Patient coverage directory</p>
        </div>

        <span class="record-count">
            <?= count($policies) ?> displayed
        </span>

    </div>

    <form method="GET" class="filter-bar">

        <div class="search-field">

            <i data-lucide="search"></i>

            <input type="search"
                   name="search"
                   maxlength="100"
                   value="<?= e($search) ?>"
                   placeholder="Search patient, payer or Member ID">

        </div>

        <button type="submit" class="primary-btn">
            Search
        </button>

        <a href="index.php" class="secondary-btn">
            Reset
        </a>

    </form>

    <div class="table-responsive">

        <table class="data-table">

            <thead>

                <tr>
                    <th>Patient</th>
                    <th>Payer</th>
                    <th>Priority</th>
                    <th>Member ID</th>
                    <th>Effective Date</th>
                    <th>Record Status</th>
                    <th>Last Simulation</th>
                    <th>Actions</th>
                </tr>

            </thead>

            <tbody>

                <?php foreach ($policies as $policy): ?>

                    <tr>

                        <td>

                            <strong>
                                <?= e(
                                    $policy['first_name'] . ' ' .
                                    $policy['last_name']
                                ) ?>
                            </strong>

                            <small class="insurance-subtext">
                                <?= e($policy['patient_number']) ?>
                            </small>

                        </td>

                        <td>
                            <?= e($policy['payer_name']) ?>
                        </td>

                        <td>

                            <span class="priority-tag <?= e(
                                $policy['insurance_priority']
                            ) ?>">

                                <?= e(insuranceLabel(
                                    $policy['insurance_priority']
                                )) ?>

                            </span>

                        </td>

                        <td><?= e($policy['member_id']) ?></td>

                        <td>
                            <?= e(usDate(
                                $policy['effective_date']
                            )) ?>
                        </td>

                        <td>

                            <span class="status-tag <?= e(
                                $policy['status']
                            ) ?>">
                                <?= e(ucfirst($policy['status'])) ?>
                            </span>

                        </td>

                        <td>

                            <span class="eligibility-tag <?= e(
                                $policy['eligibility_status']
                            ) ?>">

                                <?= e(insuranceLabel(
                                    $policy['eligibility_status']
                                )) ?>

                            </span>

                        </td>

                        <td>

                            <div class="insurance-actions">

                                <a class="edit-btn"
                                   href="edit.php?id=<?= (int) $policy['id'] ?>">
                                    Edit
                                </a>

                                <?php if (
                                    hasPermission('eligibility.manage')
                                    && is_file(
                                        __DIR__ .
                                        '/../eligibility/index.php'
                                    )
                                ): ?>

                                    <a class="edit-btn"
                                       href="../eligibility/index.php?id=<?= (int) $policy['id'] ?>">
                                        Verify
                                    </a>

                                <?php endif; ?>

                            </div>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$policies): ?>

                    <tr>
                        <td colspan="8">

                            <div class="empty-state">

                                <i data-lucide="shield-check"></i>

                                <h4>No insurance policies found</h4>

                                <p>
                                    Add patient insurance to get started.
                                </p>

                            </div>

                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>