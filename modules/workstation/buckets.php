<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/bucket-functions.php';

wbAccess();

header('Cache-Control: no-store');

$pageTitle = 'RCM Work Buckets';

$error = '';
$rows = [];

try {

    $filters = wbFilters($_GET);

    $page = max(
        1,
        min(10000, (int)($_GET['page'] ?? 1))
    );

    $rows = wbRows(
        $filters,
        201,
        ($page - 1) * 200
    );

} catch (InvalidArgumentException $ex) {

    $error = $ex->getMessage();
    $filters = wbFilters([]);
    $page = 1;
}

$hasNext = count($rows) > 200;

$rows = array_slice($rows, 0, 200);

$buckets = wbBuckets();
$counts = wbCounts();
$practices = wbPractices();
$payers = wbPayers();
$employees = wbEmployees();

$groups = [];

foreach ($buckets as $bucket) {
    $groups[$bucket['bucket_group']][] = $bucket;
}

$totalClaims = 0;
$totalBalance = 0;

foreach ($counts as $count) {
    $totalClaims += (int)$count['total_claims'];
    $totalBalance += (float)$count['balance'];
}

$canExport = hasPermission('workstation.export');

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet"
href="<?= BASE_URL ?>assets/css/workstation.css">

<link rel="stylesheet"
href="<?= BASE_URL ?>assets/css/buckets.css">

