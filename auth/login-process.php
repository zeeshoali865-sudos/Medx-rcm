<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

function loginError(string $message): void
{
    $_SESSION['login_error'] = $message;

    header('Location: ' . BASE_URL . 'auth/login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
    loginError('Invalid request. Please try again.');
}

if (
    !is_string($_POST['email'] ?? null) ||
    !is_string($_POST['password'] ?? null)
) {
    loginError('Invalid credentials.');
}

$email = strtolower(trim($_POST['email']));
$password = $_POST['password'];

$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

if (
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    strlen($email) > 191 ||
    strlen($password) > 72 ||
    $password === ''
) {
    loginError('Invalid email or password.');
}

try {

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM login_attempts
        WHERE email = ?
          AND attempted_at >=
              UTC_TIMESTAMP() - INTERVAL 15 MINUTE
    ");

    $stmt->execute([$email]);

    $emailAttempts = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM login_attempts
        WHERE ip_address = ?
          AND attempted_at >=
              UTC_TIMESTAMP() - INTERVAL 15 MINUTE
    ");

    $stmt->execute([$ip]);

    $ipAttempts = (int) $stmt->fetchColumn();

    if ($emailAttempts >= 5 || $ipAttempts >= 30) {
        loginError(
            'Too many attempts. Try again in 15 minutes.'
        );
    }

    $stmt = $pdo->prepare("
        SELECT id, full_name, email, password, status
        FROM users
        WHERE email = ?
        LIMIT 1
    ");

    $stmt->execute([$email]);

    $user = $stmt->fetch();

    $dummyHash =
        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';

    $validPassword = password_verify(
        $password,
        $user['password'] ?? $dummyHash
    );

    if (
        !$user ||
        !$validPassword ||
        $user['status'] !== 'active'
    ) {

        $stmt = $pdo->prepare("
            INSERT INTO login_attempts
            (email, ip_address)
            VALUES (?, ?)
        ");

        $stmt->execute([$email, $ip]);

        loginError('Invalid email or password.');
    }

    $stmt = $pdo->prepare("
        SELECT DISTINCT o.id
        FROM organizations o
        INNER JOIN organization_members om
            ON om.organization_id = o.id
        INNER JOIN user_roles ur
            ON ur.organization_id = o.id
            AND ur.user_id = om.user_id
        WHERE om.user_id = ?
          AND om.status = 'active'
          AND o.status = 'active'
        ORDER BY o.id
        LIMIT 2
    ");

    $stmt->execute([$user['id']]);

    $organizations = $stmt->fetchAll();

    if (count($organizations) !== 1) {
        loginError(
            'Workspace access requires administrator review.'
        );
    }

    $organizationId = $organizations[0]['id'];

    $pdo->beginTransaction();
    // Protect credential verification against a concurrent administrator reset.
    $stmt=$pdo->prepare("SELECT password,status FROM users WHERE id=? FOR UPDATE");
    $stmt->execute([$user['id']]);$lockedUser=$stmt->fetch();
    if(!$lockedUser||$lockedUser['status']!=='active'||!password_verify($password,$lockedUser['password'])){
        $pdo->rollBack();loginError('Invalid email or password.');
    }
    $providerLink=providerAccountState((int)$user['id'],(int)$organizationId);
    if($providerLink&&!$providerLink['valid']){$pdo->rollBack();loginError('Provider access requires administrator review.');}

    $stmt = $pdo->prepare("
        UPDATE users
        SET last_login = UTC_TIMESTAMP()
        WHERE id = ?
    ");

    $stmt->execute([$user['id']]);

    $stmt = $pdo->prepare("
        DELETE FROM login_attempts
        WHERE email = ?
    ");

    $stmt->execute([$email]);

    $stmt = $pdo->prepare("
        INSERT INTO activity_logs
        (
            organization_id,
            user_id,
            action,
            module,
            description,
            ip_address
        )
        VALUES (?, ?, 'login_success',
                'authentication', ?, ?)
    ");

    $stmt->execute([
        $organizationId,
        $user['id'],
        'Employee signed into workspace.',
        $ip
    ]);

    $pdo->commit();

    $_SESSION = [];

    session_regenerate_id(true);

    $_SESSION['user_id'] = (int) $user['id'];

    $_SESSION['organization_id'] =
        (int) $organizationId;

    if($providerLink)$_SESSION['provider_auth_version']=(int)$providerLink['auth_version'];
    $_SESSION['last_activity'] = time();

    $_SESSION['csrf_token'] =
        bin2hex(random_bytes(32));

    header('Location: ' . BASE_URL . 'dashboards/');
    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    loginError(
        'Unable to sign in. Please try again.'
    );
}