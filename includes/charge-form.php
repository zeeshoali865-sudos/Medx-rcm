<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/operations-functions.php';

$user = requireLogin();

$org = (int)$user['organization_id'];

$pageTitle = $isEdit
    ? 'Edit Charge'
    : 'New Charge Entry';

$errors = [];

$patients = chargePatients();
$codes = chargeCodes();

$data = [
    'patient_id' => '',
    'provider_id' => '',
    'insurance_id' => '',
    'service_date' => date('Y-m-d'),
    'place_of_service' => '11',
    'billing_type' => 'insurance',
    'notes' => ''
];

// Optional encounter handoff. Standalone charge entry remains unchanged.
$opsVisitId = !$isEdit ? opsId($_POST['visit_id'] ?? $_GET['visit_id'] ?? 0) : 0;
$opsLinkedVisit = null;
if ($opsVisitId) {
    try {
        $opsLinkedVisit = opsBillingVisit($opsVisitId);
    } catch (DomainException $ex) {
        http_response_code(409);
        exit(e($ex->getMessage()));
    }
    $data['patient_id'] = (string)$opsLinkedVisit['patient_id'];
    $data['provider_id'] = (string)$opsLinkedVisit['provider_id'];
    $data['service_date'] = $opsLinkedVisit['service_date'];
}

$diagnoses = [];

$lines = [[
    'procedure_code_id' => '',
    'modifier_1' => '',
    'modifier_2' => '',
    'modifier_3' => '',
    'modifier_4' => '',
    'units' => '1',
    'unit_charge' => '0.00',
    'pointers' => [1]
]];

if ($isEdit) {

    $details = chargeDetails($chargeId);

    if (!$details) {

        http_response_code(404);
        exit('Charge not found.');
    }

    if (in_array(
        $details['charge']['status'],
        ['claimed', 'void'],
        true
    )) {

        http_response_code(409);
        exit('This charge cannot be edited.');
    }

    $data = array_intersect_key(
        $details['charge'],
        $data
    );

    $diagnoses = array_column(
        $details['diagnoses'],
        'diagnosis_code_id'
    );

    $lines = $details['lines'];
}

