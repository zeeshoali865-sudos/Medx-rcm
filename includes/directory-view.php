<?php require __DIR__ . '/header.php'; ?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<section class="welcome-section">

    <div>

        <div class="eyebrow">
            USA PRACTICE MANAGEMENT
        </div>

        <h1><?= e($singular) ?> Management</h1>

        <p>
            <?= $isPractice
                ? 'Manage healthcare clients and billing practices.'
                : 'Manage rendering providers and professional details.'
            ?>
        </p>

    </div>

    <?php if ($canCreate): ?>

        <a class="primary-btn"
           href="<?= e($moduleUrl) ?>?add=1">

            <i data-lucide="plus"></i>

            Add <?= e($singular) ?>

        </a>

    <?php endif; ?>

</section>

<div class="directory-stats">

    <?php

    $cards = [
        [
            'label' => 'Total ' . $pageTitle,
            'value' => $stats['total'],
            'icon' => $isPractice
                ? 'building-2' : 'stethoscope',
            'color' => 'blue'
        ],
        [
            'label' => 'Active ' . $pageTitle,
            'value' => $stats['active'],
            'icon' => 'check-circle',
            'color' => 'green'
        ],
        [
            'label' => 'Inactive ' . $pageTitle,
            'value' => $stats['inactive'],
            'icon' => 'pause-circle',
            'color' => 'amber'
        ]
    ];

    ?>

    <?php foreach ($cards as $card): ?>

        <article class="metric-card">

            <div class="feature-icon <?= e(
                $card['color']
            ) ?>">

                <i data-lucide="<?= e(
                    $card['icon']
                ) ?>"></i>

            </div>

            <p><?= e($card['label']) ?></p>

            <h2 class="counter"
                data-target="<?= (int) $card['value'] ?>">

                <?= (int) $card['value'] ?>

            </h2>

        </article>

    <?php endforeach; ?>

</div>

<?php if ($success): ?>

    <div class="module-alert success-alert"
         role="status">

        <i data-lucide="check-circle"></i>

        <?= e($success) ?>

    </div>

<?php endif; ?>

<?php if ($showForm): ?>

    <section class="panel directory-form">

        <div class="panel-heading">

            <div>

                <h3>

                    <?= $editId
                        ? 'Edit' : 'Add New' ?>

                    <?= e($singular) ?>

                </h3>

                <p>
                    Enter USA medical billing information.
                </p>

            </div>

            <a href="<?= e($moduleUrl) ?>"
               class="icon-button"
               aria-label="Close form">

                <i data-lucide="x"></i>

            </a>

        </div>

        <?php if ($errors): ?>

            <div class="module-alert error-alert"
                 role="alert">

                <div>

                    <strong>
                        Please correct the following:
                    </strong>

                    <ul>

                        <?php foreach ($errors as $error): ?>

                            <li><?= e($error) ?></li>

                        <?php endforeach; ?>

                    </ul>

                </div>

            </div>

        <?php endif; ?>

        <?php if (
            !$isPractice &&
            !$practiceOptions
        ): ?>

            <div class="module-alert error-alert">

                An active assigned practice is required
                before saving a provider.

            </div>

        <?php endif; ?>

        <form method="POST"
              action="<?= e($moduleUrl) ?>">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e(
                       $_SESSION['csrf_token']
                   ) ?>">

            <input type="hidden"
                   name="record_id"
                   value="<?= (int) $editId ?>">

            <div class="form-grid">

                <?php foreach (
                    $fields as $name => $field
                ): ?>

                    <div class="module-field">

                        <label for="<?= e($name) ?>">

                            <?= e($field['label']) ?>

                            <?php if (
                                !empty($field['required'])
                            ): ?>

                                <span>*</span>

                            <?php endif; ?>

                        </label>

                        <?php if (
                            isset($field['options'])
                        ): ?>

                            <select
                                id="<?= e($name) ?>"
                                name="<?= e($name) ?>"
                                <?= !empty(
                                    $field['required']
                                ) ? 'required' : '' ?>>

                                <option value="">
                                    Select option
                                </option>

                                <?php foreach (
                                    $field['options']
                                    as $key => $label
                                ): ?>

                                    <option
                                        value="<?= e($key) ?>"
                                        <?= (string) $values[$name]
                                            === (string) $key
                                            ? 'selected' : '' ?>>

                                        <?= e($label) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        <?php else: ?>

                            <input
                                type="<?= e(
                                    $field['type'] ?? 'text'
                                ) ?>"
                                id="<?= e($name) ?>"
                                name="<?= e($name) ?>"
                                maxlength="<?= (int) (
                                    $field['max'] ?? 255
                                ) ?>"
                                value="<?= e($values[$name]) ?>"
                                placeholder="<?= e(
                                    $field['label']
                                ) ?>"
                                <?= !empty(
                                    $field['required']
                                ) ? 'required' : '' ?>>

                        <?php endif; ?>

                        <?php if (
                            in_array(
                                $name,
                                ['npi', 'organization_npi'],
                                true
                            )
                        ): ?>

                            <small>
                                10-digit NPI with checksum
                                validation.
                            </small>

                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            </div>

            <div class="form-actions">

                <a href="<?= e($moduleUrl) ?>"
                   class="secondary-btn">

                    Cancel

                </a>

                <button type="submit"
                        class="primary-btn"
                        <?= !$isPractice &&
                            !$practiceOptions
                            ? 'disabled' : '' ?>>

                    <i data-lucide="save"></i>

                    Save <?= e($singular) ?>

                </button>

            </div>

        </form>

    </section>

