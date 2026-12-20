<?php

require_once __DIR__ .
    '/../../config/employee-functions.php';

$isEdit = true;

$employeeId = (int)($_GET['id'] ?? 0);

if ($employeeId < 1) {

    http_response_code(404);

    exit('Employee not found.');
}

require __DIR__ .
    '/../../includes/employee-form.php';