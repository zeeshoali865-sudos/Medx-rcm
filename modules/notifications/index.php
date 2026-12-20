<?php

require_once __DIR__ .
    '/../../config/notification-functions.php';

requireLogin();

$notificationUnreadOnly =
    ($_GET['filter'] ?? '') === 'unread';

$notificationItems = notificationList(
    200,
    $notificationUnreadOnly
);

$notificationCount = notificationUnreadCount();

$notificationConfig = securitySettings();

$notificationIcons = [
    'system' => 'info',
    'security' => 'shield-alert',
    'claim' => 'file-warning',
    'payment' => 'credit-card',
    'denial' => 'shield-alert',
    'ar' => 'clock',
    'employee' => 'user-check',
    'financial' => 'trending-down'
];

$pageTitle = 'Notification Center';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/security.css">

<div class="sec-hero">

    <div>

        <span class="sec-eyebrow">
            SMART WORKSPACE ALERTS
        </span>

        <h1>Notification Center</h1>

        <p>
            Review operational alerts and
            important system updates.
        </p>

    </div>

    <div class="sec-environment">

        <i data-lucide="bell-ring"></i>

        <?= $notificationCount ?> Unread

    </div>

</div>

<?php if (!empty($_SESSION['notification_message'])): ?>

    <div class="module-alert success-alert">

        <?= e($_SESSION['notification_message']) ?>

    </div>

    <?php unset($_SESSION['notification_message']); ?>

<?php endif; ?>

<?php if (!empty($_SESSION['notification_error'])): ?>

    <div class="module-alert error-alert">

        <?= e($_SESSION['notification_error']) ?>

    </div>

    <?php unset($_SESSION['notification_error']); ?>

<?php endif; ?>

<?php if (
    $notificationConfig &&
    empty($notificationConfig['notification_enabled'])
): ?>

    <div class="sec-notice">
        System notifications are currently disabled
        in organization settings.
    </div>

<?php endif; ?>

<section class="sec-panel">

    <div class="sec-heading">

        <div class="sec-actions">

            <a href="index.php"
               class="<?= !$notificationUnreadOnly
                   ? 'primary-btn' : 'secondary-btn' ?>">
                All Notifications
            </a>

            <a href="?filter=unread"
               class="<?= $notificationUnreadOnly
                   ? 'primary-btn' : 'secondary-btn' ?>">
                Unread
            </a>

        </div>

        <div class="sec-actions">

            <?php if (hasPermission('settings.manage')): ?>

                <form method="POST" action="action.php">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e($_SESSION['csrf_token']) ?>">

                    <input type="hidden"
                           name="action"
                           value="refresh">

                    <button class="secondary-btn">

                        <i data-lucide="refresh-cw"></i>

                        Refresh Alerts

                    </button>

                </form>

            <?php endif; ?>

            <form method="POST" action="action.php">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e($_SESSION['csrf_token']) ?>">

                <input type="hidden"
                       name="action"
                       value="read_all">

                <button class="secondary-btn">

                    <i data-lucide="check-check"></i>

                    Mark All Read

                </button>

            </form>

        </div>

    </div>

    <?php foreach ($notificationItems as $notificationItem): ?>

        <?php
        $notificationUrl = notificationLink(
            $notificationItem
        );
        ?>

        <article class="sec-notification <?= empty(
            $notificationItem['read_at']
        ) ? 'unread' : '' ?>">

            <div class="sec-icon">

                <i data-lucide="<?= e(
                    $notificationIcons[
                        $notificationItem['notification_type']
                    ] ?? 'bell'
                ) ?>"></i>

            </div>

            <div class="sec-notification-body">

                <div class="sec-heading">

                    <strong>
                        <?= e($notificationItem['title']) ?>
                    </strong>

                    <span class="sec-status <?= e(
                        $notificationItem['severity']
                    ) ?>">

                        <?= e(ucfirst(
                            $notificationItem['severity']
                        )) ?>

                    </span>

                </div>

                <p><?= e($notificationItem['message']) ?></p>

                <small class="sec-muted">

                    <?= e($notificationItem['created_at']) ?> UTC

                </small>

                <div class="sec-actions">

                    <?php if ($notificationUrl !== ''): ?>

                        <a class="secondary-btn"
                           href="<?= e($notificationUrl) ?>">

                            Review Record

                            <i data-lucide="arrow-right"></i>

                        </a>

                    <?php endif; ?>

                    <?php if (!$notificationItem['read_at']): ?>

                        <form method="POST" action="action.php">

                            <input type="hidden"
                                   name="csrf_token"
                                   value="<?= e($_SESSION['csrf_token']) ?>">

                            <input type="hidden"
                                   name="action"
                                   value="read">

                            <input type="hidden"
                                   name="id"
                                   value="<?= (int)$notificationItem['id'] ?>">

                            <button class="secondary-btn">
                                Mark Read
                            </button>

                        </form>

                    <?php endif; ?>

                </div>

            </div>

        </article>

    <?php endforeach; ?>

    <?php if (!$notificationItems): ?>

        <div class="sec-empty">

            <i data-lucide="bell-off"></i>

            <h3>No Notifications</h3>

            <p>No matching notifications are available.</p>

        </div>

    <?php endif; ?>

</section>

<script src="<?= BASE_URL ?>assets/js/notifications.js"></script>

<?php require __DIR__ . '/../../includes/footer.php'; ?>