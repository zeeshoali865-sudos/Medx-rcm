<?php

require_once __DIR__ . '/../config/auth.php';

if (currentUser()) {
    header('Location: ' . BASE_URL . 'dashboards/');
    exit;
}

$error = $_SESSION['login_error'] ?? '';
unset($_SESSION['login_error']);

if (isset($_GET['expired'])) {
    $error = 'Your session expired. Please sign in again.';
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Sign In | MEDX SOFT</title>

    <link rel="stylesheet"
          href="../assets/css/auth.css">

</head>

<body>

<main class="login-layout">

    <section class="brand-panel">

        <div class="brand">

            <div class="logo-icon">M+</div>

            <div>
                <h2>MEDX <span>SOFT</span></h2>
                <small>ENTERPRISE HEALTHCARE PLATFORM</small>
            </div>

        </div>

        <div class="hero-content">

            <div class="edition">
                UNITED STATES EDITION
            </div>

            <h1>
                Smarter Billing.<br>
                Faster Revenue.<br>
                <span>Better Decisions.</span>
            </h1>

            <p>
                A unified medical billing and revenue
                cycle management workspace designed
                for modern healthcare billing teams.
            </p>

            <div class="feature-grid">

                <div class="feature">
                    <strong>01</strong>
                    <h3>Smart Claims</h3>
                    <small>
                        Intelligent claim validation
                    </small>
                </div>

                <div class="feature">
                    <strong>02</strong>
                    <h3>Revenue Analytics</h3>
                    <small>
                        Actionable financial insights
                    </small>
                </div>

                <div class="feature">
                    <strong>03</strong>
                    <h3>Denial Intelligence</h3>
                    <small>
                        Smarter denial workflows
                    </small>
                </div>

                <div class="feature">
                    <strong>04</strong>
                    <h3>Secure Workspace</h3>
                    <small>
                        Role-based access management
                    </small>
                </div>

            </div>

        </div>

        <div class="brand-footer">
            MEDX SOFT &bull; Revenue Cycle Management
        </div>

    </section>

    <section class="form-panel">

        <div class="login-card">

            <div class="workspace-label">
                <span class="status-dot"></span>
                BILLING WORKSPACE
            </div>

            <h2>Welcome back</h2>

            <p class="subtitle">
                Sign in to your professional workspace.
            </p>

            <?php if ($error): ?>

                <div class="error-message">
                    <?= e($error) ?>
                </div>

            <?php endif; ?>

            <form action="login-process.php"
                  method="POST"
                  id="loginForm">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e(
                           $_SESSION['csrf_token']
                       ) ?>">

                <div class="form-group">

                    <label for="email">
                        Work Email
                    </label>

                    <input type="email"
                           name="email"
                           id="email"
                           maxlength="191"
                           placeholder="name@company.com"
                           autocomplete="username"
                           required>

                </div>

                <div class="form-group">

                    <label for="password">
                        Password
                    </label>

                    <div class="password-wrapper">

                        <input type="password"
                               name="password"
                               id="password"
                               maxlength="72"
                               placeholder="Enter your password"
                               autocomplete="current-password"
                               required>

                        <button type="button"
                                id="togglePassword"
                                aria-label="Show password">
                            Show
                        </button>

                    </div>

                </div>

                <button type="submit"
                        class="login-button"
                        id="loginButton">

                    Sign In to Workspace &rarr;

                </button>

            </form>

            <div class="access-note">

                <strong>Authorized access only</strong>

                <p>
                    Employee accounts are managed by
                    your organization administrator.
                </p>

            </div>

            <div class="demo-note">
                Payer connectivity is not enabled.
                Use synthetic patient data only.
            </div>

        </div>

    </section>

</main>

<script src="../assets/js/auth.js"></script>

</body>
</html>