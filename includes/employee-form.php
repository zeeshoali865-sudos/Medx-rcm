<?php

/*
|--------------------------------------------------------------------------
| MEDX SOFT - Employee Registration & Verification
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../config/employee-functions.php';

$employeeFormIsEdit = (bool)($isEdit ?? false);

$employeeFormId = (int)($employeeId ?? 0);

$employeeFormData = $employeeFormIsEdit
    ? getEmployee($employeeFormId)
    : employeeDefaults();

if (!$employeeFormData) {

    http_response_code(404);

    exit('Employee not found.');
}

if($employeeFormIsEdit&&providerAccountsInstalled()){
    $actor=employeeAdmin();
    $linked=providerAccountState($employeeFormId,(int)$actor['organization_id']);
    if($linked&&(int)$linked['organization_id']===(int)$actor['organization_id']){
        header('Location: '.BASE_URL.'modules/providers/index.php?practice_id='.(int)$linked['practice_id'].'&mode=account&provider_id='.(int)$linked['provider_id']);exit;
    }
}

$employeeFormError = '';

/*
|--------------------------------------------------------------------------
| Process Employee Form
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {

        http_response_code(403);

        exit('Invalid security token.');
    }

    try {

        saveEmployee(
            $_POST,
            $employeeFormId
        );

        $_SESSION['employee_success'] =
            $employeeFormIsEdit
            ? 'Employee updated successfully.'
            : 'Employee account created successfully.';

        header('Location: index.php');

        exit;

    } catch (PDOException $exception) {

        error_log($exception->getMessage());

        $employeeFormError =
            'Unable to save employee. Check the account details.';

    } catch (RuntimeException $exception) {

        $employeeFormError =
            $exception->getMessage();

    } catch (Throwable $exception) {

        error_log($exception->getMessage());

        $employeeFormError =
            'Unable to save employee.';
    }

    foreach ([
        'full_name',
        'email',
        'phone',
        'status',
        'membership_status'
    ] as $employeeFormField) {

        $employeeFormData[$employeeFormField] =
            (string)($_POST[$employeeFormField] ?? '');
    }

    $employeeFormData['role_ids'] =
        employeeIds($_POST['role_ids'] ?? []);

    $employeeFormData['practice_ids'] =
        employeeIds($_POST['practice_ids'] ?? []);
}

/*
|--------------------------------------------------------------------------
| Page Header
|--------------------------------------------------------------------------
*/

$pageTitle = $employeeFormIsEdit
    ? 'Edit Employee'
    : 'Register Employee';

require __DIR__ . '/header.php';

/*
|--------------------------------------------------------------------------
| Load Professional Roles After Header
|--------------------------------------------------------------------------
| Unique variables prevent conflicts with header and sidebar.
|--------------------------------------------------------------------------
*/

