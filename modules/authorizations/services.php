<?php

declare(strict_types=1);

require_once __DIR__
    . '/../../config/authorization-functions.php';

global $pdo;

requirePermission('authorizations.view');

$auUser = requireLogin();

$auManage = hasPermission('authorizations.manage');

$auId = (int) ($_GET['id'] ?? 0);

$auRecord = $auId ? auGet($auId) : null;

$auPatient = $auRecord
    ? paPatient((int) $auRecord['patient_id'])
    : null;

$auError = '';

$auSuccess = $_SESSION['au_service_success'] ?? '';

unset($_SESSION['au_service_success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    requirePermission('authorizations.manage');

    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    if (!$auRecord || !$auPatient) {
        http_response_code(404);
        exit('Authorization not found.');
    }

    try {

        $codeId = (int) ($_POST['procedure_code_id'] ?? 0);

        $requested = filter_var(
            $_POST['requested_units'] ?? '',
            FILTER_VALIDATE_INT,
            ['options' => [
                'min_range' => 1,
                'max_range' => 100000
            ]]
        );

        $approved = filter_var(
            $_POST['approved_units'] ?? '',
            FILTER_VALIDATE_INT,
            ['options' => [
                'min_range' => 0,
                'max_range' => 100000
            ]]
        );

        $notes = trim((string) ($_POST['notes'] ?? ''));

        if (
            $requested === false ||
            $approved === false ||
            $approved > $requested
        ) {
            throw new RuntimeException(
                'Invalid requested or approved units.'
            );
        }

        if (mb_strlen($notes) > 1000) {
            throw new RuntimeException(
                'Notes cannot exceed 1000 characters.'
            );
        }

        $pdo->beginTransaction();

        $locked = auGet($auId, true);

        if (!in_array(
            $locked['status'],
            [
                'draft',
                'pending',
                'approved',
                'partially_approved'
            ],
            true
        )) {
            throw new RuntimeException(
                'This authorization cannot be modified.'
            );
        }

        if (
            $approved > 0 &&
            !in_array(
                $locked['status'],
                ['approved', 'partially_approved'],
                true
            )
        ) {
            throw new RuntimeException(
                'Approved units require an approved authorization.'
            );
        }

        $code = paQuery(
            "SELECT id, code, description
             FROM medical_codes
             WHERE id = ?
             AND organization_id = ?
             AND code_type IN ('cpt', 'hcpcs')
             AND status = 'active'",
            [
                $codeId,
                $auUser['organization_id']
            ]
        )->fetch();

        if (!$code) {
            throw new RuntimeException(
                'Select a valid procedure code.'
            );
        }

        $existing = paQuery(
            "SELECT id
             FROM authorization_services
             WHERE organization_id = ?
             AND authorization_id = ?
             AND procedure_code_id = ?",
            [
                $auUser['organization_id'],
                $auId,
                $codeId
            ]
        )->fetch();

        if ($existing) {
            throw new RuntimeException(
                'This procedure is already mapped.'
            );
        }

        paQuery(
            "INSERT INTO authorization_services (
                organization_id,
                practice_id,
                patient_id,
                authorization_id,
                procedure_code_id,
                requested_units,
                approved_units,
                notes
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $auUser['organization_id'],
                $auRecord['practice_id'],
                $auRecord['patient_id'],
                $auId,
                $codeId,
                $requested,
                $approved,
                $notes ?: null
            ]
        );

        paTimelineAdd(
            $auPatient,
            'authorization',
            'Authorization Procedure Mapped',
            $code['code'] . ' mapped to authorization.',
            'authorizations',
            $auId
        );

        paQuery(
            "INSERT INTO activity_logs (
                organization_id,
                user_id,
                action,
                module,
                record_id,
                description,
                ip_address
            ) VALUES (?, ?, ?, ?, ?, ?, ?)",
            [
                $auUser['organization_id'],
                $auUser['id'],
                'procedure_mapped',
                'authorizations',
                $auId,
                'Procedure ' . $code['code'] . ' mapped.',
                $_SERVER['REMOTE_ADDR'] ?? null
            ]
        );

        $pdo->commit();

        $_SESSION['au_service_success'] =
            'Procedure mapped successfully.';

        header('Location: services.php?id=' . $auId);
        exit;

    } catch (Throwable $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($ex instanceof PDOException) {

            error_log($ex->getMessage());

            $auError = 'Database operation failed.';

        } else {

            $auError = $ex instanceof RuntimeException
                ? $ex->getMessage()
                : 'Unable to map procedure.';
        }
    }
}

