<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/claim-functions.php';

require_once __DIR__ .
    '/../../config/workstation-functions.php';

requirePermission('claims.view');

$user = requireLogin();

[$scope, $params] = wsScope('c');

$filters = [];

foreach ([
    'claim_number',
    'patient_name',
    'account_number',
    'dob',
    'dos_from',
    'dos_to',
    'payer_id',
    'provider_id',
    'practice_id',
    'bucket',
    'status'
] as $key) {

    $value = $_GET[$key] ?? '';

    $filters[$key] = is_string($value)
        ? trim($value)
        : '';
}

$where = [$scope];

$bucketExpression = "
    CASE
        WHEN c.status = 'paid'
            THEN 'Paid'
        WHEN c.status = 'void'
            THEN 'Void'
        WHEN c.status = 'denied'
            THEN 'Denials'
        WHEN c.status = 'rejected'
            THEN 'Rejections'
        WHEN c.status = 'ready'
            THEN 'Ready to Submit'
        WHEN c.status = 'draft'
            THEN 'Draft'
        WHEN c.status = 'needs_review'
            THEN 'Needs Review'
        WHEN c.status = 'submitted'
            THEN 'Submitted'
        WHEN c.status = 'partially_paid'
            THEN 'Payment Review'
        WHEN c.status = 'accepted'
            THEN 'Payer Follow-up'
        ELSE 'Other'
    END
";

$bucketName = "
    CASE WHEN c.status IN ('paid','void','ready') THEN ($bucketExpression)
         WHEN b.bucket_name = 'Ready to Submit' THEN ($bucketExpression)
         ELSE COALESCE(NULLIF(b.bucket_name, ''), ($bucketExpression)) END
";

$textFilters = [
    'claim_number' => 'c.claim_number',
    'patient_name' =>
        "CONCAT_WS(' ', p.first_name,
        p.middle_name, p.last_name)",
    'account_number' => 'p.patient_number'
];

foreach ($textFilters as $key => $column) {

    if ($filters[$key] !== '') {

        $where[] = "$column LIKE ?";

        $params[] = '%' .
            $filters[$key] . '%';
    }
}

$dateFilters = [
    'dob' => 'p.date_of_birth = ?',
    'dos_from' => 'c.service_date >= ?',
    'dos_to' => 'c.service_date <= ?'
];

foreach ($dateFilters as $key => $condition) {

    if (validPatientDate($filters[$key])) {

        $where[] = $condition;
        $params[] = $filters[$key];
    }
}

$idFilters = [
    'payer_id' => 'py.id',
    'provider_id' => 'c.provider_id',
    'practice_id' => 'c.practice_id'
];

foreach ($idFilters as $key => $column) {

    $value = filter_var(
        $filters[$key],
        FILTER_VALIDATE_INT
    );

    if ($value && $value > 0) {

        $where[] = "$column = ?";
        $params[] = $value;
    }
}

$statuses = claimStatuses();

if (isset($statuses[$filters['status']])) {

    $where[] = 'c.status = ?';

    $params[] = $filters['status'];
}

if ($filters['bucket'] !== '') {

    $where[] = "($bucketName) = ?";

    $params[] = $filters['bucket'];
}

$conditions = implode(' AND ', $where);

$baseSql = "
    FROM claims c

    INNER JOIN patients p
        ON p.id = c.patient_id
        AND p.organization_id = c.organization_id
        AND p.practice_id = c.practice_id

    INNER JOIN practices pr
        ON pr.id = c.practice_id
        AND pr.organization_id = c.organization_id

    INNER JOIN providers pv
        ON pv.id = c.provider_id
        AND pv.organization_id = c.organization_id
        AND pv.practice_id = c.practice_id

    LEFT JOIN patient_insurances pi
        ON pi.id = c.insurance_id
        AND pi.organization_id = c.organization_id
        AND pi.practice_id = c.practice_id
        AND pi.patient_id = c.patient_id

    LEFT JOIN payers py
        ON py.id = pi.payer_id
        AND py.organization_id = c.organization_id

    LEFT JOIN rcm_work_items wi
        ON wi.claim_id = c.id
        AND wi.organization_id = c.organization_id
        AND wi.practice_id = c.practice_id

    LEFT JOIN rcm_buckets b
        ON b.id = wi.bucket_id
