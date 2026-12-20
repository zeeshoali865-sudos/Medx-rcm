<?php

require_once __DIR__ . '/../../config/denial-functions.php';

[$scope, $params] = patientScope('d');

$appeals = claimQuery("
    SELECT a.*,
           d.denial_number,
           c.claim_number
    FROM denial_appeals a
    INNER JOIN denials d
        ON d.id = a.denial_id
        AND d.organization_id = a.organization_id
    INNER JOIN claims c
        ON c.id = d.claim_id
        AND c.organization_id = d.organization_id
    WHERE $scope
    ORDER BY a.id DESC
    LIMIT 200
", $params)->fetchAll();

$pageTitle = 'Appeal Management';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/denials.css">

<div class="denial-hero">

    <div>
        <span class="denial-eyebrow">APPEAL OPERATIONS</span>
        <h1>Appeal Management</h1>
        <p>Track appeal preparation and simulated payer responses.</p>
    </div>

    <a href="index.php" class="secondary-btn">Back to Denials</a>

</div>

<div class="denial-notice">

    Test simulation. No appeal is transmitted to an actual payer.

</div>

<div class="denial-panel">

    <h2>Appeal Register</h2>

    <div class="table-responsive">

        <table class="data-table">

            <thead>
                <tr>
                    <th>Appeal ID</th>
                    <th>Denial</th>
                    <th>Claim</th>
                    <th>Level</th>
                    <th>Submission Date</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($appeals as $a): ?>

                    <tr>

                        <td class="denial-code">
                            <?= e($a['appeal_number']) ?>
                        </td>

                        <td><?= e($a['denial_number']) ?></td>

                        <td><?= e($a['claim_number']) ?></td>

                        <td><?= e(denialLabel($a['appeal_level'])) ?></td>

                        <td><?= usDate($a['submission_date']) ?></td>

                        <td><?= e(denialLabel($a['status'])) ?></td>

                        <td>
                            <a class="edit-btn"
                               href="appeal-view.php?id=<?= (int)$a['id'] ?>">
                                View
                            </a>
                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$appeals): ?>

                    <tr>
                        <td colspan="7">No appeals recorded.</td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>