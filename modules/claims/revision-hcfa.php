<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/revision-validation.php';

require_once __DIR__ .
    '/../../config/hcfa-functions.php';

requirePermission('claims.view');

hcfaAccess();

header('Cache-Control: no-store');

$id = filter_var(
    $_GET['id'] ?? 0,
    FILTER_VALIDATE_INT
) ?: 0;

$revisionId = filter_var(
    $_GET['revision_id'] ?? 0,
    FILTER_VALIDATE_INT
) ?: 0;

try {

    $revision = vvGet($id, $revisionId);

    $snapshot = json_decode(
        $revision['corrected_snapshot'],
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    $claim = getClaim($id);

    $master = $snapshot['claim'];

    if (
        !$claim ||
        (int)$master['id'] !== $id ||
        (int)$master['organization_id']
            !== (int)$claim['organization_id'] ||
        (int)$master['practice_id']
            !== (int)$claim['practice_id']
    ) {
        throw new RuntimeException(
            'Invalid revision.'
        );
    }

    $form = hcfaBuild(
        (int)$claim['charge_id']
    );

    if ((int)$form['claim_id'] !== $id) {
        throw new RuntimeException(
            'Claim form mismatch.'
        );
    }

    $fields = $form['fields'];

    $diagnoses = [];

    foreach ($snapshot['diagnoses'] as $row) {

        $position = (int)$row[
            'diagnosis_position'
        ];

        if ($position < 1 || $position > 12) {
            throw new RuntimeException(
                'Invalid diagnosis position.'
            );
        }

        $diagnoses[$position] =
            $row['code_snapshot'];
    }

    ksort($diagnoses);

    $diagnosisText = [];

    foreach ($diagnoses as $position => $code) {

        $diagnosisText[] =
            chr(64 + $position) .
            '. ' . $code;
    }

    $fields['21'] = implode(
        '    ',
        $diagnosisText
    );

    $fields['22'] =
        '7 / ' .
        $revision['original_payer_reference'];

    $fields['28'] = number_format(
        (float)$master['total_billed'],
        2,
        '.',
        ''
    );

    $provider = claimQuery("
        SELECT npi
        FROM providers
        WHERE organization_id = ?
          AND practice_id = ?
          AND id = ?
    ", [
        $claim['organization_id'],
        $claim['practice_id'],
        $master['provider_id']
    ])->fetch();

    $serviceLines = [];

    foreach ($snapshot['lines'] as $line) {

        $pointers = [];

        foreach (
            $snapshot['pointers'] as $pointer
        ) {

            if (
                (int)$pointer['claim_line_id']
                    === (int)$line['id']
            ) {

                $position = (int)$pointer[
                    'diagnosis_position'
                ];

                if (isset(
                    $diagnoses[$position]
                )) {

                    $pointers[] =
                        chr(64 + $position);
                }
            }
        }

        $modifiers = array_filter([

            $line['modifier_1'] ?? '',
            $line['modifier_2'] ?? '',
            $line['modifier_3'] ?? '',
            $line['modifier_4'] ?? ''

        ]);

        $serviceLines[] = [

            'from' => usDate(
                $master['service_date']
            ),

            'to' => usDate(
                $master['service_date']
            ),

            'pos' => $master[
                'place_of_service'
            ],

            'procedure' =>
                $line['code_snapshot'],

            'modifiers' => implode(
                ' ',
                $modifiers
            ),

            'diagnosis' => implode(
                '',
                $pointers
            ),

            'amount' => number_format(
                (float)$line['line_total'],
                2,
                '.',
                ''
            ),

            'units' => $line['units'],

            'npi' => $provider['npi'] ?? ''

        ];
    }

    $pages = array_chunk(
        $serviceLines,
        6
    );

    if (!$pages) {
        $pages = [[]];
    }

} catch (Throwable $exception) {

    http_response_code(404);

    exit('Corrected claim form unavailable.');
}

