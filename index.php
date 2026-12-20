<?php

require_once __DIR__ . '/config/auth.php';

if (currentUser()) {

    header('Location: ' . BASE_URL . 'dashboards/');

} else {

    header('Location: ' . BASE_URL . 'auth/login.php');

}

exit;