<?php

require_once __DIR__ .
    '/../../config/notification-functions.php';

requireLogin();

securityVerifyPost();

$notificationAction = (string)(
    $_POST['action'] ?? ''
);

try {

    switch ($notificationAction) {

        case 'read':

            notificationMarkRead(
                (int)($_POST['id'] ?? 0)
            );

            $_SESSION['notification_message'] =
                'Notification marked as read.';

            break;

        case 'read_all':

            notificationMarkAllRead();

            $_SESSION['notification_message'] =
                'All accessible notifications marked as read.';

            break;

        case 'refresh':

            notificationRefresh();

            $_SESSION['notification_message'] =
                'Operational notifications refreshed.';

            break;

        default:

            throw new RuntimeException(
                'Invalid notification action.'
            );
    }

} catch (Throwable $exception) {

    $_SESSION['notification_error'] =
        securityError($exception);
}

header('Location: index.php');

exit;