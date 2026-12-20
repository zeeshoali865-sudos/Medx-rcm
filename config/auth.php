<?php

declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/provider-account-auth.php';



function e($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function verifyCsrf($token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals(
            $_SESSION['csrf_token'],
            $token
        );
}

function currentUser(): ?array
{
    global $pdo;

    if (
        empty($_SESSION['user_id']) ||
        empty($_SESSION['organization_id'])
    ) {
        return null;
    }

    $stmt = $pdo->prepare("
        SELECT
            u.id,
            u.full_name,
            u.email,
            o.id AS organization_id,
            o.organization_name
        FROM users u
        INNER JOIN organization_members om
            ON om.user_id = u.id
        INNER JOIN organizations o
            ON o.id = om.organization_id
        WHERE u.id = ?
          AND o.id = ?
          AND u.status = 'active'
          AND om.status = 'active'
          AND o.status = 'active'
        LIMIT 1
    ");

    $stmt->execute([
        $_SESSION['user_id'],
        $_SESSION['organization_id']
    ]);

    $user = $stmt->fetch() ?: null;
    if(!$user)return null;
    $link=providerAccountState((int)$user['id'],(int)$user['organization_id']);
    if($link){
        if(!$link['valid']||(int)($_SESSION['provider_auth_version']??0)!==(int)$link['auth_version'])return null;
        $user['provider_account']=$link;
    }
    return $user;
}

function requireLogin(): array
{
    $user = currentUser();

    if (!$user) {

        $_SESSION = [];
        session_regenerate_id(true);

        header(
            'Location: ' . BASE_URL . 'auth/login.php'
        );

        exit;
    }

    $script=str_replace('\\','/',(string)($_SERVER['SCRIPT_NAME']??''));
    if(!empty($user['provider_account']['must_change'])&&!str_ends_with($script,'/auth/provider-password.php')){
        header('Location: '.BASE_URL.'auth/provider-password.php');exit;
    }
    if(!isset($user['provider_account'])&&providerRequiresLink((int)$user['id'],(int)$user['organization_id'])&&!str_ends_with($script,'/auth/provider-unlinked.php')){
        header('Location: '.BASE_URL.'auth/provider-unlinked.php');exit;
    }
    if(isset($user['provider_account'])&&!providerRouteAllowed($script,BASE_URL)){
        if(($_SERVER['REQUEST_METHOD']??'GET')==='GET'){header('Location: '.BASE_URL.'dashboards/provider.php');exit;}
        http_response_code(403);exit('This route is not available to clinical provider accounts.');
    }
    return $user;
}

function getUserRoles(): array
{
    global $pdo;

    if (!currentUser()) {
        return [];
    }

    $stmt = $pdo->prepare("
        SELECT r.role_slug, r.role_name
        FROM user_roles ur
        INNER JOIN roles r ON r.id = ur.role_id
        WHERE ur.user_id = ?
          AND ur.organization_id = ?
        ORDER BY r.id
    ");

    $stmt->execute([
        $_SESSION['user_id'],
        $_SESSION['organization_id']
    ]);

    return $stmt->fetchAll();
}

function hasPermission(string $permission): bool
{
    global $pdo;

    $actor=currentUser();
    if (!$actor) return false;
    if(isset($actor['provider_account'])&&(!providerPermissionAllowed($permission)||!providerRouteAllowed((string)($_SERVER['SCRIPT_NAME']??''),BASE_URL)))return false;

    $stmt = $pdo->prepare("
        SELECT 1
        FROM user_roles ur
        INNER JOIN role_permissions rp
            ON rp.role_id = ur.role_id
        INNER JOIN permissions p
            ON p.id = rp.permission_id
        WHERE ur.user_id = ?
          AND ur.organization_id = ?
          AND p.permission_slug = ?
        LIMIT 1
    ");

    $stmt->execute([
        $_SESSION['user_id'],
        $_SESSION['organization_id'],
        $permission
    ]);

    return (bool) $stmt->fetchColumn();
}

function requirePermission(string $permission): void
{
    requireLogin();

    if (!hasPermission($permission)) {
        http_response_code(403);
        exit('Access denied.');
    }
}

function canAccessPractice(int $practiceId): bool
{
    global $pdo;

    $actor=currentUser();
    if(!$actor)return false;
    if(isset($actor['provider_account'])&&(int)$actor['provider_account']['practice_id']!==$practiceId)return false;

    $stmt = $pdo->prepare("
        SELECT 1
        FROM practices p
        WHERE p.id = ?
          AND p.organization_id = ?
          AND p.status = 'active'
          AND (
              EXISTS (
                  SELECT 1
                  FROM practice_assignments pa
                  WHERE pa.practice_id = p.id
                    AND pa.organization_id =
                        p.organization_id
                    AND pa.user_id = ?
              )
              OR EXISTS (
                  SELECT 1
                  FROM user_roles ur
                  INNER JOIN roles r
                      ON r.id = ur.role_id
                  WHERE ur.organization_id =
                        p.organization_id
                    AND ur.user_id = ?
                    AND r.role_slug = 'admin'
              )
          )
        LIMIT 1
    ");

    $stmt->execute([
        $practiceId,
        $_SESSION['organization_id'],
        $_SESSION['user_id'],
        $_SESSION['user_id']
    ]);

    return (bool) $stmt->fetchColumn();
}