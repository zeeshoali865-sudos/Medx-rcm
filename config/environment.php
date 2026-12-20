<?php

declare(strict_types=1);

// ==========================================
// MEDX RCM - ENVIRONMENT CONFIGURATION
// ==========================================

function medxLocalRequest(): bool
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');

    return in_array($ip, ['127.0.0.1', '::1'], true)
        && preg_match(
            '/^(localhost|127\.0\.0\.1|\[::1\])(?::[0-9]{1,5})?$/iD',
            $host
        ) === 1;
}

// ==========================================
// APPLICATION BASE URL
// ==========================================

$medxBase = getenv('MEDX_BASE_URL');

if ($medxBase === false || $medxBase === '') {
    $medxBase = medxLocalRequest()
        ? '/medx-rcm/'
        : '/';
}

if (!preg_match('~^/(?:[A-Za-z0-9_-]+/)*$~D', $medxBase)) {
    http_response_code(500);
    exit('Invalid application base path.');
}

define('BASE_URL', $medxBase);

// ==========================================
// TRUSTED REVERSE PROXY
// ==========================================

function medxTrustedProxy(): bool
{
    $remoteIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

    if (!filter_var($remoteIp, FILTER_VALIDATE_IP)) {
        return false;
    }

    $trustedIps = [];

    $configuredIps = trim(
        (string) getenv('MEDX_TRUSTED_PROXY_IPS')
    );

    if ($configuredIps !== '') {

        $trustedIps = array_map(
            'trim',
            explode(',', $configuredIps)
        );

    } else {

        $proxyHost = trim(
            (string) getenv('MEDX_TRUSTED_PROXY_HOST')
        );

        if ($proxyHost !== '') {
            $resolved = @gethostbynamel($proxyHost);

            if (is_array($resolved)) {
                $trustedIps = $resolved;
            }
        }
    }

    foreach ($trustedIps as $ip) {

        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            continue;
        }

        if (inet_pton($ip) === inet_pton($remoteIp)) {
            return true;
        }
    }

    return false;
}

// ==========================================
// HTTPS DETECTION
// ==========================================

function medxHttps(): bool
{
    $https = strtolower(
        (string) ($_SERVER['HTTPS'] ?? '')
    );

    if (in_array($https, ['on', '1'], true)) {
        return true;
    }

    // Only accept headers from the trusted proxy.

    if (!medxLocalRequest() && medxTrustedProxy()) {

        $forwardedProto = strtolower(
            trim(
                (string) (
                    $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''
                )
            )
        );

        if ($forwardedProto === 'https') {
            return true;
        }
    }

    return false;
}

// ==========================================
// PUBLIC DOMAIN VALIDATION
// ==========================================

function medxPublicHostMatches(): bool
{
    $configured = strtolower(
        trim((string) getenv('MEDX_PUBLIC_HOST'))
    );

    if (
        $configured === '' ||
        !preg_match(
            '/^[a-z0-9](?:[a-z0-9.-]{0,251}[a-z0-9])?$/D',
            $configured
        )
    ) {
        return false;
    }

    $host = strtolower(
        trim((string) ($_SERVER['HTTP_HOST'] ?? ''))
    );

    return hash_equals($configured, $host)
        || hash_equals($configured . ':443', $host);
}

// ==========================================
// PATIENT PORTAL REMOTE ACCESS
// ==========================================

function medxPortalRemoteEnabled(): bool
{
    return getenv('MEDX_PORTAL_REMOTE') === '1';
}

// ==========================================
// REMOTE ACCESS SECURITY
// ==========================================

if (PHP_SAPI !== 'cli' && !medxLocalRequest()) {

    if (!medxPublicHostMatches()) {
        http_response_code(403);
        exit('Remote access denied: public host mismatch.');
    }

    if (!medxHttps()) {
        http_response_code(403);
        exit('Remote access denied: HTTPS or trusted proxy configuration required.');
    }

    header('Strict-Transport-Security: max-age=86400');
}