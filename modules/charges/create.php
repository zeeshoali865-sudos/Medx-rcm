<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/charge-functions.php';

requirePermission('charges.manage');

$isEdit = false;
$chargeId = 0;

require __DIR__ . '/../../includes/charge-form.php';