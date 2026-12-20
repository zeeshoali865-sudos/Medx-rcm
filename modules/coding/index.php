<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/coding-functions.php';

requirePermission('coding.manage');

$user = requireLogin();

$pageTitle = 'Medical Coding Center';

$types = codingTypes();

$errors = [];

$values = [
    'code_type' => 'icd10',
    'code' => '',
    'description' => '',
    'category' => '',
    'effective_date' => '',
    'termination_date' => '',
    'status' => 'active'
];

$editId = filter_var(
    $_GET['edit'] ?? 0,
    FILTER_VALIDATE_INT
) ?: 0;

if ($editId > 0) {

    $record = getMedicalCode($editId);

    if (!$record) {
        http_response_code(404);
        exit('Medical code not found.');
    }

    $values = array_intersect_key(
        $record,
        $values
    );
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf(
        $_POST['csrf_token'] ?? null
    )) {
        http_response_code(403);
        exit('Invalid request.');
    }

    foreach ($values as $key => $value) {

        $raw = $_POST[$key] ?? '';

        if (!is_string($raw)) {
            $errors[] = 'Invalid form value.';
            continue;
        }

        $values[$key] = trim($raw);
    }

    $values['code'] =
        strtoupper($values['code']);

    if (!validCodeFormat(
        $values['code_type'],
        $values['code']
    )) {
        $errors[] = 'Invalid medical code format.';
    }

    if (
        $values['description'] === '' ||
        mb_strlen($values['description']) > 500
    ) {
        $errors[] = 'Enter a valid description.';
    }

    if (mb_strlen($values['category']) > 150) {
        $errors[] = 'Category is too long.';
    }

    foreach (
        ['effective_date', 'termination_date']
        as $field
    ) {

        if (
            $values[$field] !== '' &&
            !validPatientDate($values[$field])
        ) {
            $errors[] = 'Invalid ' .
                str_replace('_', ' ', $field);
        }
    }

    if (
        $values['effective_date'] !== '' &&
        $values['termination_date'] !== '' &&
        $values['termination_date'] <
            $values['effective_date']
    ) {
        $errors[] =
            'Termination date cannot precede effective date.';
    }

    if (!in_array(
        $values['status'],
        ['active', 'inactive'],
        true
    )) {
        $errors[] = 'Invalid status.';
    }

    if ($editId > 0 && (
        $values['code_type'] !== $record['code_type'] ||
        $values['code'] !== $record['code']
    )) {
        $errors[] =
            'Code identity cannot be changed. Create a new code instead.';
    }

    if (!$errors) {

        try {

            $pdo->beginTransaction();

            $data = $values;

            foreach ($data as $key => $value) {

                if ($value === '') {
                    $data[$key] = null;
                }
            }

            if ($editId > 0) {

                unset(
                    $data['code_type'],
                    $data['code']
                );

                $sets = [];

                foreach ($data as $key => $value) {
                    $sets[] = "`$key` = ?";
                }

                $stmt = $pdo->prepare("
                    UPDATE medical_codes
                    SET " . implode(', ', $sets) . "
                    WHERE id = ?
                      AND organization_id = ?
                ");

                $stmt->execute(
                    array_merge(
                        array_values($data),
                        [
                            $editId,
                            $user['organization_id']
                        ]
                    )
                );

                $codeId = $editId;

            } else {

                $data['organization_id'] =
                    $user['organization_id'];

                $data['is_demo'] = 1;

                $columns = array_keys($data);

                $placeholders = implode(
                    ',',
                    array_fill(
                        0,
                        count($columns),
                        '?'
                    )
                );

                $stmt = $pdo->prepare(
                    "INSERT INTO medical_codes (`" .
                    implode('`,`', $columns) .
                    "`) VALUES ($placeholders)"
                );

                $stmt->execute(
                    array_values($data)
                );

                $codeId =
                    (int) $pdo->lastInsertId();
            }

            codingAudit(
                $editId > 0
                    ? 'code_updated'
                    : 'code_created',
                $codeId
            );

            $pdo->commit();

            $_SESSION['coding_success'] =
                'Medical code saved successfully.';

            header('Location: index.php');
            exit;

        } catch (Throwable $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($exception->getMessage());

            $errors[] =
                'Unable to save code. Check for duplicate codes.';
        }
    }
}

