<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/insurance-functions.php';

requirePermission('insurance.manage');

$isEdit = false;

require __DIR__ .
    '/../../includes/insurance-form.php';