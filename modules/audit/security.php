<?php

require_once __DIR__ .
    '/../../config/security-functions.php';

requirePermission('audit.view');

$loginActor = requireLogin();

$loginStats = securityStats();

$loginRecords = securityQuery("
    SELECT
        la.email,
        la.ip_address,
        la.attempted_at,
        u.full_name
    FROM login_attempts la
    JOIN users u ON u.email = la.email
    JOIN organization_members om
        ON om.user_id = u.id
    WHERE om.organization_id = ?
    ORDER BY la.attempted_at DESC
    LIMIT 200
", [
    $loginActor['organization_id']
])->fetchAll();

$pageTitle = 'Login Security';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/security.css">

<div class="sec-hero">

    <div>
        <span class="sec-eyebrow">
            ACCESS SECURITY
        </span>

        <h1>Login Security Monitoring</h1>

        <p>
            Review recorded authentication failures
            associated with organization employees.
        </p>
    </div>

    <a href="index.php" class="secondary-btn">
        Back to Audit Center
    </a>

</div>

<div class="sec-stats">

    <article class="sec-stat">

        <i data-lucide="shield-alert"></i>

        <span>Recorded Failed Attempts — 24 Hours</span>

        <h2><?= $loginStats['attempts'] ?></h2>

    </article>

    <article class="sec-stat">

        <i data-lucide="users"></i>

        <span>Active Employees</span>

        <h2><?= $loginStats['employees'] ?></h2>

    </article>

    <article class="sec-stat">

        <i data-lucide="lock-keyhole"></i>

        <span>Configured Login Limit</span>

        <h2>5 / 15m</h2>

    </article>

</div>

<section class="sec-panel">

    <h2>Configured Security Controls</h2>

    <div class="sec-control-grid">

        <?php foreach ([
            'Password Hashing',
            'Login Rate Limiting',
            'CSRF Protection',
            'Session Timeout',
            'Role-Based Authorization',
            'Organization Isolation',
            'Practice Access Control',
            'Account Suspension'
        ] as $loginControl): ?>

            <div class="sec-control">

                <i data-lucide="shield-check"></i>

                <strong><?= e($loginControl) ?></strong>

                <span>Configured</span>

            </div>

        <?php endforeach; ?>

    </div>

</section>

<section class="sec-panel">

    <h2>Recorded Login Attempts</h2>

    <div class="table-responsive">

        <table class="data-table">

            <thead>
                <tr>
                    <th>Employee</th>
                    <th>Email</th>
                    <th>IP Address</th>
                    <th>Result</th>
                    <th>Time (UTC)</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($loginRecords as $loginRecord): ?>

                    <tr>

                        <td><?= e($loginRecord['full_name']) ?></td>

                        <td><?= e($loginRecord['email']) ?></td>

                        <td><?= e($loginRecord['ip_address']) ?></td>

                        <td>
                            <span class="sec-status critical">
                                Failed
                            </span>
                        </td>

                        <td><?= e($loginRecord['attempted_at']) ?></td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$loginRecords): ?>

                    <tr>
                        <td colspan="5">
                            No matching failed login attempts recorded.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

<div class="sec-notice">
    Login attempts for unknown email addresses are excluded.
    This register is not a complete intrusion detection system.
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>