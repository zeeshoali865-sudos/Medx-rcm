<?php require __DIR__ . '/header.php'; ?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/patients.css">

<section class="welcome-section">

    <div>

        <div class="eyebrow">
            PATIENT DEMOGRAPHICS
        </div>

        <h1><?= e($pageTitle) ?></h1>

        <p>
            Enter patient information for
            USA medical billing.
        </p>

    </div>

    <a href="index.php" class="secondary-btn">

        <i data-lucide="arrow-left"></i>
        Back to Patients

    </a>

</section>

<?php if ($errors): ?>

    <div class="module-alert error-alert">

        <div>

            <strong>Please review:</strong>

            <ul>

                <?php foreach ($errors as $error): ?>

                    <li><?= e($error) ?></li>

                <?php endforeach; ?>

            </ul>

        </div>

    </div>

<?php endif; ?>

<form method="POST" id="patientForm">

    <input type="hidden"
           name="csrf_token"
           value="<?= e($_SESSION['csrf_token']) ?>">

    <?php if ($duplicate): ?>

        <div class="module-alert duplicate-alert">

            <i data-lucide="alert-triangle"></i>

            <div>

                <strong>
                    Potential Duplicate Patient
                </strong>

                <p>

                    Matching Patient ID:

                    <?= e($duplicate['patient_number']) ?>

                </p>

                <a href="view.php?id=<?= (int) $duplicate['id'] ?>">
                    Review existing patient
                </a>

                <label class="duplicate-confirm">

                    <input type="checkbox"
                           name="confirm_duplicate"
                           value="1">

                    I reviewed the match and confirm
                    these are different patients.

                </label>

            </div>

        </div>

    <?php endif; ?>

    <section class="panel patient-section">

        <div class="patient-section-heading">

            <div class="feature-icon teal">
                <i data-lucide="building-2"></i>
            </div>

            <div>
                <h3>Practice Information</h3>
                <p>Assign the patient's billing practice</p>
            </div>

        </div>

        <div class="form-grid">

            <div class="module-field">

                <label for="practice_id">
                    Associated Practice <span>*</span>
                </label>

                <select id="practice_id"
                        name="practice_id"
                        <?= $isEdit
                            ? 'disabled' : 'required' ?>>

                    <option value="">
                        Select Practice
                    </option>

                    <?php foreach ($practices as $practice): ?>

                        <option
                            value="<?= (int) $practice['id'] ?>"
                            <?= (string) $values['practice_id']
                                === (string) $practice['id']
                                ? 'selected' : '' ?>>

                            <?= e($practice['practice_name']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

                <?php if ($isEdit): ?>

                    <small>
                        Practice cannot be changed
                        after registration.
                    </small>

                <?php endif; ?>

            </div>

            <div class="module-field">

                <label>Patient ID</label>

                <input type="text"
                       value="<?= e(
                           $isEdit
                           ? $patient['patient_number']
                           : 'Automatically generated'
                       ) ?>"
                       readonly>

            </div>

            <div class="module-field">

                <label for="status">Status</label>

                <select name="status" id="status">

                    <?php foreach (
                        ['active', 'inactive'] as $status
                    ): ?>

                        <option value="<?= e($status) ?>"
                            <?= $values['status'] === $status
                                ? 'selected' : '' ?>>

                            <?= e(ucfirst($status)) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

        </div>

    </section>

    <section class="panel patient-section">

        <div class="patient-section-heading">

            <div class="feature-icon blue">
                <i data-lucide="user-round"></i>
            </div>

            <div>
                <h3>Personal Information</h3>
                <p>Patient identity and demographics</p>
            </div>

        </div>

        <div class="form-grid">

            <?php

            $nameFields = [
                'first_name' => 'First Name',
                'middle_name' => 'Middle Name',
                'last_name' => 'Last Name'
            ];

            ?>

            <?php foreach ($nameFields as $key => $label): ?>

                <div class="module-field">

                    <label for="<?= e($key) ?>">

                        <?= e($label) ?>

                        <?php if ($key !== 'middle_name'): ?>
                            <span>*</span>
                        <?php endif; ?>

                    </label>

                    <input type="text"
                           name="<?= e($key) ?>"
                           id="<?= e($key) ?>"
                           maxlength="100"
                           value="<?= e($values[$key]) ?>"
                           <?= $key !== 'middle_name'
                               ? 'required' : '' ?>>

                </div>

            <?php endforeach; ?>

            <div class="module-field">

                <label for="date_of_birth">
                    Date of Birth <span>*</span>
                </label>

                <input type="date"
                       name="date_of_birth"
                       id="date_of_birth"
                       min="1900-01-01"
                       max="<?= e(
                           (new DateTimeImmutable(
                               'now',
                               new DateTimeZone(
                                   'America/New_York'
                               )
                           ))->format('Y-m-d')
                       ) ?>"
                       value="<?= e(
                           $values['date_of_birth']
                       ) ?>"
                       required>

            </div>

            <div class="module-field">

                <label>Patient Age</label>

                <input type="text"
                       id="patientAge"
                       placeholder="Automatically calculated"
                       readonly>

            </div>

            <div class="module-field">

                <label for="gender">
                    Gender <span>*</span>
                </label>

                <select name="gender"
                        id="gender"
                        required>

                    <?php foreach (
                        ['male', 'female', 'other', 'unknown']
                        as $gender
                    ): ?>

                        <option value="<?= e($gender) ?>"
                            <?= $values['gender'] === $gender
                                ? 'selected' : '' ?>>

                            <?= e(ucfirst($gender)) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

        </div>

    </section>

    <section class="panel patient-section">

        <div class="patient-section-heading">

            <div class="feature-icon purple">
                <i data-lucide="contact"></i>
            </div>

            <div>
                <h3>Contact Information</h3>
                <p>US contact and mailing address</p>
            </div>

        </div>

        <div class="form-grid">

            <?php

            $contactFields = [
                'phone' => ['Phone Number', 'tel', 30],
                'email' => ['Email Address', 'email', 191],
                'address' => ['Street Address', 'text', 255],
                'city' => ['City', 'text', 100],
                'zip_code' => ['ZIP Code', 'text', 10]
            ];

            ?>

            <?php foreach (
                $contactFields as $key => $field
            ): ?>

                <div class="module-field">

                    <label for="<?= e($key) ?>">
                        <?= e($field[0]) ?>
                    </label>

                    <input type="<?= e($field[1]) ?>"
                           name="<?= e($key) ?>"
                           id="<?= e($key) ?>"
                           maxlength="<?= (int) $field[2] ?>"
                           value="<?= e($values[$key]) ?>">

                </div>

            <?php endforeach; ?>

            <div class="module-field">

                <label for="state">US State</label>

                <select name="state" id="state">

                    <option value="">Select State</option>

                    <?php foreach (usStates() as $state): ?>

                        <option value="<?= e($state) ?>"
                            <?= $values['state'] === $state
                                ? 'selected' : '' ?>>

                            <?= e($state) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="module-field">

                <label>Country</label>

                <input type="text"
                       value="United States"
                       readonly>

            </div>

        </div>

    </section>

    <div class="form-actions">

        <a href="index.php" class="secondary-btn">
            Cancel
        </a>

        <button type="submit"
                class="primary-btn"
                <?= !$practices ? 'disabled' : '' ?>>

            <i data-lucide="save"></i>

            <?= $isEdit
                ? 'Update Patient'
                : 'Register Patient' ?>

        </button>

    </div>

</form>

<script src="<?= BASE_URL ?>assets/js/patients.js"></script>

<?php require __DIR__ . '/footer.php'; ?>