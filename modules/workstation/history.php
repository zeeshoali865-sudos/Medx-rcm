<?php

declare(strict_types=1);

require_once __DIR__ .
    '/../../config/bucket-functions.php';

wbAccess();

header('Cache-Control: no-store');

$claimId = (int)($_GET['id'] ?? 0);

$claim = wbClaim($claimId);

if (!$claim) {
    http_response_code(404);
    exit('Claim not found.');
}

$history = wbHistory($claimId);

$pageTitle = 'Work Bucket History';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet"
href="<?= BASE_URL ?>assets/css/workstation.css">

<link rel="stylesheet"
href="<?= BASE_URL ?>assets/css/buckets.css">

<div class="ws-workspace">

    <section class="ws-hero">

        <div class="ws-eyebrow">
            MEDX SOFT / ACTIVITY TRACKING
        </div>

        <h1>Work Bucket History</h1>

        <p>
            <?= e($claim['claim_number']) ?>
            —
            <?= e($claim['patient_name']) ?>
        </p>

        <a class="ws-button"
           href="buckets.php">

            Back to Work Buckets

        </a>

        <?php if (
            hasPermission('workstation.manage')
        ): ?>

            <a class="wb-secondary"
               href="assign.php?id=<?= $claimId ?>">

                Update Bucket

            </a>

        <?php endif; ?>

    </section>

    <?php if (isset($_GET['saved'])): ?>

        <div class="wb-success">
            Work bucket updated successfully.
        </div>

    <?php endif; ?>

    <section class="ws-panel">

        <div class="ws-heading">

            <h2>Workflow Activity</h2>

            <span class="ws-tag">
                <?= count($history) ?> Recent Records
            </span>

        </div>

        <?php if (!$history): ?>

            <div class="ws-empty">

                <h3>No manual activity recorded</h3>

                <p>
                    This claim may be classified
                    automatically.
                </p>

            </div>

        <?php endif; ?>

        <div class="wb-timeline">

            <?php foreach ($history as $item): ?>

                <article class="wb-event">

                    <div class="wb-event-dot"></div>

                    <div class="wb-event-body">

                        <div class="wb-event-header">

                            <strong>

                                <?= e(
                                    $item['previous_bucket']
                                    ?? 'Initial Assignment'
                                ) ?>

                                →

                                <?= e($item['new_bucket']) ?>

                            </strong>

                            <span class="ws-tag">

                                <?= e(
                                    $item['employee_name']
                                ) ?>

                            </span>

                        </div>

                        <p>
                            <?= nl2br(e(
                                $item['notes'] ?? ''
                            )) ?>
                        </p>

                        <small>

                            <?= e(
                                gmdate(
                                    'm/d/Y h:i A',
                                    strtotime(
                                        $item['created_at'] . ' UTC'
                                    )
                                )
                            ) ?>

                            UTC

                        </small>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    </section>

</div>

<?php
require __DIR__ . '/../../includes/footer.php';
?>