<?php

declare(strict_types=1);

require_once __DIR__ . '/environment.php';
date_default_timezone_set('UTC');

// =========================================
// MEDX SOFT - SECURE SESSION CONFIGURATION
// =========================================

if (session_status() === PHP_SESSION_NONE) {

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');

    session_name('MEDX_RCM_SESSION');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => BASE_URL,
        'secure' => medxHttps(),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

// =========================================
// SECURITY HEADERS
// =========================================

header('Cache-Control: no-store');

header('X-Content-Type-Options: nosniff');

// Allow internal MEDX SOFT iframe integration.
// External website framing remains restricted.

header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: frame-ancestors 'self'");

header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

// =========================================
// SESSION TIMEOUT - 30 MINUTES
// =========================================

if (
    isset($_SESSION['user_id']) &&
    time() - ($_SESSION['last_activity'] ?? 0) > 1800
) {

    $_SESSION = [];

    session_regenerate_id(true);

    header(
        'Location: ' . BASE_URL . 'auth/login.php?expired=1'
    );

    exit;
}

if (isset($_SESSION['user_id'])) {

    $_SESSION['last_activity'] = time();
}

// =========================================
// CSRF SECURITY TOKEN
// =========================================

if (empty($_SESSION['csrf_token'])) {

    $_SESSION['csrf_token'] =
        bin2hex(random_bytes(32));
}