$employeeFormRoles = employeeQuery("
    SELECT
        id,
        role_name,
        role_slug,
        description
    FROM roles
    ORDER BY id
")->fetchAll(PDO::FETCH_ASSOC);

$employeeFormPractices = employeePractices();

$employeeFormSelectedRoles = array_map(
    'intval',
    $employeeFormData['role_ids'] ?? []
);

$employeeFormSelectedPractices = array_map(
    'intval',
    $employeeFormData['practice_ids'] ?? []
);

$employeeFormRoleIcons = [

    'admin' => 'shield-check',

    'medical_biller' => 'receipt',

    'medical_coder' => 'code',

    'ar_specialist' => 'wallet',

    'payment_poster' => 'credit-card',

    'rcm_manager' => 'chart-no-axes-combined'
];

?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/employees.css">

<div class="emp-hero">

    <div>

        <span class="emp-eyebrow">

            EMPLOYEE ACCESS CONTROL

        </span>

        <h1><?= e($pageTitle) ?></h1>

        <p>

            Configure identity, verification,
            professional roles and practice assignments.

        </p>

    </div>

    <a href="index.php" class="secondary-btn">

        <i data-lucide="arrow-left"></i>

        Back to Employees

    </a>

</div>

<?php if ($employeeFormError !== ''): ?>

    <div class="module-alert error-alert">

        <?= e($employeeFormError) ?>

    </div>

<?php endif; ?>

<form method="POST" autocomplete="off">

    <input type="hidden"
           name="csrf_token"
           value="<?= e($_SESSION['csrf_token']) ?>">

    <!-- Personal Information -->

    <section class="emp-panel">

        <h2>

            <i data-lucide="user-round"></i>

            Personal Information

        </h2>

        <div class="emp-form-grid">

            <div class="module-field">

                <label for="employee_full_name">

                    Full Name *

                </label>

                <input
                    type="text"
                    id="employee_full_name"
                    name="full_name"
                    maxlength="150"
                    placeholder="Enter employee full name"
                    value="<?= e(
                        $employeeFormData['full_name'] ?? ''
                    ) ?>"
                    required
                >

            </div>

            <div class="module-field">

                <label for="employee_email">

                    Email Address *

                </label>

                <input
                    type="email"
                    id="employee_email"
                    name="email"
                    maxlength="191"
                    placeholder="employee@medxsoft.test"
                    value="<?= e(
                        $employeeFormData['email'] ?? ''
                    ) ?>"
                    required
                >

            </div>

            <div class="module-field">

                <label for="employee_phone">

                    Phone Number

                </label>

                <input
                    type="tel"
                    id="employee_phone"
                    name="phone"
                    maxlength="30"
                    placeholder="212-555-0104"
                    value="<?= e(
                        $employeeFormData['phone'] ?? ''
                    ) ?>"
                >

            </div>

            <div class="module-field">

                <label for="employee_password">

                    <?= $employeeFormIsEdit
                        ? 'Reset Password (Optional)'
                        : 'Account Password *' ?>

                </label>

                <input
                    type="password"
                    id="employee_password"
                    name="password"
                    minlength="12"
                    maxlength="72"
                    autocomplete="new-password"
                    placeholder="Enter strong password"
                    <?= $employeeFormIsEdit ? '' : 'required' ?>
                >

                <small class="emp-muted">

                    Minimum 12 characters.

                    <?= $employeeFormIsEdit
                        ? 'Leave blank to keep existing password.'
                        : 'Use a unique, strong password.' ?>

                </small>

            </div>

        </div>

    </section>

    <!-- Account Verification -->

    <section class="emp-panel">

        <h2>

            <i data-lucide="badge-check"></i>

            Account Verification

        </h2>

        <div class="emp-form-grid">

            <div class="module-field">

                <label for="employee_status">

                    Account Status

                </label>

                <select
                    id="employee_status"
                    name="status"
                >

                    <?php foreach ([
                        'pending' => 'Pending Verification',
                        'active' => 'Verified / Active',
                        'suspended' => 'Suspended'
                    ] as $employeeStatusKey => $employeeStatusLabel): ?>

                        <option
                            value="<?= e($employeeStatusKey) ?>"
                            <?= (
                                $employeeFormData['status'] ?? 'pending'
                            ) === $employeeStatusKey
                                ? 'selected'
                                : '' ?>
                        >

                            <?= e($employeeStatusLabel) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="module-field">

                <label for="employee_membership">

                    Organization Membership

                </label>

                <select
                    id="employee_membership"
                    name="membership_status"
                >

                    <option
                        value="active"
                        <?= (
                            $employeeFormData['membership_status'] ?? 'active'
                        ) === 'active'
                            ? 'selected'
                            : '' ?>
                    >

                        Active

                    </option>

                    <option
                        value="inactive"
                        <?= (
                            $employeeFormData['membership_status'] ?? ''
                        ) === 'inactive'
                            ? 'selected'
                            : '' ?>
                    >

                        Disabled

                    </option>

                </select>

            </div>

        </div>

        <div class="emp-notice">

            Administrator approval is required before
            pending employees can access the system.

            This is internal account approval,
            not external identity or professional
            credential verification.

        </div>

    </section>

    <!-- Assign Professional Roles -->

    <section class="emp-panel">

        <h2>

            <i data-lucide="shield-check"></i>

            Assign Professional Roles

        </h2>

        <p class="emp-muted">

            Select one or more roles for this employee.
            <?php if(providerAccountsInstalled()):?> Register new doctors and other clinical providers in <a href="<?=BASE_URL?>modules/providers/index.php?mode=add">Providers &amp; Accounts</a>.<?php endif;?>

        </p>

        <div class="emp-role-grid">

            <?php foreach (
                $employeeFormRoles as $employeeFormRole
            ): ?>

                <?php

                $employeeFormRoleId =
                    (int)$employeeFormRole['id'];

                $employeeFormRoleSlug =
                    $employeeFormRole['role_slug'];
                if(providerAccountsInstalled()&&$employeeFormRoleSlug==='clinical_provider'&&!in_array($employeeFormRoleId,$employeeFormSelectedRoles,true))continue;

                $employeeFormRoleIcon =
                    $employeeFormRoleIcons[
                        $employeeFormRoleSlug
                    ] ?? 'user-round';

                ?>

                <label class="emp-choice">

                    <input
                        type="checkbox"
                        name="role_ids[]"
                        value="<?= $employeeFormRoleId ?>"
                        <?= in_array(
                            $employeeFormRoleId,
                            $employeeFormSelectedRoles,
                            true
                        ) ? 'checked' : '' ?>
                    >

                    <div>

                        <div class="emp-icon teal"
                             style="margin-bottom: 12px;">

                            <i data-lucide="<?= e(
                                $employeeFormRoleIcon
                            ) ?>"></i>

                        </div>

                        <strong>

                            <?= e(
                                $employeeFormRole['role_name']
                            ) ?>

                        </strong>

                        <span>

                            <?= e(
                                $employeeFormRole['description'] ?? ''
                            ) ?>

                        </span>

                    </div>

                </label>

            <?php endforeach; ?>

        </div>

        <?php if (!$employeeFormRoles): ?>

            <div class="module-alert error-alert">

                No professional roles found.
                Please check the roles database table.

            </div>

        <?php endif; ?>

        <div class="emp-notice">

            Employees with multiple roles receive
            the combined permissions of their
            assigned professional roles.

        </div>

    </section>

    <!-- Practice Assignments -->

    <section class="emp-panel">

        <h2>

            <i data-lucide="building-2"></i>

            Practice Assignments

        </h2>

        <p class="emp-muted">

            Non-administrator employees can only access
            records belonging to their assigned practices.

        </p>

        <div class="emp-role-grid">

            <?php foreach (
                $employeeFormPractices as $employeeFormPractice
            ): ?>

                <?php

                $employeeFormPracticeId =
                    (int)$employeeFormPractice['id'];

                ?>

                <label class="emp-choice">

                    <input
                        type="checkbox"
                        name="practice_ids[]"
                        value="<?= $employeeFormPracticeId ?>"
                        <?= in_array(
                            $employeeFormPracticeId,
                            $employeeFormSelectedPractices,
                            true
                        ) ? 'checked' : '' ?>
                    >

                    <div>

                        <div class="emp-icon blue"
                             style="margin-bottom: 12px;">

                            <i data-lucide="building-2"></i>

                        </div>

                        <strong>

                            <?= e(
                                $employeeFormPractice['practice_name']
                            ) ?>

                        </strong>

                        <span>

                            Practice Code:

                            <?= e(
                                $employeeFormPractice['practice_code']
                            ) ?>

                        </span>

                    </div>

                </label>

            <?php endforeach; ?>

        </div>

        <?php if (!$employeeFormPractices): ?>

            <div class="emp-notice">

                No active practices available.

                Create an active practice before
                assigning non-administrator employees.

            </div>

        <?php endif; ?>

        <div class="emp-notice">

            Administrators automatically have access
            to their organization's active practices.

            Other employees are restricted to their
            assigned practices.

        </div>

    </section>

    <!-- Security Information -->

    <div class="emp-security"
         style="margin-bottom: 24px;">

        <i data-lucide="shield-check"></i>

        <div>

            <strong>

                Secure Employee Registration

            </strong>

            <p>

                Employee passwords are securely hashed.
                Role assignments and practice permissions
                are validated on the server.

                Account changes are recorded in the
                system audit history.

            </p>

        </div>

    </div>

    <!-- Form Actions -->

    <div class="emp-actions">

        <a href="index.php"
           class="secondary-btn">

            Cancel

        </a>

        <button
            type="submit"
            class="primary-btn"
            <?= !$employeeFormRoles ? 'disabled' : '' ?>
        >

            <i data-lucide="save"></i>

            <?= $employeeFormIsEdit
                ? 'Update Employee'
                : 'Create Employee' ?>

        </button>

    </div>

</form>

<?php require __DIR__ . '/footer.php'; ?>