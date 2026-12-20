<?php

require_once __DIR__ .
    '/../../config/security-functions.php';

requireLogin();

$profileError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    securityVerifyPost();

    try {

        securityUpdateProfile($_POST);

        $_SESSION['profile_success'] =
            'Profile updated successfully.';

        header('Location: profile.php');
        exit;

    } catch (Throwable $exception) {

        $profileError = securityError($exception);
    }
}

$profileData = securityProfile();

$profileRoleList = getUserRoles();

$pageTitle = 'My Profile';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/security.css">

<div class="sec-hero">

    <div>
        <span class="sec-eyebrow">PERSONAL ACCOUNT</span>
        <h1>My Profile</h1>
        <p>Manage your personal account information.</p>
    </div>

    <a href="index.php" class="secondary-btn">
        Back to Settings
    </a>

</div>

<?php if ($profileError): ?>

    <div class="module-alert error-alert">
        <?= e($profileError) ?>
    </div>

<?php endif; ?>

<?php if (!empty($_SESSION['profile_success'])): ?>

    <div class="module-alert success-alert">
        <?= e($_SESSION['profile_success']) ?>
    </div>

    <?php unset($_SESSION['profile_success']); ?>

<?php endif; ?>

<section class="sec-panel">

    <div class="sec-profile">

        <div class="sec-avatar">

            <?= e(mb_strtoupper(mb_substr(
                $profileData['full_name'],
                0,
                2
            ))) ?>

        </div>

        <div>

            <h2><?= e($profileData['full_name']) ?></h2>

            <p><?= e($profileData['email']) ?></p>

            <?php foreach ($profileRoleList as $profileRole): ?>

                <span class="sec-status success">
                    <?= e($profileRole['role_name']) ?>
                </span>

            <?php endforeach; ?>

        </div>

    </div>

</section>

<form method="POST">

    <input type="hidden"
           name="csrf_token"
           value="<?= e($_SESSION['csrf_token']) ?>">

    <section class="sec-panel">

        <h2>Personal Information</h2>

        <div class="sec-form-grid">

            <div class="module-field">

                <label>Full Name *</label>

                <input type="text"
                       name="full_name"
                       maxlength="150"
                       value="<?= e($profileData['full_name']) ?>"
                       required>

            </div>

            <div class="module-field">

                <label>Email Address</label>

                <input type="email"
                       value="<?= e($profileData['email']) ?>"
                       readonly>

            </div>

            <div class="module-field">

                <label>Phone Number</label>

                <input type="tel"
                       name="phone"
                       maxlength="30"
                       value="<?= e($profileData['phone'] ?? '') ?>">

            </div>

            <div class="module-field">

                <label>Account Status</label>

                <input value="<?= e(ucfirst($profileData['status'])) ?>"
                       readonly>

            </div>

        </div>

        <div class="sec-notice">

            Email address, professional roles and account
            status are managed by your administrator.

        </div>

    </section>

    <div class="sec-actions">

        <a href="password.php" class="secondary-btn">
            Change Password
        </a>

        <button class="primary-btn" type="submit">

            <i data-lucide="save"></i>

            Update Profile

        </button>

    </div>

</form>

<?php require __DIR__ . '/../../includes/footer.php'; ?>