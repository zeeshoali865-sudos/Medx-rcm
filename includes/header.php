<?php

require_once __DIR__ . '/../config/auth.php';

require_once __DIR__ .
    '/../config/notification-functions.php';

$medxLayoutUser = requireLogin();
$medxProviderLayout=isset($medxLayoutUser['provider_account']);

$medxLayoutRoles = getUserRoles();

$medxLayoutTitle = $pageTitle ?? 'RCM Workspace';

$medxLayoutNotices = [];

$medxLayoutUnread = 0;

$medxLayoutTimezone = 'America/New_York';

$medxLayoutNotificationError = false;

try {

    if(!$medxProviderLayout){
        $medxLayoutNotices = notificationList(5);
        $medxLayoutUnread=(int)notificationUnreadCount();
    }

} catch (Throwable $medxLayoutException) {

    error_log($medxLayoutException->getMessage());

    $medxLayoutNotificationError = true;
}

try {

    $medxLayoutSettings = securitySettings();

    $medxLayoutTimezone =
        $medxLayoutSettings['timezone']
        ?? 'America/New_York';

    new DateTimeZone($medxLayoutTimezone);

} catch (Throwable $medxLayoutException) {

    $medxLayoutTimezone = 'America/New_York';
}

$medxLayoutInitials = '';

foreach (
    array_slice(
        preg_split(
            '/\s+/',
            trim($medxLayoutUser['full_name'])
        ),
        0,
        2
    ) as $medxLayoutNamePart
) {

    $medxLayoutInitials .= strtoupper(
        substr($medxLayoutNamePart, 0, 1)
    );
}

$medxLayoutRoleName = implode(
    ' / ',
    array_column(
        $medxLayoutRoles,
        'role_name'
    )
);

?>
<!DOCTYPE html>

