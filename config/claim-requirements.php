<?php

declare(strict_types=1);

/*
 * MEDX SOFT
 * Intelligent Claim Requirements Engine
 * Test Mode
 */

function crValidateRequirements(
    array $claim,
    array $lines,
    callable $add
): void {

    $org = (int) $claim['organization_id'];
    $practice = (int) $claim['practice_id'];
    $patient = (int) $claim['patient_id'];
    $insurance = (int) $claim['insurance_id'];
    $claimId = (int) $claim['id'];
    $serviceDate = $claim['service_date'];

    if ($insurance <= 0) {
        return;
    }

    $payerId = claimQuery(
        "SELECT payer_id
         FROM patient_insurances
         WHERE organization_id = ?
         AND practice_id = ?
         AND patient_id = ?
         AND id = ?",
        [$org, $practice, $patient, $insurance]
    )->fetchColumn();

    if (!$payerId) {
        return;
    }

    /*
     * Combine units for identical procedures.
     */

    $procedures = [];

    foreach ($lines as $line) {

        $codeId = (int) $line['procedure_code_id'];

        if (!isset($procedures[$codeId])) {

            $procedures[$codeId] = [
                'code' => $line['code_snapshot'],
                'units' => 0
            ];
        }

        $procedures[$codeId]['units'] +=
            (float) $line['units'];
    }

    foreach ($procedures as $codeId => $procedure) {

        $code = $procedure['code'];
        $units = $procedure['units'];

        /*
         * Find applicable payer requirements.
         */

        $requirement = claimQuery(
            "SELECT *
             FROM payer_requirements
             WHERE organization_id = ?
             AND payer_id = ?
             AND procedure_code_id = ?
             AND status = 'active'
             AND effective_date <= ?
             AND (
                 expiration_date IS NULL
                 OR expiration_date >= ?
             )
             ORDER BY effective_date DESC, id DESC
             LIMIT 1",
            [
                $org,
                $payerId,
                $codeId,
                $serviceDate,
                $serviceDate
            ]
        )->fetch();

        if (!$requirement) {
            continue;
        }

        /*
         * RULE 1: Prior Authorization
         */

        if ((int) $requirement['authorization_required'] === 1) {

            $authorization = claimQuery(
                "SELECT
                    a.id,
                    a.authorization_number,
                    a.expiration_date,
                    s.id AS service_id,

                    s.approved_units - COALESCE((
                        SELECT SUM(u.used_units)
                        FROM authorization_usage u
                        WHERE u.organization_id =
                            s.organization_id
                        AND u.practice_id = s.practice_id
                        AND u.patient_id = s.patient_id
                        AND u.authorization_id =
                            s.authorization_id
                        AND u.authorization_service_id = s.id
                        AND u.claim_id <> ?
                        AND u.status IN (
                            'reserved',
                            'consumed'
                        )
                    ), 0) AS remaining_units

                 FROM patient_authorizations a

                 INNER JOIN authorization_services s
                    ON s.authorization_id = a.id
                    AND s.organization_id = a.organization_id
                    AND s.practice_id = a.practice_id
                    AND s.patient_id = a.patient_id

                 WHERE a.organization_id = ?
                 AND a.practice_id = ?
                 AND a.patient_id = ?
                 AND a.insurance_id = ?
                 AND s.procedure_code_id = ?

                 AND (
                     a.provider_id IS NULL
                     OR a.provider_id = ?
                 )

                 AND a.status IN (
                     'approved',
                     'partially_approved'
                 )

                 AND a.authorization_number IS NOT NULL
                 AND a.authorization_number <> ''
                 AND a.effective_date <= ?
                 AND a.expiration_date >= ?

                 HAVING remaining_units >= ?

                 ORDER BY a.expiration_date ASC
                 LIMIT 1",
                [
                    $claimId,
                    $org,
                    $practice,
                    $patient,
                    $insurance,
                    $codeId,
                    $claim['provider_id'],
                    $serviceDate,
                    $serviceDate,
                    $units
                ]
            )->fetch();

            $add(
                'insurance',
                'AUTH_' . $codeId,
                'Prior Authorization - ' . $code,
                (bool) $authorization,
                0,
                true,
                'Missing, expired or insufficient authorization.',
                'Review authorization validity, procedure mapping and approved units.'
            );

            /*
             * Authorization expiration warning.
             */

            if ($authorization) {

                $days = (
                    new DateTimeImmutable($serviceDate)
                )->diff(
                    new DateTimeImmutable(
                        $authorization['expiration_date']
                    )
                )->days;

                $add(
                    'insurance',
                    'AUTH_EXP_' . $codeId,
                    'Authorization Validity - ' . $code,
                    $days > 7,
                    0,
                    false,
                    'Authorization expires within seven days of service.',
                    'Review authorization before scheduling additional services.'
                );
            }
        }

        /*
         * RULE 2: Referral Validation
         */

        if ((int) $requirement['referral_required'] === 1) {

            $referral = claimQuery(
                "SELECT r.id
                 FROM patient_referrals r

                 WHERE r.organization_id = ?
                 AND r.practice_id = ?
                 AND r.patient_id = ?
                 AND r.insurance_id = ?
                 AND r.status = 'active'
                 AND r.effective_date <= ?
                 AND r.expiration_date >= ?

                 AND (
                     r.receiving_provider_id = ?
                     OR (
                         r.receiving_provider_id IS NULL
                         AND r.receiving_npi = (
                             SELECT npi
                             FROM providers
                             WHERE organization_id = ?
                             AND practice_id = ?
                             AND id = ?
                         )
                     )
                 )

                 AND (
                     r.authorized_visits IS NULL
                     OR r.authorized_visits > COALESCE((
                         SELECT SUM(u.used_visits)
                         FROM referral_usage u
                         WHERE u.organization_id =
                             r.organization_id
                         AND u.practice_id = r.practice_id
                         AND u.patient_id = r.patient_id
                         AND u.referral_id = r.id
                         AND u.claim_id <> ?
                         AND u.status IN (
                             'reserved',
                             'consumed'
                         )
                     ), 0)
                 )

                 LIMIT 1",
                [
                    $org,
                    $practice,
                    $patient,
                    $insurance,
                    $serviceDate,
                    $serviceDate,
                    $claim['provider_id'],
                    $org,
                    $practice,
                    $claim['provider_id'],
                    $claimId
                ]
            )->fetchColumn();

            $add(
                'insurance',
                'REF_' . $codeId,
                'Referral Requirement - ' . $code,
                (bool) $referral,
                0,
                true,
                'Required valid referral is missing.',
                'Review referral insurance, provider, dates and available visits.'
            );
        }

        /*
         * RULE 3: Insurance Card Validation
         */

        if ((int) $requirement['insurance_card_required'] === 1) {

            $cards = claimQuery(
                "SELECT COUNT(DISTINCT d.card_side)

                 FROM patient_documents d

                 INNER JOIN document_categories c
                    ON c.id = d.category_id

                 WHERE d.organization_id = ?
                 AND d.practice_id = ?
                 AND d.patient_id = ?
                 AND d.insurance_id = ?
                 AND c.category_slug = 'insurance_card'
                 AND d.status = 'active'
                 AND d.verification_status = 'verified'
                 AND d.card_side IN ('front', 'back')

                 AND EXISTS (
                     SELECT 1
                     FROM patient_document_versions v
                     WHERE v.organization_id = d.organization_id
                     AND v.practice_id = d.practice_id
                     AND v.patient_id = d.patient_id
                     AND v.document_id = d.id
                 )",
                [
                    $org,
                    $practice,
                    $patient,
                    $insurance
                ]
            )->fetchColumn();

            $add(
                'insurance',
                'CARD_' . $codeId,
                'Insurance Card Verification - ' . $code,
                (int) $cards === 2,
                0,
                true,
                'Verified front or back insurance card is missing.',
                'Upload and verify both insurance card sides.'
            );
        }

        /*
         * RULE 4: Medical Records Validation
         */

        if ((int) $requirement['medical_records_required'] === 1) {

            $records = claimQuery(
                "SELECT COUNT(*)

                 FROM patient_documents d

                 INNER JOIN document_categories c
                    ON c.id = d.category_id

                 WHERE d.organization_id = ?
                 AND d.practice_id = ?
                 AND d.patient_id = ?
                 AND d.status = 'active'
                 AND d.verification_status = 'verified'
                 AND d.document_date = ?

                 AND c.category_slug IN (
                     'medical_records',
                     'office_notes',
                     'progress_notes',
                     'lab_reports',
                     'radiology',
                     'operative_reports',
                     'discharge_summary'
                 )

                 AND EXISTS (
                     SELECT 1
                     FROM patient_document_versions v
                     WHERE v.organization_id = d.organization_id
                     AND v.practice_id = d.practice_id
                     AND v.patient_id = d.patient_id
                     AND v.document_id = d.id
                 )",
                [
                    $org,
                    $practice,
                    $patient,
                    $serviceDate
                ]
            )->fetchColumn();

            $add(
                'insurance',
                'DOC_' . $codeId,
                'Medical Records Requirement - ' . $code,
                (int) $records > 0,
                0,
                true,
                'Verified medical records for the service date are missing.',
                'Upload and verify supporting medical records.'
            );
        }
    }
}