";

$page = max(
    1,
    (int)($_GET['page'] ?? 1)
);

$limit = 50;

$total = (int)wsQuery("
    SELECT COUNT(*)
    $baseSql
    WHERE $conditions
", $params)->fetchColumn();

$totalPages = max(
    1,
    (int)ceil($total / $limit)
);

$page = min($page, $totalPages);

$offset = ($page - 1) * $limit;

$claims = wsQuery("
    SELECT
        c.id,
        c.charge_id,
        c.claim_number,
        c.service_date,
        c.status,
        c.total_billed,
        c.total_paid,
        c.outstanding_balance,

        p.patient_number,
        p.date_of_birth,

        CONCAT_WS(
            ' ', p.first_name, p.last_name
        ) AS patient_name,

        CONCAT_WS(
            ' ', pv.first_name, pv.last_name
        ) AS provider_name,

        pr.practice_name,

        py.payer_name,

        ($bucketName) AS bucket_name

    $baseSql

    WHERE $conditions

    ORDER BY c.id DESC

    LIMIT $limit OFFSET $offset

", $params)->fetchAll();

[$optionScope, $optionParams] = wsScope('c');

$payers = wsQuery("
    SELECT DISTINCT
        py.id,
        py.payer_name

    $baseSql

    WHERE $optionScope
      AND py.id IS NOT NULL

    ORDER BY py.payer_name

", $optionParams)->fetchAll();

$providers = wsQuery("
    SELECT DISTINCT
        pv.id,

        CONCAT_WS(
            ' ', pv.first_name, pv.last_name
        ) AS provider_name

    $baseSql

    WHERE $optionScope

    ORDER BY provider_name

", $optionParams)->fetchAll();

$practices = wsQuery("
    SELECT DISTINCT
        pr.id,
        pr.practice_name

    $baseSql

    WHERE $optionScope

    ORDER BY pr.practice_name

", $optionParams)->fetchAll();

$buckets = wsQuery("
    SELECT
        ($bucketName) AS bucket_name,
        COUNT(*) AS total

    $baseSql

    WHERE $optionScope

    GROUP BY bucket_name

    ORDER BY bucket_name

", $optionParams)->fetchAll();

function cwMoney($value): string
{
    return '$' . number_format(
        (float)$value,
        2
    );
}

function cwPageUrl(int $page): string
{
    return '?' . http_build_query(
        array_merge($_GET, ['page' => $page])
    );
}

function cwSelected($a, $b): string
{
    return (string)$a === (string)$b
        ? 'selected'
        : '';
}

$pageTitle = 'Claims Workstation';

require __DIR__ .
    '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/claim-workstation.css">

<section class="cw-heading">

    <div>

        <span class="cw-eyebrow">
            MEDX SOFT / REVENUE CYCLE
        </span>

        <h1>Claims Workstation</h1>

        <p>
            Search, review and manage claims
            from a single workspace.
        </p>

    </div>

    <?php if (hasPermission('charges.manage')): ?>

        <a class="cw-primary"
           href="<?= BASE_URL ?>modules/charges/create.php">

            <i data-lucide="plus"></i>

            New Charge

        </a>

    <?php endif; ?>

</section>


<!-- MEDX_READY_QUEUE -->

<?php

[$readyScope, $readyParams] =
    wsScope('c');

$readyRevisionCount = (int)claimQuery("
    SELECT COUNT(*)

    FROM claim_revisions r

    INNER JOIN claims c
        ON c.id = r.claim_id
        AND c.organization_id =
            r.organization_id
        AND c.practice_id =
            r.practice_id

    WHERE ($readyScope)
      AND r.status = 'ready'

", $readyParams)->fetchColumn();

?>

<?php if (
    hasPermission('claims.correct') &&
    hasPermission('workstation.manage')
): ?>

    <div style="
        display:flex;
        align-items:center;
        gap:12px;
        margin:0 0 18px;
        flex-wrap:wrap;
    ">

        <a href="ready.php"
           class="cw-primary">

            <i data-lucide="send"></i>

            Ready to Submit — Code 7

            (<?= $readyRevisionCount ?>)

        </a>

        <span style="
            color:#94a3b8;
            font-size:12px;
        ">

            Validated replacement claims

        </span>

    </div>

<?php endif; ?>

<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px">
<?php foreach ([['Denial Worklist','denials/index.php','denials.manage'],['AR Follow-up','ar/index.php','ar.manage'],['Eligibility','eligibility/index.php','eligibility.manage'],['HCFA Register','hcfa/index.php','hcfa.view']] as $tool): ?>
<?php if (hasPermission($tool[2]) && is_file(__DIR__ . '/../' . $tool[1])): ?><a class="cw-secondary" href="<?= BASE_URL ?>modules/<?= e($tool[1]) ?>"><?= e($tool[0]) ?></a><?php endif; ?>
<?php endforeach; ?>
</div>
<div class="cw-layout">


    <aside class="cw-buckets">

        <div class="cw-panel-title">

            <i data-lucide="layers"></i>

            Work Buckets

        </div>

        <a href="index.php"
           class="cw-bucket <?= $filters['bucket'] === ''
               ? 'active' : '' ?>">

            <span>All Claims</span>

            <strong>
                <?= array_sum(
                    array_column($buckets, 'total')
                ) ?>
            </strong>

        </a>

        <?php foreach ($buckets as $item): ?>

            <a class="cw-bucket <?= $filters['bucket']
                === $item['bucket_name']
                ? 'active' : '' ?>"

               href="?bucket=<?= urlencode(
                   $item['bucket_name']
               ) ?>">

                <span>
                    <?= e($item['bucket_name']) ?>
                </span>

                <strong>
                    <?= (int)$item['total'] ?>
                </strong>

            </a>

        <?php endforeach; ?>

    </aside>

    <div class="cw-main">

        <section class="cw-panel">

            <div class="cw-panel-title">

                <i data-lucide="search"></i>

                Claim Search

            </div>

            <form method="GET">

                <div class="cw-filters">

                    <label>

                        Work Bucket

                        <select name="bucket">

                            <option value="">
                                All Buckets
                            </option>

                            <?php foreach ($buckets as $item): ?>

                                <option
                                    value="<?= e($item['bucket_name']) ?>"
                                    <?= cwSelected(
                                        $filters['bucket'],
                                        $item['bucket_name']
                                    ) ?>>

                                    <?= e($item['bucket_name']) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </label>

                    <label>

                        Claim Number

                        <input name="claim_number"
                               placeholder="Claim ID"
                               value="<?= e($filters['claim_number']) ?>">

                    </label>

                    <label>

                        Patient Name

                        <input name="patient_name"
                               placeholder="First or last name"
                               value="<?= e($filters['patient_name']) ?>">

                    </label>

                    <label>

                        Account Number

                        <input name="account_number"
                               placeholder="Patient account"
                               value="<?= e($filters['account_number']) ?>">

                    </label>

                    <label>

                        Date of Birth

                        <input type="date"
                               name="dob"
                               value="<?= e($filters['dob']) ?>">

                    </label>

                    <label>

                        DOS From

                        <input type="date"
                               name="dos_from"
                               value="<?= e($filters['dos_from']) ?>">

                    </label>

                    <label>

                        DOS To

                        <input type="date"
                               name="dos_to"
                               value="<?= e($filters['dos_to']) ?>">

                    </label>

                    <label>

                        Insurance

                        <select name="payer_id">

                            <option value="">
                                All Insurances
                            </option>

                            <?php foreach ($payers as $item): ?>

                                <option
                                    value="<?= (int)$item['id'] ?>"
                                    <?= cwSelected(
                                        $filters['payer_id'],
                                        $item['id']
                                    ) ?>>

                                    <?= e($item['payer_name']) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </label>

                    <label>

                        Rendering Provider

                        <select name="provider_id">

                            <option value="">
                                All Providers
                            </option>

                            <?php foreach ($providers as $item): ?>

                                <option
                                    value="<?= (int)$item['id'] ?>"
                                    <?= cwSelected(
                                        $filters['provider_id'],
                                        $item['id']
                                    ) ?>>

                                    <?= e($item['provider_name']) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </label>

                    <label>

                        Practice

                        <select name="practice_id">

                            <option value="">
                                All Practices
                            </option>

                            <?php foreach ($practices as $item): ?>

                                <option
                                    value="<?= (int)$item['id'] ?>"
                                    <?= cwSelected(
                                        $filters['practice_id'],
                                        $item['id']
                                    ) ?>>

                                    <?= e($item['practice_name']) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </label>

                    <label>

                        Claim Status

                        <select name="status">

                            <option value="">
                                All Statuses
                            </option>

                            <?php foreach ($statuses as $key => $label): ?>

                                <option
                                    value="<?= e($key) ?>"
                                    <?= cwSelected(
                                        $filters['status'],
                                        $key
                                    ) ?>>

                                    <?= e($label) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </label>

                </div>

                <div class="cw-actions">

                    <a href="index.php"
                       class="cw-secondary">

                        <i data-lucide="rotate-ccw"></i>

                        Reset

                    </a>

                    <button type="submit"
                            class="cw-primary">

                        <i data-lucide="search"></i>

                        Search Claims

                    </button>

                </div>

            </form>

        </section>

        <section class="cw-panel cw-results">

            <div class="cw-result-heading">

                <div>

                    <h3>Claim Search Results</h3>

                    <p>
                        <?= $total ?> claims found
                    </p>

                </div>

                <span class="cw-count">

                    Page <?= $page ?>
                    of <?= $totalPages ?>

                </span>

            </div>

            <div class="cw-table-wrap">

                <table class="cw-table">

                    <thead>

                        <tr>

                            <th>Claim Number</th>
                            <th>Patient</th>
                            <th>DOB</th>
                            <th>DOS</th>
                            <th>Insurance</th>
                            <th>Provider</th>
                            <th>Billed</th>
                            <th>Balance</th>
                            <th>Bucket</th>
                            <th>Action</th>

                        </tr>

                    </thead>

                    <tbody>

                    <?php if (!$claims): ?>

                        <tr>

                            <td colspan="10"
                                class="cw-empty">

                                <i data-lucide="search-x"></i>

                                No matching claims found.

                            </td>

                        </tr>

                    <?php endif; ?>

                    <?php foreach ($claims as $claim): ?>

                        <tr>

                            <td>

                                <a class="cw-link"
                                   href="view.php?id=<?= (int)$claim['id'] ?>">

                                    <?= e($claim['claim_number']) ?>

                                </a>

                            </td>

                            <td>

                                <strong>
                                    <?= e($claim['patient_name']) ?>
                                </strong>

                                <small>
                                    <?= e($claim['patient_number']) ?>
                                </small>

                            </td>

                            <td>
                                <?= e(usDate($claim['date_of_birth'])) ?>
                            </td>

                            <td>
                                <?= e(usDate($claim['service_date'])) ?>
                            </td>

                            <td>
                                <?= e($claim['payer_name'] ?? '—') ?>
                            </td>

                            <td>
                                <?= e($claim['provider_name']) ?>
                            </td>

                            <td>
                                <?= cwMoney($claim['total_billed']) ?>
                            </td>

                            <td>
                                <?= cwMoney($claim['outstanding_balance']) ?>
                            </td>

                            <td>

                                <span class="cw-status <?= e($claim['status']) ?>">

                                    <?= e($claim['bucket_name']) ?>

                                </span>

                            </td>

                            <td>

                                <a class="cw-open"
                                   href="view.php?id=<?= (int)$claim['id'] ?>">

                                    Open

                                    <i data-lucide="arrow-up-right"></i>

                                </a>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <div class="cw-pagination">

                <?php if ($page > 1): ?>

                    <a class="cw-secondary"
                       href="<?= e(cwPageUrl($page - 1)) ?>">

                        Previous

                    </a>

                <?php endif; ?>

                <span>
                    Page <?= $page ?> of <?= $totalPages ?>
                </span>

                <?php if ($page < $totalPages): ?>

                    <a class="cw-secondary"
                       href="<?= e(cwPageUrl($page + 1)) ?>">

                        Next

                    </a>

                <?php endif; ?>

            </div>

        </section>

    </div>

</div>

<?php require __DIR__ .
    '/../../includes/footer.php'; ?>
