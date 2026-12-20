<?php

declare(strict_types=1);

require_once __DIR__
    . '/../../config/referral-functions.php';

requirePermission('referrals.manage');
requirePermission('referrals.view');

$patientId = (int) ($_GET['patient_id'] ?? 0);

paPatient($patientId);

header(
    'Location: ' . BASE_URL
    . 'modules/referrals/index.php?patient_id='
    . $patientId
);

exit;