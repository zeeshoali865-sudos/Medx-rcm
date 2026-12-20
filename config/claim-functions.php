<?php

declare(strict_types=1);

require_once __DIR__ . '/charge-functions.php';
require_once __DIR__ . '/claim-requirements.php';

function claimNumber(): string
{
    return 'CLM-' . strtoupper(bin2hex(random_bytes(8)));
}

function claimStatuses(): array
{
    return [
        'draft' => 'Draft',
        'needs_review' => 'Needs Review',
        'ready' => 'Ready to Submit',
        'submitted' => 'Submitted',
        'accepted' => 'Accepted',
        'rejected' => 'Rejected',
        'denied' => 'Denied',
        'partially_paid' => 'Partially Paid',
        'paid' => 'Paid',
        'void' => 'Void'
    ];
}

function claimQuery(
    string $sql,
    array $params = []
): PDOStatement
{
    global $pdo;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt;
}

function getClaim(
    int $id,
    bool $lock = false
): ?array
{
    [$scope, $params] = patientScope('c');

    $params[] = $id;

    $sql = "
        SELECT c.*,
               p.first_name,
               p.last_name,
               p.patient_number,
               p.date_of_birth,
               p.gender,
               p.address,
               p.city,
               p.state,
               p.zip_code,
               p.status AS patient_status,
               pr.practice_name,
               pr.status AS practice_status,
               pv.npi,
               pv.status AS provider_status,
               CONCAT(
                   pv.first_name, ' ', pv.last_name
               ) AS provider_name,
               py.payer_name

        FROM claims c

        INNER JOIN patients p
            ON p.id = c.patient_id
            AND p.organization_id = c.organization_id
            AND p.practice_id = c.practice_id

        INNER JOIN practices pr
            ON pr.id = c.practice_id
            AND pr.organization_id = c.organization_id

        INNER JOIN providers pv
            ON pv.id = c.provider_id
            AND pv.organization_id = c.organization_id
            AND pv.practice_id = c.practice_id

        LEFT JOIN patient_insurances pi
            ON pi.id = c.insurance_id
            AND pi.organization_id = c.organization_id
            AND pi.practice_id = c.practice_id
            AND pi.patient_id = c.patient_id

        LEFT JOIN payers py
            ON py.id = pi.payer_id
            AND py.organization_id = c.organization_id

        WHERE $scope AND c.id = ?
    ";

    if ($lock) {
        $sql .= ' FOR UPDATE';
    }

    return claimQuery($sql, $params)->fetch() ?: null;
}

function claimHistory(
    int $id,
    ?string $previous,
    string $status,
    string $action,
    string $remarks
): void
{
    $user = requireLogin();

    claimQuery("
        INSERT INTO claim_status_history (
            organization_id,
            claim_id,
            previous_status,
            new_status,
            action,
            remarks,
            changed_by
        )
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ", [
        $user['organization_id'],
        $id,
        $previous,
        $status,
        $action,
        $remarks,
        $user['id']
    ]);

    claimQuery("
        INSERT INTO activity_logs (
            organization_id,
            user_id,
            action,
            module,
            record_id,
            description,
            ip_address
        )
        VALUES (?, ?, ?, 'claims', ?, ?, ?)
    ", [
        $user['organization_id'],
        $user['id'],
        $action,
        $id,
        $remarks,
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}

// =========================================
// GENERATE CLAIM FROM VALIDATED CHARGE
// =========================================