// =========================================
// PROCESS FORM
// =========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {

        http_response_code(403);
        exit('Invalid security token.');
    }

    foreach ($data as $key => $value) {

        $raw = $_POST[$key] ?? '';

        $data[$key] = is_string($raw)
            ? trim($raw)
            : '';
    }

    $diagnoses = is_array($_POST['diagnoses'] ?? null)
        ? array_values($_POST['diagnoses'])
        : [];

    $lines = is_array($_POST['lines'] ?? null)
        ? array_values($_POST['lines'])
        : [];

    $saveMode = $_POST['save_mode'] ?? 'draft';

    if (!in_array(
        $saveMode,
        ['draft', 'validate'],
        true
    )) {
        $errors[] = 'Invalid save mode.';
    }

    $patientId = filter_var(
        $data['patient_id'],
        FILTER_VALIDATE_INT
    ) ?: 0;

    $providerId = filter_var(
        $data['provider_id'],
        FILTER_VALIDATE_INT
    ) ?: 0;

    $insuranceId = filter_var(
        $data['insurance_id'],
        FILTER_VALIDATE_INT
    ) ?: null;

    if ($opsLinkedVisit && (
        $patientId !== (int)$opsLinkedVisit['patient_id'] ||
        $providerId !== (int)$opsLinkedVisit['provider_id'] ||
        $data['service_date'] !== $opsLinkedVisit['service_date']
    )) {
        $errors[] = 'Patient, rendering provider and service date must match the source encounter.';
    }

    $patient = getPatient($patientId);

    if (
        !$patient ||
        $patient['status'] !== 'active' ||
        !canAccessPractice((int)$patient['practice_id'])
    ) {
        $errors[] = 'Select an available patient.';
    }

    if (
        $isEdit &&
        $patientId !== (int)$details['charge']['patient_id']
    ) {
        $errors[] = 'Patient cannot be changed on an existing charge.';
    }

    if (!validPatientDate($data['service_date'])) {
        $errors[] = 'Enter a valid service date.';
    }

    if (!isset(
        placeOfServices()[$data['place_of_service']]
    )) {
        $errors[] = 'Invalid place of service.';
    }

    if (!in_array(
        $data['billing_type'],
        ['insurance', 'self_pay'],
        true
    )) {
        $errors[] = 'Invalid billing type.';
    }

    if ($data['billing_type'] === 'self_pay') {
        $insuranceId = null;
    }

    if (
        $data['billing_type'] === 'insurance'
        && !$insuranceId
    ) {
        $errors[] = 'Select an insurance policy.';
    }

    if (mb_strlen($data['notes']) > 1000) {
        $errors[] = 'Notes cannot exceed 1000 characters.';
    }

    if (
        count($diagnoses) < 1 ||
        count($diagnoses) > 12
    ) {
        $errors[] = 'Enter between 1 and 12 diagnoses.';
    }

    if (
        count($lines) < 1 ||
        count($lines) > 20
    ) {
        $errors[] = 'Enter between 1 and 20 procedure lines.';
    }

    $date = $data['service_date'];

    $diagnosisRecords = [];
    $lineRecords = [];
    $validationResults = [];
    $totalCents = 0;

    $addRule = function (
        string $code,
        string $name,
        string $severity,
        string $result,
        string $message
    ) use (&$validationResults): void {

        $validationResults[] = [
            $code,
            $name,
            $severity,
            $result,
            $message
        ];
    };

    // Validate diagnosis records.

    if (!$errors) {

        $seenDiagnoses = [];

        foreach ($diagnoses as $position => $id) {

            $id = filter_var(
                $id,
                FILTER_VALIDATE_INT
            ) ?: 0;

            $record = getMedicalCode($id);

            if (
                !$record ||
                $record['code_type'] !== 'icd10' ||
                !chargeCodeAvailable($record, $date)
            ) {

                $errors[] =
                    'Invalid diagnosis at position '
                    . ($position + 1);

                continue;
            }

            if (isset($seenDiagnoses[$id])) {

                $errors[] = 'Duplicate diagnosis code.';
                continue;
            }

            $seenDiagnoses[$id] = true;

            $diagnosisRecords[$position + 1] =
                $record;
        }
    }

    // Validate procedure lines.

    if (!$errors) {

        $seenLines = [];

        foreach ($lines as $index => $line) {

            if (!is_array($line)) {

                $errors[] = 'Invalid procedure line.';
                continue;
            }

            $lineNo = $index + 1;

            $procedureId = filter_var(
                $line['procedure_code_id'] ?? 0,
                FILTER_VALIDATE_INT
            ) ?: 0;

            $procedure = getMedicalCode($procedureId);

            if (
                !$procedure ||
                !in_array(
                    $procedure['code_type'],
                    ['cpt', 'hcpcs'],
                    true
                ) ||
                !chargeCodeAvailable($procedure, $date)
            ) {

                $errors[] =
                    "Invalid procedure on line $lineNo.";

                continue;
            }

            $units = chargeDecimal(
                $line['units'] ?? '',
                3
            );

            $rate = chargeDecimal(
                $line['unit_charge'] ?? '',
                6
            );

            if (
                $units === null ||
                $units <= 0 ||
                $rate === null
            ) {

                $errors[] =
                    "Invalid units or fee on line $lineNo.";

                continue;
            }

            $lineCents = intdiv(
                ($units * $rate) + 50,
                100
            );

            $modifiers = [];

            for ($m = 1; $m <= 4; $m++) {

                $raw = $line['modifier_' . $m] ?? '';

                $modifier = is_string($raw)
                    ? strtoupper(trim($raw))
                    : '';

                if ($modifier !== '') {

                    $stmt = $pdo->prepare("
                        SELECT *
                        FROM medical_codes
                        WHERE organization_id = ?
                          AND code_type = 'modifier'
                          AND code = ?
                        LIMIT 1
                    ");

                    $stmt->execute([
                        $org,
                        $modifier
                    ]);

                    $record = $stmt->fetch();

                    if (
                        !$record ||
                        !chargeCodeAvailable($record, $date)
                    ) {

                        $errors[] =
                            "Invalid modifier on line $lineNo.";
                    }

                    if (in_array(
                        $modifier,
                        $modifiers,
                        true
                    )) {

                        $errors[] =
                            "Repeated modifier on line $lineNo.";
                    }
                }

                $modifiers[] = $modifier ?: null;
            }

            $rawPointers = is_array(
                $line['pointers'] ?? null
            ) ? $line['pointers'] : [];

            $pointers = [];

            foreach ($rawPointers as $pointer) {

                $position = filter_var(
                    $pointer,
                    FILTER_VALIDATE_INT
                );

                if (
                    !$position ||
                    !isset($diagnosisRecords[$position])
                ) {

                    $errors[] =
                        "Invalid diagnosis pointer on line $lineNo.";

                    continue;
                }

                $pointers[] = $position;
            }

            $pointers = array_values(
                array_unique($pointers)
            );

            if (
                count($pointers) < 1 ||
                count($pointers) > 4
            ) {

                $errors[] =
                    "Select 1 to 4 diagnosis pointers on line $lineNo.";
            }

            $signatureModifiers = array_filter($modifiers);
            sort($signatureModifiers);

            $signature = $procedureId . ':' .
                implode(',', $signatureModifiers);

            if (isset($seenLines[$signature])) {

                $addRule(
                    'REPEATED_LINE',
                    'Repeated Procedure',
                    'warning',
                    'failed',
                    "Potential repeated procedure on line $lineNo."
                );
            }

            $seenLines[$signature] = true;

            if ($lineCents === 0) {

                $addRule(
                    'ZERO_CHARGE',
                    'Zero Charge',
                    'warning',
                    'failed',
                    "Line $lineNo has a zero charge."
                );
            }

            $totalCents += $lineCents;

            $lineRecords[] = [
                'procedure' => $procedure,
                'units' => chargeDecimalString($units),
                'rate' => chargeDecimalString($rate),
                'total' => chargeDecimalString($lineCents),
                'modifiers' => $modifiers,
                'pointers' => $pointers
            ];
        }
    }

    if ($totalCents > 999999999999) {

        $errors[] = 'Total charge exceeds the supported limit.';
    }

    // =====================================
    // SAVE TRANSACTION
    // =====================================

    if (!$errors) {

        try {

            $practiceId = (int)$patient['practice_id'];

            $pdo->beginTransaction();

            if ($opsVisitId) {
                $lockedVisit = opsBillingVisit($opsVisitId, true);
                if ((int)$lockedVisit['practice_id'] !== $practiceId ||
                    (int)$lockedVisit['patient_id'] !== $patientId ||
                    (int)$lockedVisit['provider_id'] !== $providerId ||
                    $lockedVisit['service_date'] !== $data['service_date']) {
                    throw new RuntimeException('Encounter details changed. Reload the charge form.');
                }
            }

            // Lock patient to serialize charge creation.

            $stmt = $pdo->prepare("
                SELECT id
                FROM patients
                WHERE id = ?
                  AND organization_id = ?
                  AND practice_id = ?
                  AND status = 'active'
                FOR UPDATE
            ");

            $stmt->execute([
                $patientId,
                $org,
                $practiceId
            ]);

            if (
                !$stmt->fetchColumn() ||
                !canAccessPractice($practiceId)
            ) {
                throw new RuntimeException(
                    'Patient or practice unavailable.'
                );
            }

            // Validate practice and service date.

            $stmt = $pdo->prepare("
                SELECT timezone
                FROM practices
                WHERE id = ?
                  AND organization_id = ?
                  AND status = 'active'
                FOR UPDATE
            ");

            $stmt->execute([$practiceId, $org]);

            $timezone = $stmt->fetchColumn();

            if (!$timezone) {
                throw new RuntimeException(
                    'Practice unavailable.'
                );
            }

            $today = (new DateTimeImmutable(
                'today',
                new DateTimeZone($timezone)
            ))->format('Y-m-d');

            if ($date > $today) {

                throw new RuntimeException(
                    'Service date cannot be in the future.'
                );
            }

            // Validate provider ownership.

            $stmt = $pdo->prepare("
                SELECT id, npi
                FROM providers
                WHERE id = ?
                  AND organization_id = ?
                  AND practice_id = ?
                  AND status = 'active'
                FOR UPDATE
            ");

            $stmt->execute([
                $providerId,
                $org,
                $practiceId
            ]);

            $provider = $stmt->fetch();

            if (!$provider) {

                throw new RuntimeException(
                    'Select a provider from the patient practice.'
                );
            }

            if (!validNpi($provider['npi'])) {

                $addRule(
                    'PROVIDER_NPI',
                    'Provider NPI',
                    'error',
                    'failed',
                    'Provider NPI failed local format validation.'
                );
            }

            // Recheck medical code status under locks.

            $codeIds = array_column(
                $diagnosisRecords,
                'id'
            );

            foreach ($lineRecords as $line) {

                $codeIds[] = $line['procedure']['id'];

                foreach ($line['modifiers'] as $modifier) {

                    if ($modifier === null) {
                        continue;
                    }

                    $stmt = $pdo->prepare("
                        SELECT id
                        FROM medical_codes
                        WHERE organization_id = ?
                          AND code_type = 'modifier'
                          AND code = ?
                    ");

                    $stmt->execute([$org, $modifier]);

                    $modifierId = $stmt->fetchColumn();

                    if (!$modifierId) {
                        throw new RuntimeException(
                            'Modifier no longer available.'
                        );
                    }

                    $codeIds[] = $modifierId;
                }
            }

            $codeIds = array_unique($codeIds);
            sort($codeIds);

            foreach ($codeIds as $codeId) {

                $stmt = $pdo->prepare("
                    SELECT *
                    FROM medical_codes
                    WHERE id = ?
                      AND organization_id = ?
                    FOR UPDATE
                ");

                $stmt->execute([$codeId, $org]);

                $record = $stmt->fetch();

                if (
                    !$record ||
                    !chargeCodeAvailable($record, $date)
                ) {
                    throw new RuntimeException(
                        'A medical code is no longer available.'
                    );
                }
            }

            // Insurance and eligibility validation.

            if ($insuranceId) {

                $stmt = $pdo->prepare("
                    SELECT
                        i.*,
                        p.status AS payer_status

                    FROM patient_insurances i

                    INNER JOIN payers p
                        ON p.id = i.payer_id
                        AND p.organization_id = i.organization_id

                    WHERE i.id = ?
                      AND i.organization_id = ?
                      AND i.practice_id = ?
                      AND i.patient_id = ?

                    FOR UPDATE
                ");

                $stmt->execute([
                    $insuranceId,
                    $org,
                    $practiceId,
                    $patientId
                ]);

                $insurance = $stmt->fetch();

                if (
                    !$insurance ||
                    $insurance['status'] !== 'active' ||
                    $insurance['payer_status'] !== 'active'
                ) {

                    throw new RuntimeException(
                        'Insurance is unavailable for this patient.'
                    );
                }

                if (
                    $date < $insurance['effective_date'] ||
                    (
                        $insurance['termination_date'] &&
                        $date > $insurance['termination_date']
                    )
                ) {

                    $addRule(
                        'COVERAGE_DATE',
                        'Insurance Coverage',
                        'error',
                        'failed',
                        'Service date is outside the policy coverage period.'
                    );
                }

                $stmt = $pdo->prepare("
                    SELECT result, checked_at
                    FROM eligibility_checks
                    WHERE organization_id = ?
                      AND practice_id = ?
                      AND insurance_id = ?
                      AND service_date = ?
                    ORDER BY id DESC
                    LIMIT 1
                ");

                $stmt->execute([
                    $org,
                    $practiceId,
                    $insuranceId,
                    $date
                ]);

                $eligibility = $stmt->fetch();

                if (
                    !$eligibility ||
                    $eligibility['result'] !== 'active' ||
                    $insurance['eligibility_status'] !== 'active' ||
                    $eligibility['checked_at'] <
                        $insurance['updated_at']
                ) {

                    $addRule(
                        'ELIGIBILITY',
                        'Eligibility Verification',
                        'warning',
                        'failed',
                        'Current simulated eligibility for this service date requires review.'
                    );

                } else {

                    $addRule(
                        'ELIGIBILITY',
                        'Eligibility Verification',
                        'info',
                        'passed',
                        'Local eligibility simulation passed. Not live payer verification.'
                    );
                }
            }

            // Duplicate detection.

            foreach ($lineRecords as $line) {

                $stmt = $pdo->prepare("
                    SELECT c.id

                    FROM charges c

                    INNER JOIN charge_lines l
                        ON l.charge_id = c.id
                        AND l.organization_id = c.organization_id

                    WHERE c.organization_id = ?
                      AND c.practice_id = ?
                      AND c.patient_id = ?
                      AND c.provider_id = ?
                      AND c.service_date = ?
                      AND c.id <> ?
                      AND c.status <> 'void'
                      AND l.procedure_code_id = ?

                    LIMIT 1
                ");

                $stmt->execute([
                    $org,
                    $practiceId,
                    $patientId,
                    $providerId,
                    $date,
                    $chargeId,
                    $line['procedure']['id']
                ]);

                if ($stmt->fetchColumn()) {

                    $addRule(
                        'DUPLICATE_CHARGE',
                        'Potential Duplicate Charge',
                        'warning',
                        'failed',
                        'Another charge contains procedure ' .
                        $line['procedure']['code'] .
                        ' for the same patient, provider and service date.'
                    );
                }

                // Optional local coding associations.

                foreach ($line['pointers'] as $position) {

                    $stmt = $pdo->prepare("
                        SELECT id
                        FROM coding_mappings
                        WHERE organization_id = ?
                          AND diagnosis_code_id = ?
                          AND procedure_code_id = ?
                          AND status = 'active'
                        LIMIT 1
                    ");

                    $stmt->execute([
                        $org,
                        $diagnosisRecords[$position]['id'],
                        $line['procedure']['id']
                    ]);

                    if (!$stmt->fetchColumn()) {

                        $addRule(
                            'LOCAL_MAPPING',
                            'Coding Association',
                            'info',
                            'failed',
                            'No local review association for ' .
                            $diagnosisRecords[$position]['code'] .
                            ' and ' .
                            $line['procedure']['code'] .
                            '. This does not establish a coding error.'
                        );
                    }
                }
            }

            $addRule(
                'CODE_CHECK',
                'Medical Code Validation',
                'info',
                'passed',
                'Local code format, status and date checks passed.'
            );

            $addRule(
                'AMOUNT_CHECK',
                'Charge Calculation',
                'info',
                'passed',
                'All charge amounts calculated on the server.'
            );

            $requiresReview = false;

            foreach ($validationResults as $rule) {

                if (
                    $rule[3] === 'failed' &&
                    in_array(
                        $rule[2],
                        ['warning', 'error'],
                        true
                    )
                ) {

                    $requiresReview = true;
                }
            }

            $status = $saveMode === 'draft'
                ? 'draft'
                : (
                    $requiresReview
                    ? 'needs_review'
                    : 'ready'
                );

            $total = chargeDecimalString($totalCents);

            if ($isEdit) {

                $stmt = $pdo->prepare("
                    SELECT status
                    FROM charges
                    WHERE id = ?
                      AND organization_id = ?
                      AND practice_id = ?
                      AND patient_id = ?
                    FOR UPDATE
                ");

                $stmt->execute([
                    $chargeId,
                    $org,
                    $practiceId,
                    $patientId
                ]);

                $oldStatus = $stmt->fetchColumn();

                if (
                    !$oldStatus ||
                    in_array(
                        $oldStatus,
                        ['claimed', 'void'],
                        true
                    )
                ) {

                    throw new RuntimeException(
                        'Charge is locked.'
                    );
                }

                // Keep an existing encounter-charge link consistent when editing.
                if (opsInstalled()) {
                    $linkedVisit = opsQuery("SELECT provider_id,service_date FROM medx_visits
                        WHERE organization_id=? AND practice_id=? AND charge_id=? FOR UPDATE",
                        [$org,$practiceId,$chargeId])->fetch();
                    if ($linkedVisit && ((int)$linkedVisit['provider_id'] !== $providerId ||
                        $linkedVisit['service_date'] !== $data['service_date'])) {
                        throw new RuntimeException('Provider and service date cannot be changed on an encounter-linked charge.');
                    }
                }

                $stmt = $pdo->prepare("
                    UPDATE charges
                    SET provider_id = ?,
                        insurance_id = ?,
                        service_date = ?,
                        place_of_service = ?,
                        billing_type = ?,
                        total_amount = ?,
                        notes = ?,
                        status = ?
                    WHERE id = ?
                      AND organization_id = ?
                ");

                $stmt->execute([
                    $providerId,
                    $insuranceId,
                    $date,
                    $data['place_of_service'],
                    $data['billing_type'],
                    $total,
                    $data['notes'] ?: null,
                    $status,
                    $chargeId,
                    $org
                ]);

                // Remove old detail rows in FK-safe order.

                foreach ([
                    'charge_line_diagnoses',
                    'charge_lines',
                    'charge_diagnoses',
                    'charge_validations'
                ] as $table) {

                    $stmt = $pdo->prepare("
                        DELETE FROM $table
                        WHERE organization_id = ?
                          AND charge_id = ?
                    ");

                    $stmt->execute([
                        $org,
                        $chargeId
                    ]);
                }

            } else {

                $stmt = $pdo->prepare("
                    INSERT INTO charges (
                        organization_id,
                        practice_id,
                        patient_id,
                        provider_id,
                        insurance_id,
                        charge_number,
                        service_date,
                        place_of_service,
                        billing_type,
                        total_amount,
                        currency,
                        notes,
                        status,
                        created_by
                    )
                    VALUES (
                        ?, ?, ?, ?, ?, ?, ?,
                        ?, ?, ?, 'USD', ?, ?, ?
                    )
                ");

                $stmt->execute([
                    $org,
                    $practiceId,
                    $patientId,
                    $providerId,
                    $insuranceId,
                    chargeNumber(),
                    $date,
                    $data['place_of_service'],
                    $data['billing_type'],
                    $total,
                    $data['notes'] ?: null,
                    $status,
                    $user['id']
                ]);

                $chargeId = (int)$pdo->lastInsertId();
            }

            // Save diagnosis records.

            $stmt = $pdo->prepare("
                INSERT INTO charge_diagnoses (
                    organization_id,
                    charge_id,
                    diagnosis_code_id,
                    diagnosis_position,
                    code_snapshot,
                    description_snapshot
                )
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            foreach ($diagnosisRecords as $position => $record) {

                $stmt->execute([
                    $org,
                    $chargeId,
                    $record['id'],
                    $position,
                    $record['code'],
                    $record['description']
                ]);
            }

            // Save procedure lines.

            foreach ($lineRecords as $index => $line) {

                $stmt = $pdo->prepare("
                    INSERT INTO charge_lines (
                        organization_id,
                        charge_id,
                        procedure_code_id,
                        line_number,
                        code_snapshot,
                        description_snapshot,
                        modifier_1,
                        modifier_2,
                        modifier_3,
                        modifier_4,
                        units,
                        unit_charge,
                        line_total
                    )
                    VALUES (
                        ?, ?, ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?, ?
                    )
                ");

                $stmt->execute([
                    $org,
                    $chargeId,
                    $line['procedure']['id'],
                    $index + 1,
                    $line['procedure']['code'],
                    $line['procedure']['description'],
                    ...$line['modifiers'],
                    $line['units'],
                    $line['rate'],
                    $line['total']
                ]);

                $lineId = (int)$pdo->lastInsertId();

                $stmt = $pdo->prepare("
                    INSERT INTO charge_line_diagnoses (
                        organization_id,
                        charge_id,
                        charge_line_id,
                        diagnosis_position
                    )
                    VALUES (?, ?, ?, ?)
                ");

                foreach ($line['pointers'] as $pointer) {

                    $stmt->execute([
                        $org,
                        $chargeId,
                        $lineId,
                        $pointer
                    ]);
                }
            }

            // Save validation results.

            $stmt = $pdo->prepare("
                INSERT INTO charge_validations (
                    organization_id,
                    charge_id,
                    rule_code,
                    rule_name,
                    severity,
                    result,
                    message
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            foreach ($validationResults as $rule) {

                $stmt->execute([
                    $org,
                    $chargeId,
                    ...$rule
                ]);
            }

            chargeAudit(
                $isEdit
                    ? 'charge_updated'
                    : 'charge_created',
                $chargeId
            );

            if ($opsVisitId) {
                opsAttachCharge($opsVisitId, $chargeId);
            }

            $pdo->commit();

            $_SESSION['charge_success'] =
                'Charge saved successfully.';
            if ($data['billing_type'] === 'insurance' && hasPermission('hcfa.generate')) {
                try { require_once __DIR__ . '/../config/hcfa-auto.php'; $hcfaResult = hcfaAutoGenerate($chargeId); $_SESSION['charge_success'] .= ' ' . $hcfaResult['message']; }
                catch (Throwable $hcfaError) { error_log($hcfaError->getMessage()); $_SESSION['charge_success'] .= ' HCFA draft unavailable; charge saved.'; }
            }

            header('Location: view.php?id=' . $chargeId);
            exit;

        } catch (Throwable $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($exception->getMessage());

            $errors[] = $exception instanceof PDOException
                ? 'Database operation failed. Check the server error log.'
                : (
                    $exception instanceof RuntimeException
                    ? $exception->getMessage()
                    : 'Unable to save charge.'
                );
        }
    }
}

require __DIR__ . '/header.php';

?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/charges.css">

<section class="welcome-section">

    <div>

        <div class="eyebrow">
            INTELLIGENT CHARGE CAPTURE
        </div>

        <h1><?= e($pageTitle) ?></h1>

        <p>
            Enter medical services and billing information.
        </p>

    </div>

    <a href="index.php" class="secondary-btn">

        <i data-lucide="arrow-left"></i>
        Charge Register

    </a>

</section>

<?php if ($errors): ?>

    <div class="module-alert error-alert">

        <strong>Please review the following:</strong>

        <ul>

            <?php foreach ($errors as $error): ?>

                <li><?= e($error) ?></li>

            <?php endforeach; ?>

        </ul>

    </div>

<?php endif; ?>

<?php if ($opsLinkedVisit): ?>
    <div class="module-alert success-alert">
        Linked encounter: <?= e($opsLinkedVisit['encounter_number']) ?>.
        Verify procedure codes, insurance and place of service before saving.
        <a href="<?= e(opsUrl('visits.php',(int)$opsLinkedVisit['practice_id'],['id'=>$opsVisitId])) ?>">Return to encounter</a>
    </div>
<?php endif; ?>

<form method="POST" id="chargeForm">
    <?php if ($opsVisitId): ?>
        <input type="hidden" name="visit_id" value="<?= $opsVisitId ?>">
    <?php endif; ?>

    <input type="hidden"
           name="csrf_token"
           value="<?= e($_SESSION['csrf_token']) ?>">

    <section class="panel charge-section">

        <div class="panel-heading">

            <div>

                <h3>01. Encounter Information</h3>

                <p>Patient, provider and insurance details</p>

            </div>

            <i data-lucide="clipboard-list"></i>

        </div>

        <div class="form-grid">

            <div class="module-field">

                <label>Patient *</label>

                <select name="patient_id"
                        id="patientId"
                        required
                        <?= $isEdit ? 'disabled' : '' ?>>

                    <option value="">Select Patient</option>

                    <?php foreach ($patients as $patient): ?>

                        <option value="<?= (int)$patient['id'] ?>"
                            <?= (string)$data['patient_id'] ===
                                (string)$patient['id']
                                ? 'selected' : '' ?>>

                            <?= e(
                                $patient['first_name'] . ' ' .
                                $patient['last_name'] . ' — ' .
                                $patient['patient_number']
                            ) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

                <?php if ($isEdit): ?>

                    <input type="hidden"
                           name="patient_id"
                           value="<?= (int)$data['patient_id'] ?>">

                <?php endif; ?>

            </div>

            <div class="module-field">

                <label>Practice</label>

                <input id="practiceName"
                       readonly
                       placeholder="Automatically selected">

            </div>

            <div class="module-field">

                <label>Rendering Provider *</label>

                <select name="provider_id"
                        id="providerId"
                        required>

                    <option value="">Select Provider</option>

                </select>

            </div>

            <div class="module-field">

                <label>Date of Service *</label>

                <input type="date"
                       name="service_date"
                       id="serviceDate"
                       value="<?= e($data['service_date']) ?>"
                       required>

            </div>

            <div class="module-field">

                <label>Billing Type</label>

                <select name="billing_type"
                        id="billingType">

                    <option value="insurance"
                        <?= $data['billing_type'] === 'insurance'
                            ? 'selected' : '' ?>>

                        Insurance

                    </option>

                    <option value="self_pay"
                        <?= $data['billing_type'] === 'self_pay'
                            ? 'selected' : '' ?>>

                        Self Pay

                    </option>

                </select>

            </div>

            <div class="module-field">

                <label>Insurance Policy</label>

                <select name="insurance_id"
                        id="insuranceId">

                    <option value="">Select Insurance</option>

                </select>

                <small id="eligibilityMessage"
                       class="charge-subtext"></small>

            </div>

            <div class="module-field">

                <label>Place of Service *</label>

                <select name="place_of_service" required>

                    <?php foreach (placeOfServices() as $key => $label): ?>

                        <option value="<?= e($key) ?>"
                            <?= (string)$data['place_of_service'] ===
                                (string)$key
                                ? 'selected' : '' ?>>

                            <?= e($key . ' - ' . $label) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

        </div>

        <div id="lookupMessage"
             class="charge-subtext"
             role="status"></div>

    </section>

    <section class="panel charge-section">

        <div class="panel-heading">

            <div>

                <h3>02. Diagnosis Codes</h3>

                <p>Add up to 12 ICD-10-CM diagnoses</p>

            </div>

            <button type="button"
                    class="secondary-btn"
                    id="addDiagnosis">

                <i data-lucide="plus"></i>
                Add Diagnosis

            </button>

        </div>

        <div id="diagnosisContainer"></div>

    </section>

    <section class="panel charge-section">

        <div class="panel-heading">

            <div>

                <h3>03. Procedure & Service Lines</h3>

                <p>Procedures, modifiers, units and charges</p>

            </div>

            <button type="button"
                    class="secondary-btn"
                    id="addProcedure">

                <i data-lucide="plus"></i>
                Add Procedure

            </button>

        </div>

        <div id="procedureContainer"></div>

        <div id="duplicateWarning"
             class="charge-warning"
             hidden>

            Potential repeated procedure detected.
            Review before billing.

        </div>

    </section>

    <section class="panel charge-section">

        <div class="panel-heading">

            <h3>04. Billing Notes</h3>

        </div>

        <textarea
            name="notes"
            class="charge-textarea"
            maxlength="1000"
            placeholder="Enter billing review notes..."><?= e($data['notes']) ?></textarea>

    </section>

    <section class="charge-summary">

        <div>

            <div class="eyebrow">
                TOTAL ENCOUNTER CHARGES
            </div>

            <h2 id="grandTotal">$0.00</h2>

            <p id="lineCount">0 service lines · USD</p>

        </div>

        <div class="charge-actions">

            <button type="submit"
                    name="save_mode"
                    value="draft"
                    class="secondary-btn">

                <i data-lucide="file-text"></i>
                Save Draft

            </button>

            <button type="submit"
                    name="save_mode"
                    value="validate"
                    class="primary-btn">

                <i data-lucide="shield-check"></i>
                Validate & Save

            </button>

        </div>

    </section>

</form>

<script type="application/json" id="chargeConfig">
<?= json_encode([
    'codes' => $codes,
    'diagnoses' => $diagnoses,
    'lines' => $lines,
    'provider_id' => $data['provider_id'],
    'insurance_id' => $data['insurance_id']
], JSON_HEX_TAG |
   JSON_HEX_AMP |
   JSON_HEX_APOS |
   JSON_HEX_QUOT |
   JSON_INVALID_UTF8_SUBSTITUTE) ?>
</script>

<script src="<?= BASE_URL ?>assets/js/charges.js"></script>

<?php require __DIR__ . '/footer.php'; ?>