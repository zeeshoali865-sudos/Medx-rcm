<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/patient-functions.php';

requirePermission('patients.manage');

$user = requireLogin();

$pageTitle = 'Register Patient';

$values = patientDefaults();
$errors = [];
$duplicate = null;
$isEdit = false;

$practices = patientPractices();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Invalid request.');
    }

    [$values, $errors] = validatePatient($_POST);

    if (!$errors) {

        try {

            $pdo->beginTransaction();

            // Serialize registrations within a practice.

            $stmt = $pdo->prepare("
                SELECT id
                FROM practices
                WHERE id = ?
                  AND organization_id = ?
                  AND status = 'active'
                FOR UPDATE
            ");

            $stmt->execute([
                $values['practice_id'],
                $user['organization_id']
            ]);

            if (
                !$stmt->fetchColumn() ||
                !canAccessPractice(
                    (int) $values['practice_id']
                )
            ) {
                throw new RuntimeException(
                    'Practice unavailable.'
                );
            }

            $duplicate = findDuplicatePatient($values);

            if (
                $duplicate &&
                ($_POST['confirm_duplicate'] ?? '') !== '1'
            ) {

                $pdo->rollBack();

                $errors[] =
                    'Potential duplicate patient detected. ' .
                    'Review before continuing.';

            } else {

                $data = $values;

                foreach ($data as $key => $value) {

                    if ($value === '') {
                        $data[$key] = null;
                    }
                }

                $data['organization_id'] =
                    $user['organization_id'];

                $data['patient_number'] =
                    generatePatientNumber();

                $data['country'] = 'US';

                $columns = array_keys($data);

                $placeholders = implode(
                    ',',
                    array_fill(
                        0,
                        count($columns),
                        '?'
                    )
                );

                $sql = "INSERT INTO patients (`" .
                    implode('`,`', $columns) .
                    "`) VALUES ($placeholders)";

                $stmt = $pdo->prepare($sql);

                $stmt->execute(array_values($data));

                $patientId = (int) $pdo->lastInsertId();

                logPatientActivity(
                    'patient_created',
                    $patientId
                );

                $pdo->commit();

                $_SESSION['patient_success'] =
                    'Patient registered successfully.';

                header(
                    'Location: view.php?id=' . $patientId
                );

                exit;
            }

        } catch (Throwable $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($exception->getMessage());

            $errors[] =
                'Unable to register patient.';
        }
    }
}

require __DIR__ . '/../../includes/patient-form.php';