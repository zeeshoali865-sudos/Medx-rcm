<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/insurance-functions.php';

requirePermission('insurance.manage');

$user = requireLogin();

$pageTitle = 'Payer Directory';

$errors = [];

$types = [
    'commercial',
    'medicare',
    'medicaid',
    'tricare',
    'workers_compensation',
    'other'
];

$values = [
    'payer_name' => '',
    'payer_code' => '',
    'payer_type' => 'commercial',
    'phone' => '',
    'website' => '',
    'status' => 'active'
];

$editId = filter_var(
    $_GET['edit'] ?? 0,
    FILTER_VALIDATE_INT
) ?: 0;

if ($editId > 0) {

    $stmt = $pdo->prepare("
        SELECT *
        FROM payers
        WHERE id = ?
          AND organization_id = ?
    ");

    $stmt->execute([
        $editId,
        $user['organization_id']
    ]);

    $record = $stmt->fetch();

    if (!$record) {
        http_response_code(404);
        exit('Payer not found.');
    }

    $values = array_intersect_key(
        $record,
        $values
    );
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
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

    $values['payer_code'] =
        strtoupper($values['payer_code']);

    if (
        $values['payer_name'] === '' ||
        mb_strlen($values['payer_name']) > 150
    ) {
        $errors[] = 'Enter a valid payer name.';
    }

    if (!preg_match(
        '/^[A-Z0-9_-]{2,50}$/',
        $values['payer_code']
    )) {
        $errors[] = 'Enter a valid payer code.';
    }

    if (!in_array(
        $values['payer_type'],
        $types,
        true
    )) {
        $errors[] = 'Invalid payer type.';
    }

    if (!in_array(
        $values['status'],
        ['active', 'inactive'],
        true
    )) {
        $errors[] = 'Invalid status.';
    }

    if (mb_strlen($values['phone']) > 30) {
        $errors[] = 'Phone number is too long.';
    }

    if ($values['website'] !== '') {

        if (
            mb_strlen($values['website']) > 255 ||
            !filter_var(
                $values['website'],
                FILTER_VALIDATE_URL
            ) ||
            !in_array(
                parse_url(
                    $values['website'],
                    PHP_URL_SCHEME
                ),
                ['http', 'https'],
                true
            )
        ) {
            $errors[] = 'Invalid website URL.';
        }
    }

    if (!$errors) {

        try {

            $pdo->beginTransaction();

            $data = array_values($values);

            if ($editId > 0) {

                $stmt = $pdo->prepare("
                    UPDATE payers
                    SET
                        payer_name = ?,
                        payer_code = ?,
                        payer_type = ?,
                        phone = ?,
                        website = ?,
                        status = ?
                    WHERE id = ?
                      AND organization_id = ?
                ");

                $stmt->execute(
                    array_merge(
                        $data,
                        [
                            $editId,
                            $user['organization_id']
                        ]
                    )
                );

                $payerId = $editId;

            } else {

                $stmt = $pdo->prepare("
                    INSERT INTO payers (
                        payer_name,
                        payer_code,
                        payer_type,
                        phone,
                        website,
                        status,
                        organization_id
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute(
                    array_merge(
                        $data,
                        [$user['organization_id']]
                    )
                );

                $payerId = (int) $pdo->lastInsertId();
            }

            insuranceAudit(
                $editId > 0
                    ? 'payer_updated'
                    : 'payer_created',
                $payerId,
                'payers'
            );

            $pdo->commit();

            $_SESSION['payer_success'] =
                'Payer saved successfully.';

            header('Location: payers.php');
            exit;

        } catch (Throwable $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($exception->getMessage());

            $errors[] =
                'Unable to save payer. ' .
                'Check for duplicate payer codes.';
        }
    }
}

$stmt = $pdo->prepare("
    SELECT *
    FROM payers
    WHERE organization_id = ?
    ORDER BY payer_name
");

$stmt->execute([
    $user['organization_id']
]);

$payers = $stmt->fetchAll();

$success = $_SESSION['payer_success'] ?? '';

unset($_SESSION['payer_success']);

require __DIR__ . '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/insurance.css">

<section class="welcome-section">

    <div>

        <div class="eyebrow">
            PAYER NETWORK
        </div>

        <h1>Payer Directory</h1>

        <p>Manage insurance payer master records.</p>

    </div>

    <a href="index.php" class="secondary-btn">

        <i data-lucide="arrow-left"></i>
        Insurance Management

    </a>

</section>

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

<section class="panel insurance-section">

    <div class="panel-heading">

        <h3>
            <?= $editId > 0
                ? 'Edit Payer'
                : 'Add New Payer' ?>
        </h3>

    </div>

    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= e($_SESSION['csrf_token']) ?>">

        <div class="form-grid">

            <?php

            $fields = [
                'payer_name' => ['Payer Name', 150],
                'payer_code' => ['Payer Code', 50],
                'phone' => ['Phone', 30],
                'website' => ['Website', 255]
            ];

            ?>

            <?php foreach ($fields as $key => $field): ?>

                <div class="module-field">

                    <label><?= e($field[0]) ?></label>

                    <input type="text"
                           name="<?= e($key) ?>"
                           maxlength="<?= (int) $field[1] ?>"
                           value="<?= e($values[$key]) ?>"
                           <?= in_array(
                               $key,
                               ['payer_name', 'payer_code'],
                               true
                           ) ? 'required' : '' ?>>

                </div>

            <?php endforeach; ?>

            <div class="module-field">

                <label>Payer Type</label>

                <select name="payer_type">

                    <?php foreach ($types as $type): ?>

                        <option value="<?= e($type) ?>"
                            <?= $values['payer_type'] === $type
                                ? 'selected' : '' ?>>

                            <?= e(insuranceLabel($type)) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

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

            <a href="payers.php" class="secondary-btn">
                Reset
            </a>

            <button type="submit" class="primary-btn">

                <i data-lucide="save"></i>
                Save Payer

            </button>

        </div>

    </form>

</section>

<section class="panel">

    <div class="panel-heading">

        <h3>Registered Payers</h3>

        <span class="record-count">
            <?= count($payers) ?> payers
        </span>

    </div>

    <div class="table-responsive">

        <table class="data-table">

            <thead>

                <tr>
                    <th>Payer Name</th>
                    <th>Payer Code</th>
                    <th>Type</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>

            </thead>

            <tbody>

                <?php foreach ($payers as $payer): ?>

                    <tr>

                        <td><?= e($payer['payer_name']) ?></td>

                        <td><?= e($payer['payer_code']) ?></td>

                        <td>
                            <?= e(insuranceLabel(
                                $payer['payer_type']
                            )) ?>
                        </td>

                        <td>

                            <span class="status-tag <?= e(
                                $payer['status']
                            ) ?>">

                                <?= e(ucfirst($payer['status'])) ?>

                            </span>

                        </td>

                        <td>

                            <a class="edit-btn"
                               href="?edit=<?= (int) $payer['id'] ?>">

                                <i data-lucide="pencil"></i>
                                Edit

                            </a>

                        </td>

                    </tr>

                <?php endforeach; ?>

            </tbody>

        </table>

    </div>

</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>