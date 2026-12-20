<?php

require_once __DIR__ . '/../../config/payment-functions.php';

requirePermission('payments.manage');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

try {

    $id = (int)($_GET['claim_id'] ?? 0);

    $claim = getClaim($id);

    if (
        !$claim ||
        !canAccessPractice((int)$claim['practice_id']) ||
        !in_array(
            $claim['status'],
            ['accepted', 'partially_paid', 'denied'],
            true
        )
    ) {
        throw new RuntimeException('Claim unavailable.');
    }

    $lines = paymentClaimLines($id);

    $result = [];

    foreach ($lines as $line) {

        $remaining = paymentCents($line['line_total'])
            - paymentCents($line['paid_amount'])
            - paymentCents($line['adjustment_amount']);

        $result[] = [
            'id' => (int)$line['id'],
            'code' => $line['code_snapshot'],
            'description' => $line['description_snapshot'],
            'remaining' => paymentDecimal($remaining),
            'patient_balance' => $line['patient_balance']
        ];
    }

    echo json_encode([
        'success' => true,
        'claim_number' => $claim['claim_number'],
        'patient_name' => $claim['first_name'] . ' ' . $claim['last_name'],
        'balance' => $claim['outstanding_balance'],
        'lines' => $result
    ], JSON_THROW_ON_ERROR);

} catch (Throwable $e) {

    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'Unable to load claim details.'
    ]);
}