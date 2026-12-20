<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/../config/database.php';

$fullName = 'MEDX Administrator';
$email = 'admin@medxsoft.test';

$password = bin2hex(random_bytes(12));

try {

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT id
        FROM organizations
        WHERE organization_name = ?
          AND status = 'active'
        ORDER BY id
        LIMIT 1
    ");

    $stmt->execute([
        'MEDX SOFT Demo Billing'
    ]);

    $organizationId = $stmt->fetchColumn();

    $roleId = $pdo->query("
        SELECT id FROM roles
        WHERE role_slug = 'admin'
        LIMIT 1
    ")->fetchColumn();

    if (!$organizationId || !$roleId) {
        throw new RuntimeException(
            'Organization or role not found.'
        );
    }

    $stmt = $pdo->prepare("
        SELECT id FROM users WHERE email = ?
    ");

    $stmt->execute([$email]);

    if ($stmt->fetchColumn()) {
        throw new RuntimeException(
            'Administrator already exists.'
        );
    }

    $stmt = $pdo->prepare("
        INSERT INTO users
        (full_name, email, password, status)
        VALUES (?, ?, ?, 'active')
    ");

    $stmt->execute([
        $fullName,
        $email,
        password_hash(
            $password,
            PASSWORD_DEFAULT
        )
    ]);

    $userId = $pdo->lastInsertId();

    $stmt = $pdo->prepare("
        INSERT INTO organization_members
        (organization_id, user_id, status)
        VALUES (?, ?, 'active')
    ");

    $stmt->execute([
        $organizationId,
        $userId
    ]);

    $stmt = $pdo->prepare("
        INSERT INTO user_roles
        (organization_id, user_id, role_id)
        VALUES (?, ?, ?)
    ");

    $stmt->execute([
        $organizationId,
        $userId,
        $roleId
    ]);

    $pdo->commit();

    echo PHP_EOL;
    echo "Administrator created successfully!";
    echo PHP_EOL;
    echo "Email: " . $email . PHP_EOL;
    echo "Password: " . $password . PHP_EOL;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    echo "Error: " . $e->getMessage();
    echo PHP_EOL;

    exit(1);
}