<?php endif; ?>

<section class="panel directory-table">

    <div class="panel-heading">

        <div>

            <h3><?= e($singular) ?> Directory</h3>

            <p>
                Search and manage authorized records
            </p>

        </div>

        <span class="record-count">

            <?= count($records) ?> displayed

        </span>

    </div>

    <form method="GET" class="filter-bar">

        <div class="search-field">

            <i data-lucide="search"></i>

            <input type="search"
                   name="search"
                   maxlength="100"
                   placeholder="Search <?= e(
                       strtolower($pageTitle)
                   ) ?>..."
                   value="<?= e($search) ?>">

        </div>

        <select name="status"
                aria-label="Filter status">

            <option value="">All Statuses</option>

            <option value="active"
                <?= $statusFilter === 'active'
                    ? 'selected' : '' ?>>

                Active

            </option>

            <option value="inactive"
                <?= $statusFilter === 'inactive'
                    ? 'selected' : '' ?>>

                Inactive

            </option>

        </select>

        <button class="primary-btn" type="submit">

            <i data-lucide="list-filter"></i>

            Filter

        </button>

        <a class="secondary-btn"
           href="<?= e($moduleUrl) ?>">

            Reset

        </a>

    </form>

    <div class="table-responsive">

        <table class="data-table">

            <thead>

                <tr>

                    <th><?= e($singular) ?></th>

                    <th>NPI</th>

                    <th>Specialty</th>

                    <th>
                        <?= $isPractice
                            ? 'Location' : 'Practice' ?>
                    </th>

                    <th>Status</th>

                    <th>Action</th>

                </tr>

            </thead>

            <tbody>

                <?php foreach ($records as $record): ?>

                    <?php

                    $name = $isPractice
                        ? $record['practice_name']
                        : trim(
                            $record['first_name'] . ' ' .
                            $record['last_name'] . ' ' .
                            ($record['credentials'] ?? '')
                        );

                    $npi = $isPractice
                        ? $record['organization_npi']
                        : $record['npi'];

                    $location = $isPractice
                        ? trim(
                            ($record['city'] ?? '') . ' ' .
                            ($record['state'] ?? '')
                        )
                        : $record['practice_name'];

                    ?>

                    <tr>

                        <td>

                            <div class="record-name">

                                <div class="feature-icon blue">

                                    <i data-lucide="<?= $isPractice
                                        ? 'building-2'
                                        : 'stethoscope' ?>"></i>

                                </div>

                                <div>

                                    <strong>
                                        <?= e($name) ?>
                                    </strong>

                                    <small>

                                        <?= e(
                                            $isPractice
                                            ? $record['practice_code']
                                            : 'PRV-' . str_pad(
                                                (string) $record['id'],
                                                5,
                                                '0',
                                                STR_PAD_LEFT
                                            )
                                        ) ?>

                                    </small>

                                </div>

                            </div>

                        </td>

                        <td><?= e($npi ?: '—') ?></td>

                        <td>
                            <?= e(
                                $record['specialty'] ?: '—'
                            ) ?>
                        </td>

                        <td><?= e($location ?: '—') ?></td>

                        <td>

                            <span class="status-tag <?= e(
                                $record['status']
                            ) ?>">

                                <?= e(ucfirst(
                                    $record['status']
                                )) ?>

                            </span>

                        </td>

                        <td>

                            <a class="edit-btn"
                               href="<?= e($moduleUrl) ?>?edit=<?= (int) $record['id'] ?>">

                                <i data-lucide="pencil"></i>

                                Edit

                            </a>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$records): ?>

                    <tr>

                        <td colspan="6">

                            <div class="empty-state">

                                <div class="empty-icon">

                                    <i data-lucide="folder-open"></i>

                                </div>

                                <h4>No records found</h4>

                                <p>
                                    Add a record or change
                                    your search filters.
                                </p>

                            </div>

                        </td>

                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

<section class="security-banner">

    <i data-lucide="shield-check"></i>

    <div>

        <strong>
            <?= $isPractice
                ? 'USA Practice Directory'
                : 'Provider NPI Validation' ?>
        </strong>

        <p>
            NPI checksum validation is enabled.
            Registry verification is not connected.
            Use synthetic records until production onboarding is complete.
        </p>

    </div>

</section>

<?php require __DIR__ . '/footer.php'; ?>