function rhBox(
    string $number,
    string $label,
    $value
): void {

    echo '<div class="rh-box">';

    echo '<div class="rh-label">' .
        e($number . '. ' . $label) .
        '</div>';

    echo '<div class="rh-value">' .
        e((string)$value) .
        '</div>';

    echo '</div>';
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>Corrected CMS-1500 Preview</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 24px;
    background: #0b1220;
    font: 13px Arial, sans-serif;
}

.rh-toolbar {
    max-width: 900px;
    margin: 0 auto 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    color: #f1f5f9;
    flex-wrap: wrap;
}

.rh-toolbar h2 {
    margin: 0 0 7px;
}

.rh-toolbar p {
    color: #94a3b8;
    margin: 0;
}

.rh-button {
    display: inline-block;
    padding: 11px 15px;
    background: #2dd4bf;
    color: #0b1220;
    border: 0;
    border-radius: 6px;
    text-decoration: none;
    cursor: pointer;
    font-weight: bold;
}

.rh-paper {
    max-width: 900px;
    margin: 0 auto 24px;
    padding: 25px;
    background: white;
    color: #172033;
}

.rh-heading {
    color: #a72b35;
    text-align: center;
    border-bottom: 2px solid #b93640;
    padding-bottom: 12px;
    margin-bottom: 15px;
}

.rh-heading h1 {
    font-size: 24px;
    margin: 8px 0;
}

.rh-notice {
    text-align: center;
    font-size: 10px;
    font-weight: bold;
    color: #a72b35;
}

.rh-grid {
    display: grid;
    grid-template-columns:
        repeat(3, minmax(0, 1fr));
    border-top: 1px solid #bc555d;
    border-left: 1px solid #bc555d;
}

.rh-box {
    border-right: 1px solid #bc555d;
    border-bottom: 1px solid #bc555d;
    min-height: 62px;
    padding: 8px;
    overflow-wrap: anywhere;
}

.rh-label {
    font-size: 9px;
    text-transform: uppercase;
    color: #a72b35;
    margin-bottom: 9px;
}

.rh-value {
    font-size: 12px;
    min-height: 16px;
    font-weight: 600;
}

.rh-wide {
    grid-column: 1 / -1;
}

.rh-replacement {
    display: grid;
    grid-template-columns: 1fr 2fr;
    border-top: 2px solid #a72b35;
    border-left: 1px solid #bc555d;
    margin: 12px 0;
}

.rh-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 10px;
    margin: 12px 0;
}

.rh-table th,
.rh-table td {
    border: 1px solid #bc555d;
    padding: 9px 5px;
    text-align: left;
}

.rh-table th {
    color: #a72b35;
    font-size: 9px;
}

.rh-footer {
    margin-top: 16px;
    color: #64748b;
    font-size: 10px;
    line-height: 1.5;
}

@page {
    size: Letter portrait;
    margin: 10mm;
}

@media print {

    body {
        padding: 0;
        background: white;
    }

    .rh-toolbar {
        display: none !important;
    }

    .rh-paper {
        max-width: none;
        margin: 0;
        padding: 0;
        break-after: page;
    }

    .rh-paper:last-child {
        break-after: auto;
    }

    .rh-box {
        min-height: 48px;
    }

    tr {
        break-inside: avoid;
    }
}

</style>

</head>

<body>

<div class="rh-toolbar">

    <div>

        <h2>Corrected HCFA Form</h2>

        <p>

            <?= e($claim['claim_number']) ?>

            · Revision V<?= (int)$revision[
                'revision_number'
            ] ?>

        </p>

    </div>

    <div>

        <a class="rh-button"
           href="resubmit.php?id=<?= $id ?>">

            Back

        </a>

        <?php if (
            hasPermission('hcfa.print')
        ): ?>

            <button class="rh-button"
                    onclick="window.print()">

                Print / Save PDF

            </button>

        <?php endif; ?>

    </div>

</div>

<?php foreach ($pages as $index => $page): ?>