$search = is_string($_GET['search'] ?? null)
    ? mb_substr(trim($_GET['search']), 0, 100)
    : '';

$filter = is_string($_GET['type'] ?? null)
    ? $_GET['type'] : '';

$where = 'organization_id = ?';

$params = [$user['organization_id']];

if (isset($types[$filter])) {

    $where .= ' AND code_type = ?';
    $params[] = $filter;
}

if ($search !== '') {

    $where .= "
        AND (
            code LIKE ?
            OR description LIKE ?
            OR category LIKE ?
        )
    ";

    for ($i = 0; $i < 3; $i++) {
        $params[] = '%' . $search . '%';
    }
}

$stmt = $pdo->prepare("
    SELECT *
    FROM medical_codes
    WHERE $where
    ORDER BY code_type, code
    LIMIT 200
");

$stmt->execute($params);

$codes = $stmt->fetchAll();

$stmt = $pdo->prepare("
    SELECT code_type, COUNT(*) AS total
    FROM medical_codes
    WHERE organization_id = ?
    GROUP BY code_type
");

$stmt->execute([
    $user['organization_id']
]);

$stats = array_fill_keys(
    array_keys($types),
    0
);

foreach ($stmt->fetchAll() as $row) {

    $stats[$row['code_type']] =
        (int) $row['total'];
}

$success = $_SESSION['coding_success'] ?? '';

unset($_SESSION['coding_success']);

require __DIR__ . '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/coding.css">

<section class="welcome-section">

    <div>

        <div class="eyebrow">
            MEDX CODING INTELLIGENCE
        </div>

        <h1>Medical Coding Center</h1>

        <p>
            Manage diagnosis, procedures and modifiers.
        </p>

    </div>

    <div class="coding-actions">

        <a href="mappings.php" class="secondary-btn">

            <i data-lucide="git-merge"></i>
            Code Mapping

        </a>

        <a href="validator.php" class="primary-btn">

            <i data-lucide="shield-check"></i>
            Smart Validator

        </a>

    </div>

</section>

<div class="coding-stats">

    <?php

    $icons = [
        'icd10' => ['clipboard-list', 'blue'],
        'cpt' => ['stethoscope', 'teal'],
        'hcpcs' => ['package', 'purple'],
        'modifier' => ['list-plus', 'amber']
    ];

    ?>

    <?php foreach ($types as $key => $label): ?>

        <article class="metric-card">

            <div class="feature-icon <?= e($icons[$key][1]) ?>">

                <i data-lucide="<?= e($icons[$key][0]) ?>"></i>

            </div>

            <p><?= e($label) ?></p>

            <h2><?= $stats[$key] ?></h2>

        </article>

    <?php endforeach; ?>

</div>

<div class="coding-notice">

    <i data-lucide="info"></i>

    <div>

        <strong>Local Code Library</strong>

        <p>
            Sample codes only. Not a complete or
            officially validated billing code set.
        </p>

    </div>

</div>

<?php if ($success): ?>

    <div class="module-alert success-alert">
        <?= e($success) ?>
    </div>

<?php endif; ?>

<?php if ($errors): ?>

    <div class="module-alert error-alert">

        <ul>

            <?php foreach ($errors as $error): ?>

                <li><?= e($error) ?></li>

            <?php endforeach; ?>

        </ul>

    </div>

<?php endif; ?>

<section class="panel coding-section">

    <div class="panel-heading">

        <div>

            <h3>

                <?= $editId > 0
                    ? 'Edit Medical Code'
                    : 'Add Medical Code' ?>

            </h3>

            <p>Configure local medical code records</p>

        </div>

    </div>

    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= e($_SESSION['csrf_token']) ?>">

        <div class="form-grid">

            <div class="module-field">

                <label>Code System *</label>

                <select name="code_type" required>

                    <?php foreach ($types as $key => $label): ?>

                        <option value="<?= e($key) ?>"
                            <?= $values['code_type'] === $key
                                ? 'selected' : '' ?>>

                            <?= e($label) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="module-field">

                <label>Medical Code *</label>

                <input type="text"
                       name="code"
                       maxlength="15"
                       value="<?= e($values['code']) ?>"
                       placeholder="Example: I10"
                       <?= $editId > 0 ? 'readonly' : '' ?>
                       required>

            </div>

            <div class="module-field">

                <label>Description *</label>

                <input type="text"
                       name="description"
                       maxlength="500"
                       value="<?= e($values['description']) ?>"
                       required>

            </div>

            <div class="module-field">

                <label>Category</label>

                <input type="text"
                       name="category"
                       maxlength="150"
                       value="<?= e($values['category']) ?>">

            </div>

            <?php foreach (
                [
                    'effective_date' => 'Effective Date',
                    'termination_date' => 'Termination Date'
                ] as $key => $label
            ): ?>

                <div class="module-field">

                    <label><?= e($label) ?></label>

                    <input type="date"
                           name="<?= e($key) ?>"
                           value="<?= e($values[$key]) ?>">

                </div>

            <?php endforeach; ?>

            <div class="module-field">

                <label>Status</label>

                <select name="status">

                    <?php foreach (
                        ['active', 'inactive'] as $status
                    ): ?>

                        <option value="<?= e($status) ?>"
                            <?= $values['status'] === $status
                                ? 'selected' : '' ?>>

                            <?= e(ucfirst($status)) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

        </div>

        <div class="form-actions">

            <a href="index.php" class="secondary-btn">
                Reset
            </a>

            <button type="submit" class="primary-btn">

                <i data-lucide="save"></i>
                Save Medical Code

            </button>

        </div>

    </form>

</section>

<section class="panel">

    <div class="panel-heading">

        <div>

            <h3>Medical Code Library</h3>

            <p>Search and manage medical codes</p>

        </div>

        <span class="record-count">
            <?= count($codes) ?> displayed
        </span>

    </div>

    <form method="GET" class="filter-bar">

        <div class="search-field">

            <i data-lucide="search"></i>

            <input type="search"
                   name="search"
                   value="<?= e($search) ?>"
                   placeholder="Search code or description">

        </div>

        <select name="type">

            <option value="">All Code Systems</option>

            <?php foreach ($types as $key => $label): ?>

                <option value="<?= e($key) ?>"
                    <?= $filter === $key
                        ? 'selected' : '' ?>>

                    <?= e($label) ?>

                </option>

            <?php endforeach; ?>

        </select>

        <button type="submit" class="primary-btn">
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
                    <th>Code</th>
                    <th>System</th>
                    <th>Description</th>
                    <th>Category</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>

            </thead>

            <tbody>

                <?php foreach ($codes as $code): ?>

                    <tr>

                        <td>

                            <span class="medical-code">

                                <?= e($code['code']) ?>

                            </span>

                        </td>

                        <td>

                            <span class="code-type <?= e(
                                $code['code_type']
                            ) ?>">

                                <?= e($types[$code['code_type']]) ?>

                            </span>

                        </td>

                        <td><?= e($code['description']) ?></td>

                        <td><?= e($code['category'] ?: '—') ?></td>

                        <td>

                            <span class="status-tag <?= e(
                                $code['status']
                            ) ?>">

                                <?= e(ucfirst($code['status'])) ?>

                            </span>

                        </td>

                        <td>

                            <a class="edit-btn"
                               href="?edit=<?= (int) $code['id'] ?>">

                                <i data-lucide="pencil"></i>
                                Edit

                            </a>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$codes): ?>

                    <tr>

                        <td colspan="6">

                            <div class="empty-state">

                                <h4>No medical codes found</h4>

                                <p>
                                    Add a code or change filters.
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