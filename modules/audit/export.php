<?php

require_once __DIR__ .
    '/../../config/security-functions.php';

requirePermission('audit.view');

securityVerifyPost();

$exportRecords = securityLogs($_POST, 5000);

securityAudit(
    'audit_exported',
    'Employee exported the audit activity register.'
);

function safeCsvCell($value): string
{
    $value = (string)$value;

    if (preg_match(
        '/^[\s\x00-\x1F]*[=+\-@]/u',
        $value
    )) {
        return "'" . $value;
    }

    return $value;
}

header('Content-Type: text/csv; charset=UTF-8');

header(
    'Content-Disposition: attachment; filename="medx-audit-' .
    gmdate('Y-m-d') . '.csv"'
);

header('Cache-Control: no-store');

$output = fopen('php://output', 'w');

fwrite($output, "\xEF\xBB\xBF");

fputcsv($output, [
    'Event ID',
    'Employee',
    'Action',
    'Module',
    'Record ID',
    'Description',
    'Timestamp UTC'
], ',', '"', '');

foreach ($exportRecords as $exportRecord) {

    fputcsv($output, array_map(
        'safeCsvCell',
        [
            $exportRecord['id'],
            $exportRecord['full_name'] ?? 'System',
            $exportRecord['action'],
            $exportRecord['module'],
            $exportRecord['record_id'] ?? '',
            $exportRecord['description'] ?? '',
            $exportRecord['created_at']
        ]
    ), ',', '"', '');
}

fclose($output);

exit;