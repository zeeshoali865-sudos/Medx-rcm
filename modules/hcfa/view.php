<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/hcfa-functions.php';

hcfaAccess();

header('Cache-Control: no-store');

$chargeId = (int)($_GET['charge_id'] ?? 0);

$formId = (int)($_GET['form_id'] ?? 0);

if (!hcfaCharge($chargeId)) {

    http_response_code(404);

    exit('Charge not found.');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    requirePermission('hcfa.generate');

    try {

        if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
            throw new RuntimeException(
                'Invalid security token.'
            );
        }

        $newId = hcfaSave($chargeId);

        header(
            'Location: view.php?charge_id=' .
            $chargeId .
            '&form_id=' .
            $newId
        );

        exit;

    } catch (Throwable $ex) {

        error_log($ex->getMessage());

        $error = 'Unable to save form version.';
    }
}

if ($formId > 0) {

    $stored = hcfaStored(
        $chargeId,
        $formId
    );

    if (!$stored) {

        http_response_code(404);

        exit('Form not found.');
    }

    $data = json_decode(
        $stored['form_data'],
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    $versionLabel = $stored['form_number'];

} else {

    $data = hcfaBuild($chargeId);

    $versionLabel = 'Live Draft';
}

$fields = $data['fields'];

$history = hcfaHistory($chargeId);

$pages = array_chunk($data['lines'], 6);

if (!$pages) {
    $pages = [[]];
}

$pageTitle = 'CMS-1500 Form Preview';

function hfBox(
    string $number,
    string $label,
    array $fields,
    int $span = 1
): void
{
    $value = $fields[$number] ?? '';

    ?>

    <div class="hf-box"
         style="grid-column:span <?= $span ?>">

        <div class="hf-label">

            <?= e($number) ?>.
            <?= e($label) ?>

        </div>

        <div class="hf-value">

            <?= e($value) ?>

        </div>

    </div>

    <?php
}

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet"
href="<?= BASE_URL ?>assets/css/workstation.css">

<link rel="stylesheet"
href="<?= BASE_URL ?>assets/css/hcfa.css">

<div class="ws-workspace hf-workspace">

    <section class="ws-hero hf-no-print">

        <div class="ws-eyebrow">
            MEDX SOFT / HCFA GENERATOR
        </div>

        <h1>CMS-1500 Form Preview</h1>

        <p>
            <?= e($data['patient_name']) ?>
            —
            <?= e($data['charge_number']) ?>
        </p>

        <div class="hf-actions">

            <a class="ws-button" href="?charge_id=<?= $chargeId ?>&amp;embed=1">
                Refresh Selected Form
            </a>

            <?php if (
                hasPermission('hcfa.generate')
            ): ?>

                <form method="post"
                      action="?charge_id=<?= $chargeId ?>">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e(
                               $_SESSION['csrf_token']
                           ) ?>">

                    <button class="ws-button"
                            type="submit">

                        Save New Version

                    </button>

                </form>

            <?php endif; ?>

            <?php if (
                hasPermission('hcfa.print')
            ): ?>

                <button class="ws-button"
                        onclick="window.print()">

                    Print / Save PDF

                </button>

            <?php endif; ?>

        </div>

    </section>

    <?php if ($error): ?>

        <div class="ws-error hf-no-print">
            <?= e($error) ?>
        </div>

    <?php endif; ?>

    <section class="ws-panel hf-no-print">

        <div class="ws-heading">

            <h2>Form Validation</h2>

            <span class="hf-warning-badge">
                Needs Review
            </span>

        </div>

        <div class="hf-warning-list">

            <?php foreach ($data['warnings'] as $warning): ?>

                <div class="hf-warning">

                    <?= e($warning) ?>

                </div>

            <?php endforeach; ?>

        </div>

    </section>

    <div class="hf-paper-container">

    <?php foreach ($pages as $pageIndex => $lines): ?>

        <?php

        $pageFields = $fields;

        $pageTotal = 0;

        foreach ($lines as $line) {
            $pageTotal += (float)$line['amount'];
        }

        $pageFields['28'] = number_format(
            $pageTotal,
            2,
            '.',
            ''
        );

        ?>

        <article class="hf-paper">

            <div class="hf-paper-heading">

                <div>

                    <h2>
                        HEALTH INSURANCE CLAIM FORM
                    </h2>

                    <p>
                        CMS-1500 (02/12) — Internal Preview
                    </p>

                </div>

                <div class="hf-payer">

                    <?= e($data['payer_name']) ?>

                    <small>
                        <?= e($versionLabel) ?>
                    </small>

                </div>

            </div>

            <div class="hf-demo-label">

                TEST FORM — NOT FOR SUBMISSION

            </div>

            <div class="hf-grid">

                <?php

                hfBox('1', 'Insurance Type', $pageFields, 2);
                hfBox('1a', 'Insured ID Number', $pageFields, 2);

                hfBox('2', 'Patient Name', $pageFields, 2);
                hfBox('3', 'Patient DOB / Sex', $pageFields);
                hfBox('4', 'Insured Name', $pageFields);

                hfBox('5', 'Patient Address', $pageFields, 2);
                hfBox('6', 'Relationship to Insured', $pageFields);
                hfBox('7', 'Insured Address', $pageFields);

                hfBox('8', 'Reserved for NUCC Use', $pageFields);

                hfBox('9', 'Other Insured Name', $pageFields);
                hfBox('9a', 'Other Policy / Group', $pageFields);
                hfBox('9b', 'Reserved for NUCC Use', $pageFields);

                hfBox('9c', 'Reserved for NUCC Use', $pageFields);
                hfBox('9d', 'Other Insurance Plan', $pageFields);

                hfBox('10a', 'Employment Related', $pageFields);
                hfBox('10b', 'Auto Accident', $pageFields);
                hfBox('10c', 'Other Accident', $pageFields);
                hfBox('10d', 'Claim Codes', $pageFields);

                hfBox('11', 'Insured Policy / Group', $pageFields);
                hfBox('11a', 'Insured DOB / Sex', $pageFields);
                hfBox('11b', 'Other Claim ID', $pageFields);
                hfBox('11c', 'Insurance Plan Name', $pageFields);
                hfBox('11d', 'Other Health Benefit Plan', $pageFields);

                hfBox('12', 'Patient Signature / Date', $pageFields, 2);
                hfBox('13', 'Insured Signature', $pageFields, 2);

                hfBox('14', 'Illness / Injury Date', $pageFields);
                hfBox('15', 'Other Date', $pageFields);
                hfBox('16', 'Unable to Work Dates', $pageFields, 2);

                hfBox('17', 'Referring Provider', $pageFields, 2);
                hfBox('17a', 'Other Provider ID', $pageFields);
                hfBox('17b', 'Referring Provider NPI', $pageFields);

                hfBox('18', 'Hospitalization Dates', $pageFields, 2);
                hfBox('19', 'Additional Claim Information', $pageFields);
                hfBox('20', 'Outside Lab / Charges', $pageFields);

                hfBox('21', 'Diagnosis Codes — ICD-10-CM', $pageFields, 4);

                hfBox('22', 'Resubmission / Original Reference', $pageFields, 2);
                hfBox('23', 'Prior Authorization Number', $pageFields, 2);

                ?>

            </div>

            <table class="hf-service-table">

                <thead>

                    <tr>
                        <th colspan="2">24A. Dates of Service</th>
                        <th>24B. POS</th>
                        <th>24C. EMG</th>
                        <th>24D. CPT / HCPCS</th>
                        <th>Modifiers</th>
                        <th>24E. DX</th>
                        <th>24F. Charges</th>
                        <th>24G. Units</th>
                        <th>24H. EPSDT</th>
                        <th>24I. Qual.</th>
                        <th>24J. Rendering NPI</th>
                    </tr>

                    <tr>
                        <th>From</th>
                        <th>To</th>
                        <th colspan="10"></th>
                    </tr>

                </thead>

                <tbody>

                <?php for ($i = 0; $i < 6; $i++): ?>

                    <?php $line = $lines[$i] ?? []; ?>

                    <tr>

                        <?php foreach ([
                            'from',
                            'to',
                            'pos',
                            'emergency',
                            'procedure',
                            'modifiers',
                            'diagnosis',
                            'amount',
                            'units',
                            'epsdt',
                            'qualifier',
                            'npi'
                        ] as $key): ?>

                            <td>

                                <?= e(
                                    (string)($line[$key] ?? '')
                                ) ?>

                            </td>

                        <?php endforeach; ?>

                    </tr>

                <?php endfor; ?>

                </tbody>

            </table>

            <div class="hf-grid">

                <?php

                hfBox('25', 'Federal Tax ID', $pageFields);
                hfBox('26', 'Patient Account No.', $pageFields);
                hfBox('27', 'Accept Assignment', $pageFields);
                hfBox('28', 'Page Total Charge', $pageFields);

                hfBox('29', 'Amount Paid', $pageFields, 2);
                hfBox('30', 'Reserved for NUCC Use', $pageFields, 2);

                hfBox('31', 'Provider Signature / Date', $pageFields, 4);

                hfBox('32', 'Service Facility Location', $pageFields, 2);
                hfBox('33', 'Billing Provider Information', $pageFields, 2);

                hfBox('32a', 'Facility NPI', $pageFields);
                hfBox('32b', 'Other Facility ID', $pageFields);
                hfBox('33a', 'Billing Provider NPI', $pageFields);
                hfBox('33b', 'Other Billing Provider ID', $pageFields);

                ?>

            </div>

            <div class="hf-paper-footer">

                <span>
                    MEDX SOFT — CMS-1500 Preview
                </span>

                <span>

                    Page <?= $pageIndex + 1 ?>
                    of <?= count($pages) ?>

                </span>

            </div>

        </article>

    <?php endforeach; ?>

    </div>

    <section class="ws-panel hf-no-print">

        <div class="ws-heading">

            <h2>Saved Form Versions</h2>

            <span class="ws-tag">
                <?= count($history) ?> Versions
            </span>

        </div>

        <div class="ws-table-wrap">

            <table class="ws-table">

                <thead>

                    <tr>
                        <th>Form Number</th>
                        <th>Version</th>
                        <th>Status</th>
                        <th>Created UTC</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                <?php foreach ($history as $item): ?>

                    <tr>

                        <td>
                            <?= e($item['form_number']) ?>
                        </td>

                        <td>
                            <?= (int)$item['form_version'] ?>
                        </td>

                        <td>
                            <?= e(wsLabel($item['status'])) ?>
                        </td>

                        <td>
                            <?= e($item['created_at']) ?>
                        </td>

                        <td>

                            <a class="ws-link"
                               href="?charge_id=<?= $chargeId ?>&form_id=<?= (int)$item['id'] ?>">

                                View Version

                            </a>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$history): ?>

                    <tr>

                        <td colspan="5" class="ws-empty">
                            No saved versions yet.
                        </td>

                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</div>

<?php
require __DIR__ . '/../../includes/footer.php';
?>