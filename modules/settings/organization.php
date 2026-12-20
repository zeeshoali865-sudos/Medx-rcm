<?php

require_once __DIR__ .
    '/../../config/security-functions.php';

requirePermission('settings.manage');

$orgError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    securityVerifyPost();

    try {

        securitySaveSettings($_POST);

        $_SESSION['security_success'] =
            'Organization settings updated successfully.';

        header('Location: organization.php');
        exit;

    } catch (Throwable $exception) {

        $orgError = securityError($exception);
    }
}

$orgConfig = securitySettings();

$orgTimezones = [
    'America/New_York' => 'Eastern Time',
    'America/Chicago' => 'Central Time',
    'America/Denver' => 'Mountain Time',
    'America/Phoenix' => 'Arizona Time',
    'America/Los_Angeles' => 'Pacific Time',
    'America/Anchorage' => 'Alaska Time',
    'Pacific/Honolulu' => 'Hawaii Time'
];

$pageTitle = 'Organization Settings';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/security.css">

<div class="sec-hero">

    <div>

        <span class="sec-eyebrow">
            ORGANIZATION CONFIGURATION
        </span>

        <h1>Organization Settings</h1>

        <p>
            Configure your MEDX SOFT workspace.
        </p>

    </div>

    <a href="index.php" class="secondary-btn">
        Back to Settings
    </a>

</div>

<?php if ($orgError): ?>

    <div class="module-alert error-alert">
        <?= e($orgError) ?>
    </div>

<?php endif; ?>

<?php if (!empty($_SESSION['security_success'])): ?>

    <div class="module-alert success-alert">
        <?= e($_SESSION['security_success']) ?>
    </div>

    <?php unset($_SESSION['security_success']); ?>

<?php endif; ?>

<form method="POST">

    <input type="hidden"
           name="csrf_token"
           value="<?= e($_SESSION['csrf_token']) ?>">

    <section class="sec-panel">

        <h2>
            <i data-lucide="building-2"></i>
            Organization Information
        </h2>

        <div class="sec-form-grid">

            <div class="module-field">

                <label>Display Name *</label>

                <input type="text"
                       name="display_name"
                       maxlength="150"
                       value="<?= e($orgConfig['display_name'] ?? 'MEDX SOFT') ?>"
                       required>

            </div>

            <div class="module-field">

                <label>Support Email</label>

                <input type="email"
                       name="support_email"
                       maxlength="191"
                       value="<?= e($orgConfig['support_email'] ?? '') ?>">

            </div>

            <div class="module-field">

                <label>Support Phone</label>

                <input type="tel"
                       name="support_phone"
                       maxlength="30"
                       value="<?= e($orgConfig['support_phone'] ?? '') ?>">

            </div>

            <div class="module-field">

                <label>Organization Timezone</label>

                <select name="timezone">

                    <?php foreach ($orgTimezones as $zone => $zoneLabel): ?>

                        <option value="<?= e($zone) ?>"
                            <?= ($orgConfig['timezone'] ?? 'America/New_York') === $zone
                                ? 'selected' : '' ?>>

                            <?= e($zoneLabel) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

        </div>

    </section>

    <section class="sec-panel">

        <h2>
            <i data-lucide="globe"></i>
            Regional Configuration
        </h2>

        <div class="sec-form-grid">

            <div class="module-field">
                <label>Country</label>
                <input value="United States" readonly>
            </div>

            <div class="module-field">
                <label>Currency</label>
                <input value="USD" readonly>
            </div>

            <div class="module-field">
                <label>Date Format</label>
                <input value="MM/DD/YYYY" readonly>
            </div>

            <div class="module-field">
                <label>Environment</label>
                <input value="Test Mode" readonly>
            </div>

        </div>

    </section>

    <section class="sec-panel">

        <h2>
            <i data-lucide="bell-ring"></i>
            Notification Preferences
        </h2>

        <label class="sec-control">

            <input type="checkbox"
                   name="notification_enabled"
                   value="1"
                <?= !empty($orgConfig['notification_enabled'])
                    ? 'checked' : '' ?>>

            <strong>Enable System Notifications</strong>

        </label>

    </section>

    <div class="sec-actions">

        <a href="index.php" class="secondary-btn">
            Cancel
        </a>

        <button class="primary-btn" type="submit">
            <i data-lucide="save"></i>
            Save Settings
        </button>

    </div>

</form>

<?php require __DIR__ . '/../../includes/footer.php'; ?>