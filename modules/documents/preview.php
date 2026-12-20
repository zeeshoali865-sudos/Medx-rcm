<?php

declare(strict_types=1);

require_once __DIR__
    . '/../../config/document-functions.php';

docServe(
    (int) ($_GET['id'] ?? 0),
    false
);