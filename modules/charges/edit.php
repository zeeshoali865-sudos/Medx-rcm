<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/charge-functions.php';

requirePermission('charges.manage');

$isEdit = true;

$chargeId = filter_var(
    $_GET['id'] ?? 0,
    FILTER_VALIDATE_INT
) ?: 0;

require __DIR__ . '/../../includes/charge-form.php';