function generateClaim(int $chargeId): int
{
    global $pdo;

    requirePermission('claims.manage');

    $user = requireLogin();
    $org = (int)$user['organization_id'];

    $pdo->beginTransaction();

    try {

        $charge = getCharge($chargeId);

        if (!$charge) {
            throw new RuntimeException(
                'Charge not found.'
            );
        }

        if (!canAccessPractice(
            (int)$charge['practice_id']
        )) {
            throw new RuntimeException(
                'Practice access denied.'
            );
        }

        $charge = claimQuery("
            SELECT *
            FROM charges
            WHERE id = ?
              AND organization_id = ?
            FOR UPDATE
        ", [$chargeId, $org])->fetch();

        if (!$charge || $charge['status'] !== 'ready') {
            throw new RuntimeException(
                'Only ready charges can generate claims.'
            );
        }

        if (!canAccessPractice(
            (int)$charge['practice_id']
        )) {
            throw new RuntimeException(
                'Practice access denied.'
            );
        }

        if (
            $charge['billing_type'] !== 'insurance' ||
            !$charge['insurance_id']
        ) {
            throw new RuntimeException(
                'Self-pay charges do not generate insurance claims.'
            );
        }

        $existing = claimQuery("
            SELECT id
            FROM claims
            WHERE organization_id = ?
              AND charge_id = ?
        ", [$org, $chargeId])->fetchColumn();

        if ($existing) {
            throw new RuntimeException(
                'A claim already exists for this charge.'
            );
        }

        // CREATE CLAIM MASTER RECORD

        claimQuery("
            INSERT INTO claims (
                organization_id,
                practice_id,
                charge_id,
                patient_id,
                provider_id,
                insurance_id,
                claim_number,
                service_date,
                place_of_service,
                total_billed,
                outstanding_balance,
                created_by
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            $org,
            $charge['practice_id'],
            $chargeId,
            $charge['patient_id'],
            $charge['provider_id'],
            $charge['insurance_id'],
            claimNumber(),
            $charge['service_date'],
            $charge['place_of_service'],
            $charge['total_amount'],
            $charge['total_amount'],
            $user['id']
        ]);

        $claimId = (int)$pdo->lastInsertId();

        // COPY DIAGNOSIS CODES

        claimQuery("
            INSERT INTO claim_diagnoses (
                organization_id,
                claim_id,
                diagnosis_code_id,
                diagnosis_position,
                code_snapshot,
                description_snapshot
            )
            SELECT
                organization_id,
                ?,
                diagnosis_code_id,
                diagnosis_position,
                code_snapshot,
                description_snapshot
            FROM charge_diagnoses
            WHERE organization_id = ?
              AND charge_id = ?
        ", [
            $claimId,
            $org,
            $chargeId
        ]);

        // COPY SERVICE LINES

        claimQuery("
            INSERT INTO claim_lines (
                organization_id,
                claim_id,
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
            SELECT
                organization_id,
                ?,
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
            FROM charge_lines
            WHERE organization_id = ?
              AND charge_id = ?
        ", [
            $claimId,
            $org,
            $chargeId
        ]);

        // COPY DIAGNOSIS POINTERS

        claimQuery("
            INSERT INTO claim_line_diagnoses (
                organization_id,
                claim_id,
                claim_line_id,
                diagnosis_position
            )
            SELECT
                d.organization_id,
                ?,
                cl.id,
                d.diagnosis_position

            FROM charge_line_diagnoses d

            INNER JOIN charge_lines l
                ON l.id = d.charge_line_id
                AND l.organization_id = d.organization_id
                AND l.charge_id = d.charge_id

            INNER JOIN claim_lines cl
                ON cl.organization_id = d.organization_id
                AND cl.claim_id = ?
                AND cl.line_number = l.line_number

            WHERE d.organization_id = ?
              AND d.charge_id = ?
        ", [
            $claimId,
            $claimId,
            $org,
            $chargeId
        ]);

        // MARK SOURCE CHARGE AS CLAIMED

        claimQuery("
            UPDATE charges
            SET status = 'claimed'
            WHERE organization_id = ?
              AND id = ?
        ", [
            $org,
            $chargeId
        ]);

        claimHistory(
            $claimId,
            null,
            'draft',
            'claim_generated',
            'Claim generated from validated charge.'
        );

        // AUTOMATIC CLAIM SCRUBBING

        runClaimScrubber($claimId);

        $pdo->commit();

        return $claimId;

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }
}

// =========================================
// INTELLIGENT CLAIM SCRUBBING ENGINE
// =========================================

