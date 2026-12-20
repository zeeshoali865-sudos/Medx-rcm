<?php

require_once __DIR__ . '/../config/auth.php';

if (
    $_SERVER['REQUEST_METHOD'] !== 'POST' ||
    !verifyCsrf($_POST['csrf_token'] ?? null)
) {
    http_response_code(403);
    exit('Invalid request.');
}

$_SESSION = [];

$params = session_get_cookie_params();

setcookie(session_name(), '', [
    'expires' => time() - 3600,
    'path' => $params['path'],
    'domain' => $params['domain'],
    'secure' => $params['secure'],
    'httponly' => $params['httponly'],
    'samesite' => 'Lax'
]);

session_destroy();

header('Location: ' . BASE_URL . 'auth/login.php');
exit;