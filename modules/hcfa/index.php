<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/hcfa-functions.php';

hcfaAccess();

header('Cache-Control: no-store');

$pageTitle = 'HCFA Form Center';

$hcfaCharges = hcfaCharges();

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet"
href="<?= BASE_URL ?>assets/css/workstation.css">

<link rel="stylesheet"
href="<?= BASE_URL ?>assets/css/hcfa.css">

<div class="ws-workspace">

    <section class="ws-hero">

        <div class="ws-eyebrow">
            MEDX SOFT / PROFESSIONAL BILLING
        </div>

        <h1>HCFA Form Center</h1>

        <p>
            CMS-1500 (02/12) professional
            health insurance claim previews.
        </p>

        <span class="ws-tag">
            Test Mode
        </span>

    </section>

    <section class="ws-panel">

        <div class="ws-heading">

            <div>

                <h2>Available Charge Forms</h2>

                <p>
                    Automatically populate a form
                    from existing charge information.
                </p>

            </div>

            <span class="ws-tag">
                <?= count($hcfaCharges) ?> Charges
            </span>

        </div>

        <div class="ws-field">

            <input type="search"
                   id="hcfaSearch"
                   placeholder="Search charge, claim or patient...">

        </div>

        <div class="ws-table-wrap">

            <table class="ws-table" id="hcfaTable">

                <thead>

                    <tr>
                        <th>Charge Number</th>
                        <th>Claim Number</th>
                        <th>Patient</th>
                        <th>Practice</th>
                        <th>DOS</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>HCFA Form</th>
                    </tr>

                </thead>

                <tbody>

                <?php foreach ($hcfaCharges as $charge): ?>

                    <tr>

                        <td>
                            <?= e($charge['charge_number']) ?>
                        </td>

                        <td>
                            <?= e(
                                $charge['claim_number']
                                ?? 'Not Generated'
                            ) ?>
                        </td>

                        <td>
                            <?= e($charge['patient_name']) ?>
                        </td>

                        <td>
                            <?= e($charge['practice_name']) ?>
                        </td>

                        <td>
                            <?= e(usDate(
                                $charge['service_date']
                            )) ?>
                        </td>

                        <td>
                            <?= e(wsMoney(
                                $charge['total_amount']
                            )) ?>
                        </td>

                        <td>
                            <span class="ws-tag">
                                <?= e(wsLabel(
                                    $charge['status']
                                )) ?>
                            </span>
                        </td>

                        <td>

                            <a class="ws-button"
                               href="view.php?charge_id=<?= (int)$charge['id'] ?>">

                                View HCFA

                            </a>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$hcfaCharges): ?>

                    <tr>

                        <td colspan="8" class="ws-empty">
                            No insurance charges available.
                        </td>

                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</div>

<script>
document.getElementById('hcfaSearch')
    .addEventListener('input', function () {

        const query =
            this.value.toLowerCase().trim();

        document.querySelectorAll(
            '#hcfaTable tbody tr'
        ).forEach(function (row) {

            row.hidden =
                !row.textContent
                    .toLowerCase()
                    .includes(query);

        });

    });
</script>

<?php
require __DIR__ . '/../../includes/footer.php';
?>