<html lang="en"<?= (($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'iframe' || ($_GET['embed'] ?? '') === '1') ? ' class="medx-embedded"' : '' ?>>

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="robots" content="noindex, nofollow">

    <meta name="theme-color" content="#0b1220">

    <title>

        <?= e($medxLayoutTitle) ?> | MEDX SOFT

    </title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/dashboard.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/layout.css">

<script>
try { if (window.parent !== window && (window.name === 'medxClaimFrame' || window.parent.location.origin === location.origin)) document.documentElement.classList.add('medx-embedded'); } catch(e) {}
</script>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/embedded.css?v=2">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/responsive-workspace.css?v=<?= filemtime(__DIR__ . '/../assets/css/responsive-workspace.css') ?>">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/enterprise.css?v=4.0">
</head>

<body class="medx-app-body">
<a class="ent-skip-link" href="#medx-main">Skip to main content</a>

<div class="app-layout medx-layout"
     id="medxLayout">

    <?php require __DIR__ . '/sidebar.php'; ?>

    <button type="button"
            class="medx-sidebar-overlay"
            id="medxSidebarOverlay"
            aria-label="Close navigation">
    </button>

    <div class="main-wrapper medx-main-wrapper">

        <header class="medx-topbar">

            <div class="medx-topbar-left">

                <button type="button"
                        class="medx-icon-button"
                        id="medxSidebarToggle"
                        aria-label="Toggle navigation"
                        aria-controls="medxSidebar"
                        aria-expanded="false">

                    <i data-lucide="panel-left"></i>

                </button>

                <div class="medx-page-heading">

                    <h2><?= e($medxLayoutTitle) ?></h2>

                    <small>

                        <?= e(
                            $medxLayoutUser['organization_name']
                        ) ?>

                    </small>

                </div>

            </div>

            <div class="medx-topbar-right">
                <?php if (hasPermission('dashboard.view')): ?>
                    <button type="button" id="ent-launcher" class="ent-launcher" aria-label="Search modules (Control or Command K)" aria-haspopup="dialog"><i data-lucide="search"></i><span>Find module</span><kbd>Ctrl K</kbd></button>
                <?php endif; ?>

                <!-- US Clock -->

                <div class="medx-clock">

                    <i data-lucide="clock-3"></i>

                    <div>

                        <strong id="medxClock"
                                data-timezone="<?= e(
                                    $medxLayoutTimezone
                                ) ?>">

                            --:--:--

                        </strong>

                        <small id="medxClockZone">

                            US Time

                        </small>

                    </div>

                </div>

                <!-- Notifications -->
                <?php if(!$medxProviderLayout):?>
                <div class="medx-dropdown">

                    <button type="button"
                            class="medx-icon-button medx-bell"
                            id="medxNotificationToggle"
                            aria-label="Notifications"
                            aria-controls="medxNotificationMenu"
                            aria-expanded="false">

                        <i data-lucide="bell-ring"></i>

                        <?php if ($medxLayoutUnread > 0): ?>

                            <span class="medx-bell-count">

                                <?= $medxLayoutUnread > 99
                                    ? '99+'
                                    : $medxLayoutUnread ?>

                            </span>

                        <?php endif; ?>

                    </button>

                    <div class="medx-dropdown-panel
                                medx-notification-menu"
                         id="medxNotificationMenu"
                         hidden>

                        <div class="medx-dropdown-heading">

                            <div>

                                <h3>Notifications</h3>

                                <small>

                                    <?= $medxLayoutUnread ?>

                                    unread alerts

                                </small>

                            </div>

                            <i data-lucide="bell-ring"></i>

                        </div>

                        <div class="medx-notification-list">

                            <?php foreach (
                                $medxLayoutNotices as
                                $medxLayoutNotice
                            ): ?>

                                <div class="medx-notice-item">

                                    <div class="medx-notice-icon <?=

                                        ($medxLayoutNotice['severity']
                                            ?? '') === 'critical'
                                            ? 'critical'
                                            : 'normal'

                                    ?>">

                                        <i data-lucide="bell"></i>

                                    </div>

                                    <div>

                                        <strong>

                                            <?= e(
                                                $medxLayoutNotice['title']
                                                ?? 'Notification'
                                            ) ?>

                                        </strong>

                                        <p>

                                            <?= e(
                                                $medxLayoutNotice['message']
                                                ?? ''
                                            ) ?>

                                        </p>

                                        <small>

                                            <?= e(
                                                $medxLayoutNotice['created_at']
                                                ?? ''
                                            ) ?> UTC

                                        </small>

                                    </div>

                                </div>

                            <?php endforeach; ?>

                            <?php if (!$medxLayoutNotices): ?>

                                <div class="medx-dropdown-empty">

                                    <i data-lucide="bell-off"></i>

                                    <p>

                                        <?= $medxLayoutNotificationError
                                            ? 'Notifications temporarily unavailable.'
                                            : 'You are all caught up.' ?>

                                    </p>

                                </div>

                            <?php endif; ?>

                        </div>

                        <a class="medx-dropdown-footer"
                           href="<?= BASE_URL ?>modules/notifications/index.php">

                            View All Notifications

                            <i data-lucide="arrow-right"></i>

                        </a>

                    </div>

                </div>

                <?php endif;?>
                <!-- Profile -->

                <div class="medx-dropdown">

                    <button type="button"
                            class="medx-profile-button"
                            id="medxProfileToggle"
                            aria-controls="medxProfileMenu"
                            aria-expanded="false">

                        <span class="medx-avatar">

                            <?= e($medxLayoutInitials) ?>

                        </span>

                        <span class="medx-profile-info">

                            <strong>

                                <?= e(
                                    $medxLayoutUser['full_name']
                                ) ?>

                            </strong>

                            <small>

                                <?= e($medxLayoutRoleName) ?>

                            </small>

                        </span>

                        <i data-lucide="chevron-down"></i>

                    </button>

                    <div class="medx-dropdown-panel
                                medx-profile-menu"
                         id="medxProfileMenu"
                         hidden>

                        <div class="medx-profile-summary">

                            <span class="medx-avatar">

                                <?= e($medxLayoutInitials) ?>

                            </span>

                            <div>

                                <strong>

                                    <?= e(
                                        $medxLayoutUser['full_name']
                                    ) ?>

                                </strong>

                                <small>

                                    <?= e(
                                        $medxLayoutUser['email']
                                    ) ?>

                                </small>

                            </div>

                        </div>

                        <div class="medx-profile-roles">

                            <?php foreach (
                                $medxLayoutRoles as
                                $medxLayoutRole
                            ): ?>

                                <span>

                                    <?= e(
                                        $medxLayoutRole['role_name']
                                    ) ?>

                                </span>

                            <?php endforeach; ?>

                        </div>

                        <div class="medx-menu-divider"></div>

                        <a class="medx-menu-link"
                           href="<?= BASE_URL ?>modules/settings/profile.php">

                            <i data-lucide="user-round"></i>

                            My Profile

                        </a>

                        <a class="medx-menu-link"
                           href="<?= BASE_URL ?>modules/settings/password.php">

                            <i data-lucide="lock-keyhole"></i>

                            Change Password

                        </a>

                        <?php if (
                            hasPermission('settings.manage')
                        ): ?>

                            <a class="medx-menu-link"
                               href="<?= BASE_URL ?>modules/settings/index.php">

                                <i data-lucide="settings"></i>

                                System Settings

                            </a>

                        <?php endif; ?>

                        <div class="medx-menu-divider"></div>

                        <form method="POST"
                              action="<?= BASE_URL ?>auth/logout.php">

                            <input type="hidden"
                                   name="csrf_token"
                                   value="<?= e(
                                       $_SESSION['csrf_token']
                                   ) ?>">

                            <button type="submit"
                                    class="medx-menu-link danger">

                                <i data-lucide="log-out"></i>

                                Sign Out

                            </button>

                        </form>

                    </div>

                </div>

            </div>

        </header>

        <main id="medx-main" tabindex="-1" class="main-content medx-main-content">