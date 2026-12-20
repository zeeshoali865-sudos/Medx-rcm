<?php

require_once __DIR__ .
    '/../../config/security-functions.php';

$settingsActor = requireLogin();

$settingsConfig = securitySettings();

$settingsCards = [
    [
        'My Profile',
        'Manage your personal information.',
        'user-round',
        'profile.php'
    ],
    [
        'Change Password',
        'Update your account password securely.',
        'key-round',
        'password.php'
    ],
    [
        'Notification Center',
        'Review operational and system notifications.',
        'bell-ring',
        '../notifications/index.php'
    ]
];

if (hasPermission('settings.manage')) {

    $settingsCards[] = [
        'Database Upgrade Center',
        'Inspect and apply missing additive migrations.',
        'database',
        'upgrades.php'
    ];


    $settingsCards[] = [
        'Organization Settings',
        'Configure your billing organization.',
        'building-2',
        'organization.php'
    ];

    $settingsCards[] = [
        'System Health',
        'Review application and database status.',
        'activity',
        'health.php'
    ];
}

if (hasPermission('audit.view')) {

    $settingsCards[] = [
        'System Audit Center',
        'Review recorded system activities.',
        'shield-check',
        '../audit/index.php'
    ];
}

$pageTitle = 'System Settings';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/security.css">

<div class="sec-hero">

    <div>

        <span class="sec-eyebrow">
            WORKSPACE CONFIGURATION
        </span>

        <h1>Security & System Settings</h1>

        <p>
            Manage your account, organization
            and application configuration.
        </p>

    </div>

    <div class="sec-environment">
        <i data-lucide="flask-conical"></i>
        Test Mode
    </div>

</div>

<div class="sec-menu-grid">

    <?php foreach ($settingsCards as $settingsCard): ?>

        <a class="sec-menu-card"
           href="<?= e($settingsCard[3]) ?>">

            <div class="sec-icon">

                <i data-lucide="<?= e($settingsCard[2]) ?>"></i>

            </div>

            <h3><?= e($settingsCard[0]) ?></h3>

            <p><?= e($settingsCard[1]) ?></p>

            <span>
                Open Settings
                <i data-lucide="arrow-right"></i>
            </span>

        </a>

    <?php endforeach; ?>

</div>

<section class="sec-panel">

    <h2>Workspace Information</h2>

    <div class="sec-details">

        <?php foreach ([
            'Organization' => $settingsActor['organization_name'],
            'Display Name' => $settingsConfig['display_name'] ?? 'MEDX SOFT',
            'Operating Region' => 'United States',
            'Currency' => 'USD — US Dollar',
            'Organization Timezone' =>
                $settingsConfig['timezone'] ?? 'America/New_York',
            'Date Format' => 'MM/DD/YYYY',
            'Environment' => 'Test Mode'
        ] as $settingsLabel => $settingsValue): ?>

            <div>

                <span><?= e($settingsLabel) ?></span>

                <strong><?= e($settingsValue) ?></strong>

            </div>

        <?php endforeach; ?>

    </div>

</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>