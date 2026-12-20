<?php

declare(strict_types=1);

require_once __DIR__
    . '/../../config/patient-account-functions.php';

requirePermission('authorizations.manage');
requirePermission('authorizations.view');

$patientId = (int) ($_GET['patient_id'] ?? 0);

paPatient($patientId);

header(
    'Location: ' . BASE_URL
    . 'modules/authorizations/index.php?patient_id='
    . $patientId
);

exit;