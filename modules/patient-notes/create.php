<?php

declare(strict_types=1);

require_once __DIR__
    . '/../../config/patient-note-functions.php';

requirePermission('patient_notes.manage');
requirePermission('patient_notes.view');

$patientId = (int) ($_GET['patient_id'] ?? 0);

paPatient($patientId);

header(
    'Location: ' . BASE_URL
    . 'modules/patient-notes/index.php?patient_id='
    . $patientId
);

exit;