<div class="ws-workspace">

    <section class="ws-hero">

        <div class="ws-eyebrow">
            MEDX SOFT / INTELLIGENT WORKLISTS
        </div>

        <h1>RCM Work Buckets</h1>

        <p>
            Organize claims, assign employees,
            track follow-ups and generate worklists.
        </p>

        <a class="ws-button" href="index.php">
            Universal Patient Search
        </a>

    </section>

    <div class="wb-metrics">

        <div class="wb-metric">
            <span>Available Buckets</span>
            <strong><?= count($buckets) ?></strong>
        </div>

        <div class="wb-metric">
            <span>Accessible Claims</span>
            <strong><?= $totalClaims ?></strong>
        </div>

        <div class="wb-metric">
            <span>Outstanding Balance</span>
            <strong>
                <?= e(wsMoney($totalBalance)) ?>
            </strong>
        </div>

        <div class="wb-metric">
            <span>Displayed Worklist</span>
            <strong><?= count($rows) ?></strong>
        </div>

    </div>

    <?php foreach ($groups as $group => $items): ?>

        <section class="ws-panel">

            <div class="ws-heading">
                <h2><?= e($group) ?> Buckets</h2>
            </div>

            <div class="ws-bucket-grid">

                <?php foreach ($items as $bucket): ?>

                    <?php

                    $id = (int)$bucket['id'];

                    $count = $counts[$id] ?? [
                        'total_claims' => 0,
                        'balance' => 0
                    ];

                    $color = preg_match(
                        '/^#[0-9a-fA-F]{6}$/',
                        $bucket['color']
                    )
                        ? $bucket['color']
                        : '#2dd4bf';

                    ?>

                    <a class="ws-bucket-card
                        <?= $filters['bucket'] === $id
                            ? 'wb-selected' : '' ?>"

                       href="?<?= e(http_build_query(
                           array_merge(
                               $filters,
                               ['bucket' => $id]
                           )
                       )) ?>#worklist">

                        <div class="wb-bucket-title">

                            <span class="wb-dot"
                                  style="background:<?= e($color) ?>">
                            </span>

                            <?= e($bucket['bucket_name']) ?>

                        </div>

                        <div class="ws-bucket-count"
                             style="color:<?= e($color) ?>">

                            <?= (int)$count['total_claims'] ?>

                        </div>

                        <small>
                            Balance:
                            <?= e(wsMoney(
                                $count['balance']
                            )) ?>
                        </small>

                    </a>

                <?php endforeach; ?>

            </div>

        </section>

    <?php endforeach; ?>

    <section class="ws-panel" id="worklist">

        <div class="ws-heading">

            <div>
                <h2>Claim Worklist</h2>
                <p>Filter and generate your work file.</p>
            </div>

            <a class="ws-link" href="buckets.php">
                Reset Filters
            </a>

        </div>

        <?php if ($error): ?>
            <div class="ws-error">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <form method="get"
              action="buckets.php#worklist"
              class="wb-filter-grid">

            <div class="ws-field">

                <label>Work Bucket</label>

                <select name="bucket">

                    <option value="0">
                        All Buckets
                    </option>

                    <?php foreach ($buckets as $bucket): ?>

                        <option
                            value="<?= (int)$bucket['id'] ?>"
                            <?= $filters['bucket'] ===
                                (int)$bucket['id']
                                ? 'selected' : '' ?>>

                            <?= e($bucket['bucket_name']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="ws-field">

                <label>Practice</label>

                <select name="practice">

                    <option value="0">
                        All Practices
                    </option>

                    <?php foreach ($practices as $practice): ?>

                        <option
                            value="<?= (int)$practice['id'] ?>"
                            <?= $filters['practice'] ===
                                (int)$practice['id']
                                ? 'selected' : '' ?>>

                            <?= e($practice['practice_name']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="ws-field">

                <label>Insurance / Payer</label>

                <select name="payer">

                    <option value="0">
                        All Payers
                    </option>

                    <?php foreach ($payers as $payer): ?>

                        <option
                            value="<?= (int)$payer['id'] ?>"
                            <?= $filters['payer'] ===
                                (int)$payer['id']
                                ? 'selected' : '' ?>>

                            <?= e($payer['payer_name']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="ws-field">

                <label>Assigned Employee</label>

                <select name="employee">

                    <option value="0">
                        All Employees
                    </option>

                    <?php foreach ($employees as $employee): ?>

                        <option
                            value="<?= (int)$employee['id'] ?>"
                            <?= $filters['employee'] ===
                                (int)$employee['id']
                                ? 'selected' : '' ?>>

                            <?= e($employee['full_name']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="ws-field">

                <label>DOS From</label>

                <input type="date"
                       name="from"
                       value="<?= e($filters['from']) ?>">

            </div>

            <div class="ws-field">

                <label>DOS To</label>

                <input type="date"
                       name="to"
                       value="<?= e($filters['to']) ?>">

            </div>

            <button type="submit"
                    class="ws-button">
                Apply Filters
            </button>

        </form>

        <form method="post"
              action="export.php"
              id="wbExportForm">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e($_SESSION['csrf_token']) ?>">

            <?php foreach ($filters as $key => $value): ?>

                <input type="hidden"
                       name="<?= e($key) ?>"
                       value="<?= e((string)$value) ?>">

            <?php endforeach; ?>

            <div class="wb-toolbar">

                <span class="ws-tag">
                    <?= count($rows) ?> Claims Displayed
                </span>

                <?php if ($canExport): ?>

                    <button class="ws-button"
                            name="export_mode"
                            value="selected"
                            type="submit">

                        Export Selected

                    </button>

                    <button class="ws-button"
                            name="export_mode"
                            value="all"
                            type="submit">

                        Export Filtered CSV

                    </button>

                <?php endif; ?>

                <button type="button"
                        class="wb-secondary"
                        onclick="window.print()">

                    Print Worklist

                </button>

            </div>

            <div class="ws-table-wrap">

                <table class="ws-table wb-table">

                    <thead>

                        <tr>

                            <?php if ($canExport): ?>

                                <th>
                                    <input type="checkbox"
                                           id="wbSelectAll"
                                           aria-label="Select all displayed claims">
                                </th>

                            <?php endif; ?>

                            <th>Claim / DOS</th>
                            <th>Patient</th>
                            <th>Insurance</th>
                            <th>CPT / HCPCS</th>
                            <th>Billed</th>
                            <th>Paid</th>
                            <th>Balance</th>
                            <th>Work Bucket</th>
                            <th>Claim Status</th>
                            <th>Assigned To</th>
                            <th>Follow-up</th>
                            <th>Action</th>

                        </tr>

                    </thead>

                    <tbody>

                    <?php foreach ($rows as $row): ?>

                        <tr>

                            <?php if ($canExport): ?>

                                <td>

                                    <input
                                        type="checkbox"
                                        class="wb-check"
                                        name="selected[]"
                                        value="<?= (int)$row['id'] ?>"
                                        aria-label="Select claim">

                                </td>

                            <?php endif; ?>

                            <td>

                                <a class="ws-link"
                                   href="../claims/view.php?id=<?= (int)$row['id'] ?>">

                                    <?= e($row['claim_number']) ?>

                                </a>

                                <small>
                                    <?= e(usDate(
                                        $row['service_date']
                                    )) ?>
                                </small>

                            </td>

                            <td>

                                <a class="ws-link"
                                   href="../patients/view.php?id=<?= (int)$row['patient_id'] ?>">

                                    <?= e($row['patient_name']) ?>

                                </a>

                                <small>
                                    <?= e($row['patient_number']) ?>
                                </small>

                                <small>
                                    DOB:
                                    <?= e(usDate(
                                        $row['date_of_birth']
                                    )) ?>
                                </small>

                            </td>

                            <td>

                                <?= e(
                                    $row['payer_name']
                                    ?? 'Self Pay / Unknown'
                                ) ?>

                                <small>
                                    <?= e(
                                        $row['member_id'] ?? '-'
                                    ) ?>
                                </small>

                            </td>

                            <td>
                                <?= e(
                                    $row['procedure_codes'] ?? '-'
                                ) ?>
                            </td>

                            <td>
                                <?= e(wsMoney(
                                    $row['total_billed']
                                )) ?>
                            </td>

                            <td class="wb-green">
                                <?= e(wsMoney(
                                    $row['total_paid']
                                )) ?>
                            </td>

                            <td class="wb-amber">
                                <?= e(wsMoney(
                                    $row['outstanding_balance']
                                )) ?>
                            </td>

                            <td>

                                <span class="ws-tag">

                                    <?= e(
                                        $row['bucket_name']
                                        ?? 'Unclassified'
                                    ) ?>

                                </span>

                                <small>
                                    <?= e($row['bucket_source']) ?>
                                </small>

                            </td>

                            <td>
                                <?= e(wsLabel(
                                    $row['claim_status']
                                )) ?>
                            </td>

                            <td>
                                <?= e(
                                    $row['employee_name']
                                    ?? 'Unassigned'
                                ) ?>
                            </td>

                            <td>
                                <?= e(usDate(
                                    $row['next_followup_date']
                                )) ?>
                            </td>

                            <td>

                                <?php if (
                                    hasPermission('workstation.manage')
                                ): ?>

                                    <a class="ws-link"
                                       href="assign.php?id=<?= (int)$row['id'] ?>">

                                        Manage

                                    </a>

                                <?php endif; ?>

                                <small>

                                    <a class="ws-link"
                                       href="history.php?id=<?= (int)$row['id'] ?>">

                                        History

                                    </a>

                                </small>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <?php if (!$rows): ?>

                        <tr>
                            <td colspan="13"
                                class="ws-empty">

                                No claims found in this worklist.

                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </form>

        <div class="wb-toolbar">

            <?php if ($page > 1): ?>

                <a class="wb-secondary"
                   href="?<?= e(http_build_query(
                       array_merge(
                           $filters,
                           ['page' => $page - 1]
                       )
                   )) ?>#worklist">

                    Previous

                </a>

            <?php endif; ?>

            <span class="ws-tag">
                Page <?= $page ?>
            </span>

            <?php if ($hasNext): ?>

                <a class="wb-secondary"
                   href="?<?= e(http_build_query(
                       array_merge(
                           $filters,
                           ['page' => $page + 1]
                       )
                   )) ?>#worklist">

                    Next

                </a>

            <?php endif; ?>

        </div>

    </section>

</div>

<script>
(function () {

    const master =
        document.getElementById('wbSelectAll');

    const checks =
        document.querySelectorAll('.wb-check');

    master?.addEventListener('change', function () {

        checks.forEach(function (check) {
            check.checked = master.checked;
        });

    });

    const form =
        document.getElementById('wbExportForm');

    form?.addEventListener('submit', function (event) {

        if (
            event.submitter?.value === 'selected' &&
            !document.querySelector('.wb-check:checked')
        ) {
            event.preventDefault();

            alert('Select at least one claim.');
        }

    });

})();
</script>

<?php
require __DIR__ . '/../../includes/footer.php';
?>