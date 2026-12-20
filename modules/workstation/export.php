<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/bucket-functions.php';

wbAccess();

requirePermission('workstation.export');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    http_response_code(405);

    exit('Method not allowed.');
}

if (!verifyCsrf($_POST['csrf_token'] ?? '')) {

    http_response_code(403);

    exit('Invalid security token.');
}

function wbCsvSafe($value): string
{
    $value = (string)($value ?? '');

    // Prevent spreadsheet formula injection.

    if (
        preg_match('/^[\x00-\x20]*[=+\-@]/', $value)
        || preg_match('/^[\t\r\n]/', $value)
    ) {
        return "'" . $value;
    }

    return $value;
}

try {

    $filters = wbFilters($_POST);

    $mode = (string)(
        $_POST['export_mode'] ?? ''
    );

    if (!in_array(
        $mode,
        ['selected', 'all'],
        true
    )) {
        throw new InvalidArgumentException(
            'Invalid export mode.'
        );
    }

    $selected = [];

    if ($mode === 'selected') {

        if (!is_array($_POST['selected'] ?? null)) {
            throw new InvalidArgumentException(
                'Select at least one claim.'
            );
        }

        $selected = array_values(
            array_unique(
                array_filter(
                    array_map(
                        'intval',
                        $_POST['selected']
                    ),
                    fn($id) => $id > 0
                )
            )
        );

        if (!$selected || count($selected) > 1000) {
            throw new InvalidArgumentException(
                'Invalid claim selection.'
            );
        }
    }

    $rows = wbRows(
        $filters,
        10001,
        0,
        $selected
    );

    if (count($rows) > 10000) {

        throw new InvalidArgumentException(
            'Export exceeds 10,000 claims. Refine filters.'
        );
    }

    wbAudit(
        'worklist_exported',
        null,
        'CSV worklist exported. Records: ' .
        count($rows)
    );

} catch (InvalidArgumentException $ex) {

    http_response_code(400);

    exit(e($ex->getMessage()));

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    http_response_code(500);

    exit('Unable to generate worklist.');
}

$bucketName = 'All-Buckets';

if ($filters['bucket'] > 0) {

    foreach (wbBuckets() as $bucket) {

        if (
            (int)$bucket['id'] ===
            $filters['bucket']
        ) {
            $bucketName = $bucket['bucket_name'];
            break;
        }
    }
}

$bucketName = preg_replace(
    '/[^a-zA-Z0-9_-]+/',
    '-',
    $bucketName
);

$filename =
    'MEDX-RCM-' .
    $bucketName . '-' .
    gmdate('Ymd-His') .
    '.csv';

header('Content-Type: text/csv; charset=UTF-8');

header(
    'Content-Disposition: attachment; filename="' .
    $filename . '"'
);

header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

$output = fopen('php://output', 'w');

fwrite($output, "\xEF\xBB\xBF");

fputcsv($output, [

    'Claim Number',
    'Patient Account',
    'Patient Name',
    'Date of Birth',
    'Insurance',
    'Member ID',
    'Practice',
    'Provider',
    'Date of Service',
    'CPT / HCPCS',
    'Billed Amount USD',
    'Paid Amount USD',
    'Adjustment USD',
    'Patient Responsibility USD',
    'Outstanding Balance USD',
    'Claim Status',
    'Work Bucket',
    'Bucket Source',
    'Assigned Employee',
    'Next Follow-up',
    'Last Work Update UTC',
    'Work Notes'

], ',', '"', '');

foreach ($rows as $row) {

    $record = [

        $row['claim_number'],
        $row['patient_number'],
        $row['patient_name'],
        usDate($row['date_of_birth']),
        $row['payer_name'],
        $row['member_id'],
        $row['practice_name'],
        $row['provider_name'],
        usDate($row['service_date']),
        $row['procedure_codes'],
        $row['total_billed'],
        $row['total_paid'],
        $row['total_adjustment'],
        $row['patient_responsibility'],
        $row['outstanding_balance'],
        wsLabel($row['claim_status']),
        $row['bucket_name'],
        $row['bucket_source'],
        $row['employee_name'] ?? 'Unassigned',
        usDate($row['next_followup_date']),
        $row['work_updated_at'],
        $row['notes']

    ];

    fputcsv(
        $output,
        array_map('wbCsvSafe', $record),
        ',',
        '"',
        ''
    );
}

fclose($output);

exit;