$auOptions = auList();

$auCodes = [];

$auServices = [];

$auUsage = [];

$auTotals = [
    'approved' => 0,
    'reserved' => 0,
    'consumed' => 0,
    'remaining' => 0
];

$auValidity = 'Not Selected';

$auValidityColor = 'blue';

if ($auRecord) {

    $auCodes = paQuery(
        "SELECT id, code, description, code_type
         FROM medical_codes
         WHERE organization_id = ?
         AND code_type IN ('cpt', 'hcpcs')
         AND status = 'active'
         ORDER BY code_type, code",
        [$auUser['organization_id']]
    )->fetchAll();

    $auServices = paQuery(
        "SELECT s.*,
                c.code,
                c.description,
                c.code_type,

                COALESCE((
                    SELECT SUM(u.used_units)
                    FROM authorization_usage u
                    WHERE u.organization_id = s.organization_id
                    AND u.practice_id = s.practice_id
                    AND u.patient_id = s.patient_id
                    AND u.authorization_id = s.authorization_id
                    AND u.authorization_service_id = s.id
                    AND u.status = 'consumed'
                ), 0) AS consumed_units,

                COALESCE((
                    SELECT SUM(u.used_units)
                    FROM authorization_usage u
                    WHERE u.organization_id = s.organization_id
                    AND u.practice_id = s.practice_id
                    AND u.patient_id = s.patient_id
                    AND u.authorization_id = s.authorization_id
                    AND u.authorization_service_id = s.id
                    AND u.status = 'reserved'
                ), 0) AS reserved_units

         FROM authorization_services s

         INNER JOIN medical_codes c
            ON c.id = s.procedure_code_id
            AND c.organization_id = s.organization_id

         WHERE s.organization_id = ?
         AND s.practice_id = ?
         AND s.patient_id = ?
         AND s.authorization_id = ?

         ORDER BY s.id DESC",
        [
            ...paParams($auPatient),
            $auId
        ]
    )->fetchAll();

    foreach ($auServices as &$service) {

        $approved = (int) $service['approved_units'];

        $reserved = (int) $service['reserved_units'];

        $consumed = (int) $service['consumed_units'];

        $service['remaining_units'] =
            $approved - $reserved - $consumed;

        $auTotals['approved'] += $approved;

        $auTotals['reserved'] += $reserved;

        $auTotals['consumed'] += $consumed;

        $auTotals['remaining'] +=
            max(0, $service['remaining_units']);
    }

    unset($service);

    $auUsage = paQuery(
        "SELECT u.*,
                c.claim_number,
                m.code
         FROM authorization_usage u

         INNER JOIN claims c
            ON c.id = u.claim_id
            AND c.organization_id = u.organization_id
            AND c.practice_id = u.practice_id
            AND c.patient_id = u.patient_id

         INNER JOIN authorization_services s
            ON s.id = u.authorization_service_id
            AND s.organization_id = u.organization_id
            AND s.practice_id = u.practice_id
            AND s.patient_id = u.patient_id
            AND s.authorization_id = u.authorization_id

         INNER JOIN medical_codes m
            ON m.id = s.procedure_code_id
            AND m.organization_id = s.organization_id

         WHERE u.organization_id = ?
         AND u.practice_id = ?
         AND u.patient_id = ?
         AND u.authorization_id = ?

         ORDER BY u.id DESC
         LIMIT 200",
        [
            ...paParams($auPatient),
            $auId
        ]
    )->fetchAll();

    $timezone = paQuery(
        "SELECT timezone
         FROM practices
         WHERE organization_id = ?
         AND id = ?",
        [
            $auUser['organization_id'],
            $auRecord['practice_id']
        ]
    )->fetchColumn();

    try {

        $tz = new DateTimeZone(
            $timezone ?: 'America/New_York'
        );

    } catch (Throwable $ex) {

        $tz = new DateTimeZone('America/New_York');
    }

    $today = (new DateTimeImmutable(
        'now',
        $tz
    ))->format('Y-m-d');

    if (!in_array(
        $auRecord['status'],
        ['approved', 'partially_approved'],
        true
    )) {

        $auValidity = auLabel($auRecord['status']);

        $auValidityColor = 'amber';

    } elseif (
        !$auRecord['effective_date'] ||
        !$auRecord['expiration_date']
    ) {

        $auValidity = 'Missing Validity Dates';

        $auValidityColor = 'red';

    } elseif (
        $auRecord['expiration_date'] < $today
    ) {

        $auValidity = 'Expired';

        $auValidityColor = 'red';

    } elseif (
        $auRecord['effective_date'] > $today
    ) {

        $auValidity = 'Not Yet Effective';

        $auValidityColor = 'amber';

    } elseif (
        $auServices &&
        $auTotals['remaining'] <= 0
    ) {

        $auValidity = 'No Units Available';

        $auValidityColor = 'red';

    } else {

        $days = (new DateTimeImmutable($today, $tz))
            ->diff(new DateTimeImmutable(
                $auRecord['expiration_date'],
                $tz
            ))->days;

        if ($days <= 7) {

            $auValidity = 'Expires in ' . $days . ' day(s)';

            $auValidityColor = 'amber';

        } else {

            $auValidity = 'Within Validity Period';

            $auValidityColor = 'green';
        }
    }
}

