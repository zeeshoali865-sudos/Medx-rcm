<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/workstation-functions.php';

requirePermission('workstation.search');
requirePermission('patients.view');

header('Cache-Control: no-store');

$pageTitle = 'Employee Workstation';

$type = (string)($_POST['type'] ?? 'all');

$search = trim(
    (string)($_POST['search'] ?? '')
);

$types = wsSearchTypes();

if (!hasPermission('claims.view')) {
    unset($types['claim']);
}

if (!isset($types[$type])) {
    $type = 'all';
}

$results = [];
$error = '';

$searched = $_SERVER['REQUEST_METHOD'] === 'POST';

if ($searched) {

    try {

        if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
            throw new RuntimeException(
                'Session expired. Refresh the page.'
            );
        }

        if ($search === '') {
            throw new InvalidArgumentException(
                'Enter a search value.'
            );
        }

        $results = wsSearch(
            $type,
            $search
        );

    } catch (InvalidArgumentException $ex) {

        $error = $ex->getMessage();

    } catch (Throwable $ex) {

        error_log($ex->getMessage());

        $error = 'Search could not be completed. Please retry.';
    }
}

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet"
href="<?= BASE_URL ?>assets/css/workstation.css">

<div class="ws-workspace">

    <section class="ws-hero">

        <div class="ws-eyebrow">
            MEDX SOFT / REVENUE CYCLE
        </div>

        <h1>Employee Workstation</h1>

        <p>
            Search patient accounts, locate claims
            and manage revenue cycle workflows.
        </p>

        <?php if (
            hasPermission('workstation.view') &&
            is_file(__DIR__ . '/buckets.php')
        ): ?>

            <a class="ws-button"
               href="buckets.php">
                Open Work Buckets
            </a>

        <?php endif; ?>

    </section>

    <section class="ws-panel">

        <div class="ws-heading">

            <div>
                <h2>Universal Patient Search</h2>

                <p>
                    Locate a patient using billing
                    or demographic information.
                </p>
            </div>

            <span class="ws-tag">
                Secure Lookup
            </span>

        </div>

        <?php if ($error): ?>

            <div class="ws-error">
                <?= e($error) ?>
            </div>

        <?php endif; ?>

        <form method="post"
              class="ws-search-form">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e(
                       $_SESSION['csrf_token']
                   ) ?>">

            <div class="ws-field">

                <label for="type">
                    Search By
                </label>

                <select name="type" id="type">

                    <?php foreach (
                        $types as $key => $label
                    ): ?>

                        <option
                            value="<?= e($key) ?>"
                            <?= $type === $key
                                ? 'selected' : '' ?>>

                            <?= e($label) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="ws-field">

                <label for="search">
                    Search Value
                </label>

                <input type="text"
                       id="search"
                       name="search"
                       maxlength="150"
                       value="<?= e($search) ?>"
                       placeholder="Enter patient or claim information"
                       autocomplete="off"
                       required>

            </div>

            <button class="ws-button"
                    type="submit">
                Search Patient
            </button>

        </form>

        <div class="ws-hint">
            Claim Number • Patient Name • DOB •
            Insurance • Member ID • Account Number
        </div>

    </section>

    <?php if ($searched && !$error): ?>

        <section class="ws-panel">

            <div class="ws-heading">

                <h2>Search Results</h2>

                <span class="ws-tag">
                    <?= count($results) ?>
                    displayed
                </span>

            </div>

            <?php if (!$results): ?>

                <div class="ws-empty">

                    <h3>No patients found</h3>

                    <p>
                        Check the search value and
                        your assigned practice access.
                    </p>

                </div>

            <?php endif; ?>

            <?php if (count($results) === 200): ?>

                <p class="ws-hint">
                    Result limit reached.
                    Refine your search.
                </p>

            <?php endif; ?>

            <?php foreach ($results as $patient): ?>

                <?php

                $patientId = (int)$patient['id'];

                $fullName = trim(
                    $patient['first_name'] . ' ' .
                    ($patient['middle_name'] ?? '') . ' ' .
                    $patient['last_name']
                );

                $claims = wsPatientClaims(
                    $patientId,
                    $type === 'claim' ? $search : ''
                );

                ?>

                <article class="ws-patient">

                    <div class="ws-patient-top">

                        <div class="ws-avatar">

                            <?= e(
                                strtoupper(
                                    substr(
                                        $patient['first_name'],
                                        0,
                                        1
                                    ) .
                                    substr(
                                        $patient['last_name'],
                                        0,
                                        1
                                    )
                                )
                            ) ?>

                        </div>

                        <div class="ws-patient-name">

                            <h3><?= e($fullName) ?></h3>

                            <span>
                                <?= e(
                                    $patient['patient_number']
                                ) ?>
                            </span>

                        </div>

                        <span class="ws-tag">
                            <?= e(
                                wsLabel($patient['status'])
                            ) ?>
                        </span>

                        <a class="ws-button"
                           href="../patients/view.php?id=<?= $patientId ?>">

                            Open Patient Account

                        </a>

                    </div>

                    <div class="ws-details">

                        <div>
                            <small>Date of Birth</small>

                            <strong>
                                <?= e(
                                    usDate(
                                        $patient['date_of_birth']
                                    )
                                ) ?>
                            </strong>
                        </div>

                        <div>
                            <small>Practice</small>

                            <strong>
                                <?= e(
                                    $patient['practice_name']
                                ) ?>
                            </strong>
                        </div>

                        <div>
                            <small>Phone</small>

                            <strong>
                                <?= e(
                                    $patient['phone'] ?? '-'
                                ) ?>
                            </strong>
                        </div>

                        <div>
                            <small>Active Insurance</small>

                            <strong>
                                <?= e(
                                    $patient['insurance_details']
                                    ?? 'Not available'
                                ) ?>
                            </strong>
                        </div>

                    </div>

                    <?php if ($claims): ?>

                        <div class="ws-table-wrap">

                            <table class="ws-table">

                                <thead>
                                    <tr>
                                        <th>Claim Number</th>
                                        <th>DOS</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>

                                <tbody>

                                <?php foreach (
                                    $claims as $claim
                                ): ?>

                                    <tr>

                                        <td>
                                            <?= e(
                                                $claim['claim_number']
                                            ) ?>
                                        </td>

                                        <td>
                                            <?= e(
                                                usDate(
                                                    $claim['service_date']
                                                )
                                            ) ?>
                                        </td>

                                        <td>
                                            <span class="ws-tag">
                                                <?= e(
                                                    wsLabel(
                                                        $claim['status']
                                                    )
                                                ) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <a class="ws-link"
                                               href="../claims/view.php?id=<?= (int)$claim['id'] ?>">
                                                View Claim
                                            </a>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                    <?php endif; ?>

                </article>

            <?php endforeach; ?>

        </section>

    <?php endif; ?>

</div>

<script>
(function () {

    const type = document.getElementById('type');
    const search = document.getElementById('search');

    const placeholders = {
        all: 'Enter patient or claim information',
        claim: 'Enter claim number',
        name: 'Enter patient name',
        dob: 'MM/DD/YYYY',
        insurance: 'Enter insurance or payer name',
        member: 'Enter insurance member ID',
        account: 'Enter patient account number',
        phone: 'Enter phone number'
    };

    function updatePlaceholder() {
        search.placeholder =
            placeholders[type.value] ||
            placeholders.all;
    }

    type.addEventListener(
        'change',
        updatePlaceholder
    );

    updatePlaceholder();

})();
</script>

<?php
require __DIR__ . '/../../includes/footer.php';
?>