<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/analytics-functions.php';

$filters = analyticsFilters();

$claims = analyticsClaims($filters);

$user = requireLogin();

function safeCsvValue($value): string
{
    $value = (string)$value;

    if (preg_match('/^[\s]*[=+\-@]/u', $value)) {
        return "'" . $value;
    }

    return $value;
}

claimQuery("
    INSERT INTO activity_logs (
        organization_id,
        user_id,
        action,
        module,
        description,
        ip_address
    )
    VALUES (?, ?, 'report_exported', 'analytics', ?, ?)
", [
    $user['organization_id'],
    $user['id'],
    'Claim financial CSV report exported.',
    $_SERVER['REMOTE_ADDR'] ?? null
]);

$filename = 'MEDX-Financial-Report-' .
    gmdate('Y-m-d-His') . '.csv';

header('Content-Type: text/csv; charset=UTF-8');

header(
    'Content-Disposition: attachment; filename="' .
    $filename . '"'
);

header('Cache-Control: no-store, private');

$output = fopen('php://output', 'w');

fwrite($output, "\xEF\xBB\xBF");

fputcsv($output, [
    'Claim Number',
    'Practice',
    'Payer',
    'Service Date',
    'Status',
    'Submitted',
    'Total Billed USD',
    'Total Paid USD',
    'Adjustments USD',
    'Outstanding USD',
    'Patient Responsibility USD',
    'Historical Denial'
], ',', '"', '');

foreach ($claims as $c) {

    fputcsv($output, [
        safeCsvValue($c['claim_number']),
        safeCsvValue($c['practice_name']),
        safeCsvValue($c['payer_name']),
        usDate($c['service_date']),
        safeCsvValue($c['status']),
        $c['submitted_at'] ? 'Yes' : 'No',
        $c['total_billed'],
        $c['total_paid'],
        $c['total_adjustment'],
        $c['outstanding_balance'],
        $c['patient_responsibility'],
        $c['has_denial'] ? 'Yes' : 'No'
    ], ',', '"', '');
}

fclose($output);

exit;