header('Cache-Control: no-store, private');

$pageTitle = 'Authorization Services';

require __DIR__ . '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= e(BASE_URL) ?>assets/css/documents.css">

<link rel="stylesheet"
      href="<?= e(BASE_URL) ?>assets/css/document-management.css">

<div class="doc-workspace">

    <a class="doc-back" href="index.php">

        <i data-lucide="arrow-left"></i>

        Back to Authorization Center

    </a>

    <section class="doc-hero">

        <div class="doc-icon">
            <i data-lucide="shield-check"></i>
        </div>

        <div class="dm-hero-info">

            <small>AUTHORIZATION INTELLIGENCE</small>

            <h1>Authorized Procedures</h1>

            <p>
                CPT / HCPCS mapping and utilization tracking
            </p>

        </div>

        <span class="dm-badge dm-blue">
            Simulation
        </span>

    </section>

    <?php if ($auSuccess): ?>

        <div class="dm-success">
            <?= e($auSuccess) ?>
        </div>

    <?php endif; ?>

    <?php if ($auError): ?>

        <div class="doc-error">
            <?= e($auError) ?>
        </div>

    <?php endif; ?>

    <section class="doc-panel">

        <div class="dm-heading">

            <div>
                <h2>Select Authorization</h2>
                <p>Choose an existing authorization record</p>
            </div>

            <i data-lucide="search"></i>

        </div>

        <form method="GET" class="doc-form">

            <div class="doc-field">

                <label>Authorization Record</label>

                <select name="id" required>

                    <option value="">
                        Select Authorization
                    </option>

                    <?php foreach ($auOptions as $option): ?>

                        <option
                            value="<?= (int) $option['id'] ?>"
                            <?= $auId === (int) $option['id']
                                ? 'selected' : '' ?>>

                            <?= e(
                                $option['first_name']
                                . ' '
                                . $option['last_name']
                                . ' — '
                                . (
                                    $option['authorization_number']
                                    ?: $option['authorization_reference']
                                )
                            ) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="doc-actions">

                <button class="doc-btn doc-primary"
                        type="submit">

                    <i data-lucide="search"></i>
                    Load Authorization

                </button>

            </div>

        </form>

    </section>

    <?php if ($auRecord): ?>

        <section class="doc-panel">

            <div class="dm-heading">

                <div>

                    <h2>

                        <?= e(
                            $auRecord['authorization_number']
                            ?: $auRecord['authorization_reference']
                        ) ?>

                    </h2>

                    <p>

                        <?= e(
                            $auPatient['first_name']
                            . ' '
                            . $auPatient['last_name']
                        ) ?>

                    </p>

                </div>

                <span class="dm-badge dm-<?= e($auValidityColor) ?>">

                    <?= e($auValidity) ?>

                </span>

            </div>

            <div class="doc-details">

                <div>

                    <small>Effective Date</small>

                    <strong>

                        <?= e(usDate(
                            $auRecord['effective_date']
                        )) ?>

                    </strong>

                </div>

                <div>

                    <small>Expiration Date</small>

                    <strong>

                        <?= e(usDate(
                            $auRecord['expiration_date']
                        )) ?>

                    </strong>

                </div>

                <div>

                    <small>Authorization Status</small>

                    <strong>

                        <?= e(auLabel(
                            $auRecord['status']
                        )) ?>

                    </strong>

                </div>

            </div>

        </section>

        <div class="dm-metrics">

            <?php

            $cards = [
                ['Approved Units', 'approved', 'shield-check'],
                ['Reserved Units', 'reserved', 'clock'],
                ['Consumed Units', 'consumed', 'check-circle'],
                ['Remaining Units', 'remaining', 'activity']
            ];

            foreach ($cards as $card):
            ?>

                <article class="dm-metric">

                    <i data-lucide="<?= e($card[2]) ?>"></i>

                    <small><?= e($card[0]) ?></small>

                    <strong>
                        <?= $auTotals[$card[1]] ?>
                    </strong>

                </article>

            <?php endforeach; ?>

        </div>

        <?php if (
            $auManage &&
            in_array(
                $auRecord['status'],
                [
                    'draft',
                    'pending',
                    'approved',
                    'partially_approved'
                ],
                true
            )
        ): ?>

            <section class="doc-panel">

                <div class="dm-heading">

                    <div>

                        <h2>Add Authorized Procedure</h2>

                        <p>
                            Map CPT or HCPCS codes
                        </p>

                    </div>

                    <i data-lucide="plus-circle"></i>

                </div>

                <form method="POST" class="doc-form">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e($_SESSION['csrf_token']) ?>">

                    <div class="doc-grid">

                        <div class="doc-field">

                            <label>Procedure Code *</label>

                            <select name="procedure_code_id"
                                    required>

                                <option value="">
                                    Select Procedure
                                </option>

                                <?php foreach ($auCodes as $code): ?>

                                    <option value="<?= (int) $code['id'] ?>">

                                        <?= e(
                                            strtoupper($code['code_type'])
                                            . ' — '
                                            . $code['code']
                                            . ' — '
                                            . $code['description']
                                        ) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="doc-field">

                            <label>Requested Units *</label>

                            <input type="number"
                                   name="requested_units"
                                   min="1"
                                   max="100000"
                                   value="1"
                                   required>

                        </div>

                        <div class="doc-field">

                            <label>Approved Units *</label>

                            <input type="number"
                                   name="approved_units"
                                   min="0"
                                   max="100000"
                                   value="0"
                                   required>

                        </div>

                    </div>

                    <div class="doc-field">

                        <label>Notes</label>

                        <textarea name="notes"
                                  rows="3"
                                  maxlength="1000"
                                  placeholder="Authorization service details"></textarea>

                    </div>

                    <div class="doc-actions">

                        <button type="submit"
                                class="doc-btn doc-primary">

                            <i data-lucide="link"></i>
                            Map Procedure

                        </button>

                    </div>

                </form>

            </section>

        <?php endif; ?>

        <section class="doc-panel">

            <div class="dm-heading">

                <div>

                    <h2>Authorized Procedure List</h2>

                    <p>Approved units and utilization</p>

                </div>

                <i data-lucide="clipboard-list"></i>

            </div>

            <?php if (!$auServices): ?>

                <div class="dm-empty">
                    No procedures mapped yet.
                </div>

            <?php else: ?>

                <div class="dm-table-wrap">

                    <table class="dm-table">

                        <thead>

                            <tr>
                                <th>Code</th>
                                <th>Description</th>
                                <th>Requested</th>
                                <th>Approved</th>
                                <th>Reserved</th>
                                <th>Consumed</th>
                                <th>Remaining</th>
                                <th>Utilization</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($auServices as $service): ?>

                                <?php

                                $approved =
                                    (int) $service['approved_units'];

                                $used =
                                    (int) $service['consumed_units'];

                                $percent = $approved > 0
                                    ? round($used / $approved * 100)
                                    : 0;

                                ?>

                                <tr>

                                    <td>

                                        <span class="dm-badge dm-blue">

                                            <?= e($service['code']) ?>

                                        </span>

                                    </td>

                                    <td>
                                        <?= e($service['description']) ?>
                                    </td>

                                    <td>
                                        <?= (int) $service['requested_units'] ?>
                                    </td>

                                    <td>
                                        <?= $approved ?>
                                    </td>

                                    <td>
                                        <?= (int) $service['reserved_units'] ?>
                                    </td>

                                    <td>
                                        <?= $used ?>
                                    </td>

                                    <td>

                                        <span class="dm-badge dm-<?= $service['remaining_units'] > 0 ? 'green' : 'red' ?>">

                                            <?= (int) $service['remaining_units'] ?>

                                        </span>

                                    </td>

                                    <td>

                                        <progress
                                            max="100"
                                            value="<?= min(100, $percent) ?>">
                                        </progress>

                                        <?= $percent ?>%

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>

        <section class="doc-panel">

            <div class="dm-heading">

                <div>

                    <h2>Authorization Usage History</h2>

                    <p>Claim-based utilization records</p>

                </div>

                <i data-lucide="history"></i>

            </div>

            <?php if (!$auUsage): ?>

                <div class="dm-empty">

                    <h3>No Utilization Recorded</h3>

                    <p>
                        Claim-linked usage records will appear here.
                    </p>

                </div>

            <?php else: ?>

                <div class="dm-table-wrap">

                    <table class="dm-table">

                        <thead>

                            <tr>
                                <th>Claim</th>
                                <th>Procedure</th>
                                <th>Service Date</th>
                                <th>Units</th>
                                <th>Status</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($auUsage as $usage): ?>

                                <tr>

                                    <td>
                                        <?= e($usage['claim_number']) ?>
                                    </td>

                                    <td>
                                        <?= e($usage['code']) ?>
                                    </td>

                                    <td>
                                        <?= e(usDate(
                                            $usage['service_date']
                                        )) ?>
                                    </td>

                                    <td>
                                        <?= (int) $usage['used_units'] ?>
                                    </td>

                                    <td>

                                        <span class="dm-badge dm-blue">

                                            <?= e(auLabel(
                                                $usage['status']
                                            )) ?>

                                        </span>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>

    <?php endif; ?>

    <div class="doc-security">

        <i data-lucide="shield-check"></i>

        Test mode only.
        Authorization records do not guarantee payer payment.

    </div>

</div>

<?php

require __DIR__ . '/../../includes/footer.php';