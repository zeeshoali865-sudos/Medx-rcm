<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/patient-functions.php';

requirePermission('patients.manage');

$user = requireLogin();

$id = filter_var(
    $_GET['id'] ?? '',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

$patient = $id ? getPatient((int) $id) : null;

if (!$patient) {
    http_response_code(404);
    exit('Patient not found.');
}

$pageTitle = 'Edit Patient';

$isEdit = true;
$errors = [];
$duplicate = null;

$practices = patientPractices();

$values = array_intersect_key(
    $patient,
    patientDefaults()
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Invalid request.');
    }

    // Prevent changing a patient's practice
    // after registration.

    $input = $_POST;

    $input['practice_id'] =
        (string) $patient['practice_id'];

    [$values, $errors] = validatePatient($input);

    if (!$errors) {

        try {

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT id
                FROM practices
                WHERE id = ?
                  AND organization_id = ?
                  AND status = 'active'
                FOR UPDATE
            ");

            $stmt->execute([
                $patient['practice_id'],
                $user['organization_id']
            ]);

            if (
                !$stmt->fetchColumn() ||
                !canAccessPractice(
                    (int) $patient['practice_id']
                )
            ) {
                throw new RuntimeException(
                    'Practice unavailable.'
                );
            }

            $duplicate = findDuplicatePatient(
                $values,
                (int) $id
            );

            if (
                $duplicate &&
                ($_POST['confirm_duplicate'] ?? '') !== '1'
            ) {

                $pdo->rollBack();

                $errors[] =
                    'Potential duplicate patient detected.';

            } else {

                $data = $values;

                unset($data['practice_id']);

                $sets = [];

                foreach ($data as $key => $value) {

                    $sets[] = "`$key` = ?";

                    if ($value === '') {
                        $data[$key] = null;
                    }
                }

                [$scope, $params] = patientScope();

                $stmt = $pdo->prepare("
                    UPDATE patients p
                    SET " . implode(', ', $sets) . "
                    WHERE $scope
                      AND p.id = ?
                ");

                $stmt->execute(
                    array_merge(
                        array_values($data),
                        $params,
                        [$id]
                    )
                );

                logPatientActivity(
                    'patient_updated',
                    (int) $id
                );

                $pdo->commit();

                $_SESSION['patient_success'] =
                    'Patient updated successfully.';

                header('Location: view.php?id=' . $id);

                exit;
            }

        } catch (Throwable $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($exception->getMessage());

            $errors[] =
                'Unable to update patient.';
        }
    }
}

require __DIR__ . '/../../includes/patient-form.php';