<section class="rh-paper">

    <div class="rh-heading">

        <div class="rh-notice">

            MEDX SOFT — INTERNAL PREVIEW

        </div>

        <h1>HEALTH INSURANCE CLAIM FORM</h1>

        <strong>

            CMS-1500 (02/12) · Corrected Claim

        </strong>

        <p>

            <?= e($form['payer_name']) ?>

        </p>

    </div>

    <div class="rh-grid">

        <?php

        $labels = [

            '1' => 'Insurance Type',
            '1a' => 'Insured ID Number',
            '2' => 'Patient Name',
            '3' => 'Patient DOB / Sex',
            '4' => 'Insured Name',
            '5' => 'Patient Address',
            '6' => 'Patient Relationship',
            '7' => 'Insured Address',
            '11' => 'Group Number',
            '11a' => 'Insured DOB',
            '11c' => 'Insurance Plan',
            '11d' => 'Other Health Plan',
            '12' => 'Patient Signature',
            '13' => 'Insured Signature',
            '14' => 'Date of Illness',
            '17' => 'Referring Provider',
            '17b' => 'Referring Provider NPI',
            '23' => 'Prior Authorization'

        ];

        foreach ($labels as $box => $label) {

            rhBox(
                (string)$box,
                $label,
                $fields[$box] ?? ''
            );
        }

        ?>

        <div class="rh-wide">

            <?php rhBox(
                '21',
                'Diagnosis or Nature of Illness',
                $fields['21']
            ); ?>

        </div>

    </div>

    <div class="rh-replacement">

        <?php

        rhBox(
            '22',
            'Resubmission Code',
            '7'
        );

        rhBox(
            '22',
            'Original Reference Number',
            $revision[
                'original_payer_reference'
            ]
        );

        ?>

    </div>

    <table class="rh-table">

        <thead>

            <tr>

                <th>24A From</th>
                <th>24A To</th>
                <th>24B POS</th>
                <th>24D CPT</th>
                <th>Modifiers</th>
                <th>24E DX</th>
                <th>24F Charges</th>
                <th>24G Units</th>
                <th>24J NPI</th>

            </tr>

        </thead>

        <tbody>

        <?php for ($i = 0; $i < 6; $i++): ?>

            <?php $line = $page[$i] ?? []; ?>

            <tr>

                <?php foreach ([

                    'from',
                    'to',
                    'pos',
                    'procedure',
                    'modifiers',
                    'diagnosis',
                    'amount',
                    'units',
                    'npi'

                ] as $key): ?>

                    <td>

                        <?= e(
                            $line[$key] ?? ''
                        ) ?>

                    </td>

                <?php endforeach; ?>

            </tr>

        <?php endfor; ?>

        </tbody>

    </table>

    <div class="rh-grid">

        <?php

        rhBox(
            '25',
            'Federal Tax ID',
            $fields['25'] ?? ''
        );

        rhBox(
            '26',
            'Patient Account Number',
            $fields['26'] ?? ''
        );

        rhBox(
            '27',
            'Accept Assignment',
            $fields['27'] ?? ''
        );

        rhBox(
            '28',
            'Page Charges',
            number_format(
                array_sum(
                    array_column(
                        $page,
                        'amount'
                    )
                ),
                2
            )
        );

        rhBox(
            '29',
            'Amount Paid — Review',
            ''
        );

        rhBox(
            '31',
            'Provider Signature',
            ''
        );

        rhBox(
            '32',
            'Service Facility',
            $fields['32'] ?? ''
        );

        rhBox(
            '33',
            'Billing Provider',
            $fields['33'] ?? ''
        );

        rhBox(
            '33a',
            'Billing Provider NPI',
            $fields['33a'] ?? ''
        );

        ?>

    </div>

    <div class="rh-footer">

        Page <?= $index + 1 ?>
        of <?= count($pages) ?>

        · Full revision total:

        $<?= e($fields['28']) ?>

        <p>

            Internal preview only. Not an official
            scannable CMS-1500 submission form.
            Demographics and provider information
            reflect current master records.

        </p>

        <p>

            Verify signatures, insurance details,
            authorizations, assignment, prior payments
            and payer requirements before use.

        </p>

    </div>

</section>

<?php endforeach; ?>

</body>

</html>
