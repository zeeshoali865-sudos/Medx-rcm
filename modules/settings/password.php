<?php

require_once __DIR__ .
    '/../../config/security-functions.php';

requireLogin();

$passwordError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    securityVerifyPost();

    $passwordLastAttempt = (int)(
        $_SESSION['password_last_attempt'] ?? 0
    );

    if (time() - $passwordLastAttempt < 3) {

        $passwordError =
            'Please wait before trying again.';

    } else {

        $_SESSION['password_last_attempt'] = time();

        try {

            securityChangePassword($_POST);

            $_SESSION['password_success'] =
                'Password changed successfully.';

            header('Location: password.php');
            exit;

        } catch (Throwable $exception) {

            $passwordError = securityError($exception);
        }
    }
}

$pageTitle = 'Change Password';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/security.css">

<div class="sec-hero">

    <div>

        <span class="sec-eyebrow">ACCOUNT SECURITY</span>

        <h1>Change Password</h1>

        <p>
            Protect your account with a strong,
            unique password.
        </p>

    </div>

    <a href="profile.php" class="secondary-btn">
        Back to Profile
    </a>

</div>

<?php if ($passwordError): ?>

    <div class="module-alert error-alert">
        <?= e($passwordError) ?>
    </div>

<?php endif; ?>

<?php if (!empty($_SESSION['password_success'])): ?>

    <div class="module-alert success-alert">
        <?= e($_SESSION['password_success']) ?>
    </div>

    <?php unset($_SESSION['password_success']); ?>

<?php endif; ?>

<div class="sec-password-layout">

    <section class="sec-panel">

        <h2>
            <i data-lucide="key-round"></i>
            Update Password
        </h2>

        <form method="POST">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e($_SESSION['csrf_token']) ?>">

            <div class="module-field sec-field">

                <label>Current Password</label>

                <input type="password"
                       name="current_password"
                       autocomplete="current-password"
                       required>

            </div>

            <div class="module-field sec-field">

                <label>New Password</label>

                <input type="password"
                       name="new_password"
                       id="newPassword"
                       minlength="12"
                       maxlength="72"
                       autocomplete="new-password"
                       required>

            </div>

            <div class="sec-strength">
                <div id="passwordStrengthBar"></div>
            </div>

            <p id="passwordStrengthText"
               class="sec-muted">
                Enter a new password.
            </p>

            <div class="module-field sec-field">

                <label>Confirm New Password</label>

                <input type="password"
                       name="confirm_password"
                       minlength="12"
                       maxlength="72"
                       autocomplete="new-password"
                       required>

            </div>

            <button class="primary-btn" type="submit">

                <i data-lucide="lock-keyhole"></i>

                Update Password

            </button>

        </form>

    </section>

    <section class="sec-panel">

        <h2>Password Guidelines</h2>

        <?php foreach ([
            'Use at least 12 characters.',
            'Choose a unique password.',
            'Avoid personal information.',
            'Do not reuse passwords from other websites.',
            'Consider using a password manager.'
        ] as $passwordTip): ?>

            <div class="sec-control">

                <i data-lucide="check-circle"></i>

                <span><?= e($passwordTip) ?></span>

            </div>

        <?php endforeach; ?>

        <div class="sec-notice">

            Passwords are stored as secure hashes,
            not readable text.

        </div>

    </section>

</div>

<script>
const passwordInput =
    document.getElementById('newPassword');

passwordInput.addEventListener('input', function () {

    const value = this.value;

    let score = 0;

    if (value.length >= 12) score++;
    if (value.length >= 16) score++;
    if (/[a-z]/.test(value) && /[A-Z]/.test(value)) score++;
    if (/[0-9]/.test(value)) score++;
    if (/[^a-zA-Z0-9]/.test(value)) score++;

    const bar =
        document.getElementById('passwordStrengthBar');

    const text =
        document.getElementById('passwordStrengthText');

    bar.style.width = (score * 20) + '%';

    bar.style.background =
        score < 3 ? '#f87171' :
        score < 5 ? '#fbbf24' :
        '#2dd4bf';

    text.textContent =
        value.length === 0 ? 'Enter a new password.' :
        value.length < 12 ? 'Minimum 12 characters required.' :
        score < 3 ? 'Basic password composition' :
        score < 5 ? 'Moderate password composition' :
        'Good password composition';
});
</script>

<?php require __DIR__ . '/../../includes/footer.php'; ?>