function runClaimScrubber(int $id): array
{
    global $pdo;

    if (!$pdo->inTransaction()) {
        throw new LogicException(
            'Transaction required.'
        );
    }

    $user = requireLogin();

    $claim = getClaim($id, true);

    if (!$claim) {
        throw new RuntimeException(
            'Claim not found.'
        );
    }

    if (!canAccessPractice(
        (int)$claim['practice_id']
    )) {
        throw new RuntimeException(
            'Practice access denied.'
        );
    }

    if (!in_array(
        $claim['status'],
        ['draft', 'needs_review', 'ready'],
        true
    )) {
        throw new RuntimeException(
            'Claim cannot be scrubbed in its current status.'
        );
    }

    $org = (int)$claim['organization_id'];
    $rules = [];

    // =========================================
    // BACKEND SAFETY VALIDATION
    // =========================================

    $sourceStatus = claimQuery("
        SELECT status
        FROM charges
        WHERE organization_id = ?
          AND practice_id = ?
          AND id = ?
        FOR UPDATE
    ", [
        $org,
        $claim['practice_id'],
        $claim['charge_id']
    ])->fetchColumn();

    if ($sourceStatus !== 'claimed') {

        throw new RuntimeException(
            'Source charge requires correction and claim refresh.'
        );
    }

    // =========================================
    // VALIDATION RULE BUILDER
    // =========================================

    $add = function (
        string $category,
        string $code,
        string $name,
        bool $passed,
        int $points,
        bool $blocking,
        string $message,
        string $recommendation
    ) use (&$rules): void {

        $rules[] = [
            'category' => $category,

            'rule_code' => $code,

            'rule_name' => $name,

            'severity' => $passed
                ? 'info'
                : ($blocking ? 'error' : 'warning'),

            'result' => $passed
                ? 'passed'
                : 'failed',

            'is_blocking' =>
                (!$passed && $blocking) ? 1 : 0,

            'max_points' => $points,

            'earned_points' =>
                $passed ? $points : 0,

            'message' => $passed
                ? 'Local validation passed.'
                : $message,

            'recommendation' => $passed
                ? null
                : $recommendation
        ];
    };

    // =========================================
    // 1. PATIENT DEMOGRAPHICS
    // TOTAL: 20 POINTS
    // =========================================

    $validPatient =
        $claim['patient_status'] === 'active' &&
        trim($claim['first_name']) !== '' &&
        trim($claim['last_name']) !== '' &&
        validPatientDate($claim['date_of_birth']) &&
        $claim['date_of_birth'] <= $claim['service_date'];

    $add(
        'patient',
        'PATIENT_IDENTITY',
        'Patient Identity',
        $validPatient,
        10,
        true,
        'Patient information is incomplete or invalid.',
        'Review patient demographics and date of birth.'
    );

    $validAddress =
        trim((string)$claim['address']) !== '' &&
        trim((string)$claim['city']) !== '' &&
        preg_match(
            '/^[A-Z]{2}$/',
            (string)$claim['state']
        ) &&
        validZipCode((string)$claim['zip_code']);

    $add(
        'patient',
        'PATIENT_ADDRESS',
        'Patient Address',
        (bool)$validAddress,
        10,
        true,
        'Patient address is incomplete.',
        'Update address, city, state and ZIP code.'
    );

    // =========================================
    // 2. INSURANCE AND ELIGIBILITY
    // TOTAL: 20 POINTS
    // =========================================

    $insurance = claimQuery("
        SELECT
            i.*,
            p.status AS payer_status

        FROM patient_insurances i

        INNER JOIN payers p
            ON p.id = i.payer_id
            AND p.organization_id = i.organization_id

        WHERE i.organization_id = ?
          AND i.practice_id = ?
          AND i.patient_id = ?
          AND i.id = ?
    ", [
        $org,
        $claim['practice_id'],
        $claim['patient_id'],
        $claim['insurance_id']
    ])->fetch();

    $coverageValid =
        $insurance &&
        $insurance['status'] === 'active' &&
        $insurance['payer_status'] === 'active' &&
        trim($insurance['member_id']) !== '' &&
        $claim['service_date'] >=
            $insurance['effective_date'] &&
        (
            !$insurance['termination_date'] ||
            $claim['service_date'] <=
                $insurance['termination_date']
        );

    $add(
        'insurance',
        'INSURANCE_COVERAGE',
        'Insurance Coverage',
        (bool)$coverageValid,
        10,
        true,
        'Insurance is missing, inactive or outside coverage dates.',
        'Review the patient insurance policy.'
    );

    // VERIFY EXACT SERVICE DATE ELIGIBILITY

    $eligibility = claimQuery("
        SELECT result, checked_at

        FROM eligibility_checks

        WHERE organization_id = ?
          AND practice_id = ?
          AND insurance_id = ?
          AND service_date = ?

        ORDER BY id DESC
        LIMIT 1
    ", [
        $org,
        $claim['practice_id'],
        $claim['insurance_id'],
        $claim['service_date']
    ])->fetch();

    $eligibilityValid =
        $coverageValid &&
        $eligibility &&
        $eligibility['result'] === 'active' &&
        $insurance['eligibility_status'] === 'active' &&
        $eligibility['checked_at'] >=
            $insurance['updated_at'];

    $add(
        'insurance',
        'ELIGIBILITY_CHECK',
        'Simulated Eligibility',
        (bool)$eligibilityValid,
        10,
        true,
        'Current eligibility simulation is unavailable.',
        'Run eligibility simulation for the exact service date.'
    );

    // =========================================
    // 3. MEDICAL CODING VALIDATION
    // TOTAL: 20 POINTS
    // =========================================

    $diagnoses = claimQuery("
        SELECT *
        FROM claim_diagnoses
        WHERE organization_id = ?
          AND claim_id = ?
        ORDER BY diagnosis_position
    ", [
        $org,
        $id
    ])->fetchAll();

    $lines = claimQuery("
        SELECT *
        FROM claim_lines
        WHERE organization_id = ?
          AND claim_id = ?
        ORDER BY line_number
    ", [
        $org,
        $id
    ])->fetchAll();

    // ICD-10-CM VALIDATION

    $diagnosisValid =
        count($diagnoses) >= 1 &&
        count($diagnoses) <= 12;

    foreach ($diagnoses as $diagnosis) {

        $code = getMedicalCode(
            (int)$diagnosis['diagnosis_code_id']
        );

        if (
            !$code ||
            $code['code_type'] !== 'icd10' ||
            $code['code'] !==
                $diagnosis['code_snapshot'] ||
            !chargeCodeAvailable(
                $code,
                $claim['service_date']
            )
        ) {
            $diagnosisValid = false;
        }
    }

    $add(
        'coding',
        'DIAGNOSIS_CODES',
        'ICD-10-CM Diagnosis Codes',
        $diagnosisValid,
        8,
        true,
        'One or more diagnosis codes are invalid.',
        'Review the diagnosis codes in Medical Coding.'
    );

    // CPT / HCPCS VALIDATION

    $procedureValid =
        count($lines) >= 1 &&
        count($lines) <= 20;

    $pointerValid = count($lines) > 0;

    foreach ($lines as $line) {

        $code = getMedicalCode(
            (int)$line['procedure_code_id']
        );

        if (
            !$code ||
            !in_array(
                $code['code_type'],
                ['cpt', 'hcpcs'],
                true
            ) ||
            $code['code'] !==
                $line['code_snapshot'] ||
            !chargeCodeAvailable(
                $code,
                $claim['service_date']
            )
        ) {
            $procedureValid = false;
        }

        // MODIFIER VALIDATION

        $seenModifiers = [];

        for ($m = 1; $m <= 4; $m++) {

            $modifier = $line['modifier_' . $m];

            if (!$modifier) {
                continue;
            }

            $record = claimQuery("
                SELECT *
                FROM medical_codes
                WHERE organization_id = ?
                  AND code_type = 'modifier'
                  AND code = ?
                LIMIT 1
            ", [
                $org,
                $modifier
            ])->fetch();

            if (
                !$record ||
                !chargeCodeAvailable(
                    $record,
                    $claim['service_date']
                ) ||
                isset($seenModifiers[$modifier])
            ) {
                $procedureValid = false;
            }

            $seenModifiers[$modifier] = true;
        }

        // DIAGNOSIS POINTER VALIDATION

        $pointerCount = (int)claimQuery("
            SELECT COUNT(*)

            FROM claim_line_diagnoses

            WHERE organization_id = ?
              AND claim_id = ?
              AND claim_line_id = ?
        ", [
            $org,
            $id,
            $line['id']
        ])->fetchColumn();

        if (
            $pointerCount < 1 ||
            $pointerCount > 4
        ) {
            $pointerValid = false;
        }
    }

    $add(
        'coding',
        'PROCEDURE_CODES',
        'Procedure Codes and Modifiers',
        $procedureValid,
        8,
        true,
        'Invalid procedure code or modifier detected.',
        'Review CPT, HCPCS and modifier information.'
    );

    $add(
        'coding',
        'DIAGNOSIS_POINTERS',
        'Diagnosis Pointers',
        $pointerValid,
        4,
        true,
        'A service line has invalid diagnosis pointers.',
        'Associate each procedure with one to four diagnoses.'
    );

    // =========================================
    // 4. PROVIDER INFORMATION
    // TOTAL: 15 POINTS
    // =========================================

    $providerValid =
        $claim['provider_status'] === 'active' &&
        $claim['practice_status'] === 'active' &&
        validNpi((string)$claim['npi']);

    $add(
        'provider',
        'PROVIDER_NPI',
        'Rendering Provider NPI',
        $providerValid,
        10,
        true,
        'Provider NPI or practice status is invalid.',
        'Review the provider and practice directory.'
    );

    $add(
        'provider',
        'PLACE_OF_SERVICE',
        'Place of Service',
        isset(
            placeOfServices()[$claim['place_of_service']]
        ),
        5,
        true,
        'Invalid place of service.',
        'Review the encounter place of service.'
    );

    // =========================================
    // 5. FINANCIAL VALIDATION
    // TOTAL: 15 POINTS
    // =========================================

    $sum = 0;

    $financialValid = count($lines) > 0;

    foreach ($lines as $line) {

        $units = chargeDecimal(
            $line['units'],
            6
        );

        $rate = chargeDecimal(
            $line['unit_charge'],
            8
        );

        $stored = chargeDecimal(
            $line['line_total'],
            10
        );

        if (
            $units === null ||
            $rate === null ||
            $stored === null ||
            $units <= 0 ||
            $rate <= 0 ||
            $units > 99999 ||
            $rate > 99999999
        ) {
            $financialValid = false;
            continue;
        }

        $expected = intdiv(
            ($units * $rate) + 50,
            100
        );

        if ($expected !== $stored) {
            $financialValid = false;
        }

        $sum += $stored;
    }

    $add(
        'financial',
        'LINE_CALCULATION',
        'Service Line Calculations',
        $financialValid,
        10,
        true,
        'Invalid units, charges or service line calculations.',
        'Review procedure units and billing amounts.'
    );

    $total = chargeDecimal(
        $claim['total_billed'],
        10
    );

    $add(
        'financial',
        'CLAIM_TOTAL',
        'Claim Total Verification',
        $total !== null &&
        $total > 0 &&
        $sum === $total,
        5,
        true,
        'Claim total does not match its service lines.',
        'Reconcile the encounter billing amounts.'
    );

    // =========================================
    // 6. INTELLIGENT DUPLICATE DETECTION
    // TOTAL: 10 POINTS
    // =========================================

    $duplicate = claimQuery("
        SELECT DISTINCT other.id

        FROM claims other

        INNER JOIN claim_lines ol
            ON ol.claim_id = other.id
            AND ol.organization_id =
                other.organization_id

        INNER JOIN claim_lines current_line
            ON current_line.organization_id =
                ol.organization_id

            AND current_line.procedure_code_id =
                ol.procedure_code_id

        WHERE other.organization_id = ?
          AND other.practice_id = ?
          AND other.patient_id = ?
          AND other.provider_id = ?
          AND other.service_date = ?
          AND other.id <> ?
          AND other.status <> 'void'
          AND current_line.claim_id = ?

        LIMIT 1
    ", [
        $org,
        $claim['practice_id'],
        $claim['patient_id'],
        $claim['provider_id'],
        $claim['service_date'],
        $id,
        $id
    ])->fetchColumn();

    $seenLines = [];
    $repeatedLine = false;

    foreach ($lines as $line) {

        $modifiers = array_filter([
            $line['modifier_1'],
            $line['modifier_2'],
            $line['modifier_3'],
            $line['modifier_4']
        ]);

        sort($modifiers);

        $signature =
            $line['procedure_code_id'] .
            ':' .
            implode(',', $modifiers);

        if (isset($seenLines[$signature])) {
            $repeatedLine = true;
        }

        $seenLines[$signature] = true;
    }

    $add(
        'duplicate',
        'DUPLICATE_CLAIM',
        'Potential Duplicate Services',
        !$duplicate && !$repeatedLine,
        10,
        true,
        'Similar services exist in this or another claim.',
        'Review possible duplicate billing before submission.'
    );

    // =========================================
    // 7. PATIENT ACCOUNT 360 INTELLIGENCE
    // =========================================

    /*
     * Payer-specific validation:
     *
     * Prior Authorization
     * Authorization Expiration
     * Approved Procedure Units
     * Referral Requirements
     * Referral Validity
     * Insurance Card Verification
     * Medical Records Verification
     *
     * These rules generate blocking errors
     * without changing the original 100-point
     * readiness scoring system.
     */

    crValidateRequirements(
        $claim,
        $lines,
        $add
    );

    // =========================================
    // CALCULATE CLAIM READINESS SCORE
    // =========================================

    $score = array_sum(
        array_column(
            $rules,
            'earned_points'
        )
    );

    $blocking = array_sum(
        array_column(
            $rules,
            'is_blocking'
        )
    );

    $passed = count(
        array_filter(
            $rules,
            fn($r) => $r['result'] === 'passed'
        )
    );

    $failed = count($rules) - $passed;

    $warnings = count(
        array_filter(
            $rules,
            fn($r) => $r['severity'] === 'warning'
        )
    );

    // =========================================
    // UPDATED INTELLIGENT RISK CLASSIFICATION
    // =========================================

    $risk = match (true) {

        $score < 50 => 'critical',

        $blocking > 0 => 'high',

        $score >= 90 => 'low',

        $score >= 70 => 'moderate',

        default => 'high'
    };

    // =========================================
    // DETERMINE CLAIM STATUS
    // =========================================

    $status =
        $blocking === 0 && $score >= 90
            ? 'ready'
            : 'needs_review';

    // =========================================
    // SAVE SCRUBBING SESSION
    // =========================================

    claimQuery("
        INSERT INTO claim_scrub_runs (
            organization_id,
            claim_id,
            readiness_score,
            risk_level,
            total_rules,
            passed_rules,
            failed_rules,
            warning_count,
            blocking_errors,
            scrubbed_by
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ", [
        $org,
        $id,
        $score,
        $risk,
        count($rules),
        $passed,
        $failed,
        $warnings,
        $blocking,
        $user['id']
    ]);

    $runId = (int)$pdo->lastInsertId();

    // =========================================
    // SAVE INDIVIDUAL VALIDATION RESULTS
    // =========================================

    foreach ($rules as $rule) {

        claimQuery("
            INSERT INTO claim_scrub_results (
                organization_id,
                claim_id,
                scrub_run_id,
                category,
                rule_code,
                rule_name,
                severity,
                result,
                is_blocking,
                max_points,
                earned_points,
                message,
                recommendation
            )
            VALUES (
                ?, ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?, ?
            )
        ", [
            $org,
            $id,
            $runId,
            $rule['category'],
            $rule['rule_code'],
            $rule['rule_name'],
            $rule['severity'],
            $rule['result'],
            $rule['is_blocking'],
            $rule['max_points'],
            $rule['earned_points'],
            $rule['message'],
            $rule['recommendation']
        ]);
    }

    // =========================================
    // UPDATE CLAIM MASTER RECORD
    // =========================================

    claimQuery("
        UPDATE claims

        SET readiness_score = ?,
            risk_level = ?,
            status = ?,
            scrubbed_at = UTC_TIMESTAMP()

        WHERE organization_id = ?
          AND id = ?
    ", [
        $score,
        $risk,
        $status,
        $org,
        $id
    ]);

    // =========================================
    // RECORD CLAIM LIFECYCLE HISTORY
    // =========================================

    claimHistory(
        $id,
        $claim['status'],
        $status,
        'claim_scrubbed',
        "Readiness score: $score/100. Blocking errors: $blocking."
    );

    // =========================================
    // RETURN VALIDATION SUMMARY
    // =========================================

    return [
        'run_id' => $runId,
        'score' => $score,
        'risk' => $risk,
        'blocking' => $blocking,
        'status' => $status
    ];
}