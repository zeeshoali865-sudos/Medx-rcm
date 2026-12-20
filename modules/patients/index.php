<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/patient-functions.php';

requirePermission('patients.view');

$pageTitle = 'Patients';

[$scope, $params] = patientScope();

$search = is_string($_GET['search'] ?? null)
    ? mb_substr(trim($_GET['search']), 0, 100)
    : '';

$status = is_string($_GET['status'] ?? null)
    ? $_GET['status'] : '';

if (!in_array(
    $status,
    ['', 'active', 'inactive'],
    true
)) {
    $status = '';
}

$where = $scope;
$queryParams = $params;

if ($search !== '') {

    $where .= "
        AND (
            p.patient_number LIKE ?
            OR CONCAT(
                p.first_name, ' ', p.last_name
            ) LIKE ?
            OR p.phone LIKE ?
        )
    ";

    for ($i = 0; $i < 3; $i++) {
        $queryParams[] = '%' . $search . '%';
    }
}

if ($status !== '') {

    $where .= ' AND p.status = ?';
    $queryParams[] = $status;
}

$stmt = $pdo->prepare("
    SELECT
        p.*,
        pr.practice_name
    FROM patients p
    INNER JOIN practices pr
        ON pr.id = p.practice_id
        AND pr.organization_id =
            p.organization_id
    WHERE $where
    ORDER BY p.id DESC
    LIMIT 200
");

$stmt->execute($queryParams);

$patients = $stmt->fetchAll();

$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(
            p.status = 'active'
        ), 0) AS active,
        COALESCE(SUM(
            p.status = 'inactive'
        ), 0) AS inactive
    FROM patients p
    WHERE $scope
");

$stmt->execute($params);

$stats = $stmt->fetch();

$success = $_SESSION['patient_success'] ?? '';

unset($_SESSION['patient_success']);

require __DIR__ . '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/patients.css">

<section class="welcome-section">

    <div>

        <div class="eyebrow">
            PATIENT BILLING WORKSPACE
        </div>

        <h1>Patient Management</h1>

        <p>
            Manage patient demographics and
            billing profiles.
        </p>

    </div>

    <?php if (hasPermission('patients.manage')): ?>

        <a href="create.php" class="primary-btn">

            <i data-lucide="user-plus"></i>
            Add Patient

        </a>

    <?php endif; ?>

</section>

<div class="directory-stats">

    <?php

    $cards = [
        ['Total Patients', 'total', 'users', 'blue'],
        ['Active Patients', 'active', 'user-check', 'green'],
        ['Inactive Patients', 'inactive', 'user-minus', 'amber']
    ];

    ?>

    <?php foreach ($cards as $card): ?>

        <article class="metric-card">

            <div class="feature-icon <?= e($card[3]) ?>">

                <i data-lucide="<?= e($card[2]) ?>"></i>

            </div>

            <p><?= e($card[0]) ?></p>

            <h2 class="counter"
                data-target="<?= (int) $stats[$card[1]] ?>">

                <?= (int) $stats[$card[1]] ?>

            </h2>

        </article>

    <?php endforeach; ?>

</div>

<?php if ($success): ?>

    <div class="module-alert success-alert">

        <i data-lucide="check-circle"></i>
        <?= e($success) ?>

    </div>

<?php endif; ?>

<section class="panel">

    <div class="panel-heading">

        <div>
            <h3>Patient Directory</h3>
            <p>Search authorized patient records</p>
        </div>

        <span class="record-count">
            <?= count($patients) ?> displayed
        </span>

    </div>

    <form method="GET" class="filter-bar">

        <div class="search-field">

            <i data-lucide="search"></i>

            <input type="search"
                   name="search"
                   maxlength="100"
                   placeholder="Search name, Patient ID, phone..."
                   value="<?= e($search) ?>">

        </div>

        <select name="status" aria-label="Status">

            <option value="">All Statuses</option>

            <option value="active"
                <?= $status === 'active'
                    ? 'selected' : '' ?>>
                Active
            </option>

            <option value="inactive"
                <?= $status === 'inactive'
                    ? 'selected' : '' ?>>
                Inactive
            </option>

        </select>

        <button class="primary-btn" type="submit">
            Filter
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
                    <th>Patient ID</th>
                    <th>DOB / Age</th>
                    <th>Practice</th>
                    <th>Phone</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>

            </thead>

            <tbody>

                <?php foreach ($patients as $patient): ?>

                    <tr>

                        <td>

                            <div class="record-name">

                                <div class="patient-avatar">

                                    <?= e(strtoupper(
                                        mb_substr(
                                            $patient['first_name'],
                                            0, 1
                                        ) .
                                        mb_substr(
                                            $patient['last_name'],
                                            0, 1
                                        )
                                    )) ?>

                                </div>

                                <div>

                                    <strong>
                                        <?= e(
                                            $patient['first_name'] .
                                            ' ' .
                                            $patient['last_name']
                                        ) ?>
                                    </strong>

                                    <small>
                                        <?= e(ucfirst(
                                            $patient['gender']
                                        )) ?>
                                    </small>

                                </div>

                            </div>

                        </td>

                        <td>
                            <?= e($patient['patient_number']) ?>
                        </td>

                        <td>

                            <?= e(usDate(
                                $patient['date_of_birth']
                            )) ?>

                            <small class="table-subtext">

                                <?= patientAge(
                                    $patient['date_of_birth']
                                ) ?> years

                            </small>

                        </td>

                        <td>
                            <?= e($patient['practice_name']) ?>
                        </td>

                        <td>
                            <?= e($patient['phone'] ?: '—') ?>
                        </td>

                        <td>

                            <span class="status-tag <?= e(
                                $patient['status']
                            ) ?>">

                                <?= e(ucfirst(
                                    $patient['status']
                                )) ?>

                            </span>

                        </td>

                        <td>

                            <div class="table-actions">

                                <a class="edit-btn"
                                   href="view.php?id=<?= (int) $patient['id'] ?>">

                                    <i data-lucide="eye"></i>
                                    View

                                </a>

                                <?php if (
                                    hasPermission('patients.manage')
                                ): ?>

                                    <a class="edit-btn"
                                       href="edit.php?id=<?= (int) $patient['id'] ?>">

                                        <i data-lucide="pencil"></i>
                                        Edit

                                    </a>

                                <?php endif; ?>

                            </div>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$patients): ?>

                    <tr>

                        <td colspan="7">

                            <div class="empty-state">

                                <div class="empty-icon">
                                    <i data-lucide="users"></i>
                                </div>

                                <h4>No patients found</h4>

                                <p>
                                    Add a patient or change
                                    your search filters.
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