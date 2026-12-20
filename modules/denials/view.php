<?php

require_once __DIR__ . '/../../config/denial-functions.php';

$id = (int)($_GET['id'] ?? 0);

$d = getDenial($id);

if (!$d) {
    http_response_code(404);
    exit('Denial not found.');
}

$recovered = denialRecoveryAmount($id);

$remaining = max(
    0,
    paymentCents($d['denial_amount']) -
    $recovered -
    paymentCents($d['written_off_amount'])
);

$priority = denialPriority(
    $remaining,
    $d['denial_date'],
    $d['appeal_deadline'],
    $d['default_priority'] ?? 'medium',
    $d['timezone']
);

$history = claimQuery("
    SELECT h.*, u.full_name
    FROM denial_history h
    INNER JOIN users u
        ON u.id = h.changed_by
    WHERE h.organization_id = ?
      AND h.denial_id = ?
    ORDER BY h.id DESC
", [$d['organization_id'], $id])->fetchAll();

$pageTitle = 'Denial Details';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/modules.css">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/denials.css">

<div class="denial-hero">

    <div>

        <span class="denial-eyebrow">DENIAL INTELLIGENCE PROFILE</span>

        <h1><?= e($d['denial_number']) ?></h1>

        <p>
            <?= e($d['patient_name']) ?> |
            <?= e($d['claim_number']) ?>
        </p>

    </div>

    <a href="index.php" class="secondary-btn">Back to Denials</a>

</div>

<div class="denial-stats">

    <?php foreach ([
        'Denied Amount' => paymentMoney($d['denial_amount']),
        'Recovered Amount' => paymentMoney($recovered / 100),
        'Outstanding' => paymentMoney($remaining / 100),
        'Priority Score' => $priority['score'] . '/100'
    ] as $label => $value): ?>

        <div class="denial-stat">

            <span><?= e($label) ?></span>

            <h2><?= e($value) ?></h2>

        </div>

    <?php endforeach; ?>

</div>

<div class="denial-panel">

    <h2>Recovery Priority Assessment</h2>

    <div class="denial-score-layout">

        <div class="denial-score-ring"
             style="--score:<?= (int)$priority['score'] ?>">

            <div>

                <strong><?= (int)$priority['score'] ?></strong>

                <span>PRIORITY</span>

            </div>

        </div>

        <div>

            <span class="denial-badge <?= e($priority['priority']) ?>">
                <?= e(denialLabel($priority['priority'])) ?> Priority
            </span>

            <p>Denial Age: <?= (int)$priority['age'] ?> days</p>

            <p>Appeal Deadline: <?= usDate($d['appeal_deadline']) ?></p>

            <?php if ($priority['days'] === null): ?>

                <p class="denial-amber">
                    Appeal deadline requires verification.
                </p>

            <?php elseif ($priority['days'] < 0): ?>

                <p class="denial-red">
                    Deadline overdue by <?= abs($priority['days']) ?> days.
                </p>

            <?php else: ?>

                <p>
                    <?= (int)$priority['days'] ?> days until deadline.
                </p>

            <?php endif; ?>

        </div>

    </div>

</div>

<div class="denial-panel">

    <h2>Denial Information</h2>

    <div class="denial-analysis-grid">

        <?php foreach ([
            'Denial Code' => $d['group_code'] . '-' . $d['reason_code'],
            'Category' => $d['category_name'],
            'Practice' => $d['practice_name'],
            'Status' => denialLabel($d['status']),
            'Denial Date' => usDate($d['denial_date']),
            'Payer Reference' => $d['payer_reference'] ?: 'Not provided',
            'Next Follow-up' => usDate($d['next_followup_date']),
            'Responsible Department' => denialLabel(
                $d['responsible_team'] ?? 'ar_specialist'
            )
        ] as $label => $value): ?>

            <div>

                <span><?= e($label) ?></span>

                <p><?= e($value) ?></p>

            </div>

        <?php endforeach; ?>

    </div>

    <p><?= nl2br(e($d['denial_description'])) ?></p>

</div>

<div class="denial-panel denial-intelligence">

    <h2>
        <i data-lucide="brain-circuit"></i>
        Intelligent Correction Recommendations
    </h2>

    <div class="denial-analysis-grid">

        <div>
            <span>Potential Root Cause</span>
            <p><?= e($d['root_cause']) ?></p>
        </div>

        <div>
            <span>Recommended Action</span>
            <p><?= e($d['recommended_action']) ?></p>
        </div>

        <div>
            <span>Prevention Strategy</span>
            <p><?= e($d['prevention_tip']) ?></p>
        </div>

    </div>

</div>

<div class="denial-panel">

    <h2>Recovery Actions</h2>

    <div class="denial-actions">

        <a href="edit.php?id=<?= $id ?>" class="secondary-btn">
            Update Workflow
        </a>

        <a href="appeal-create.php?id=<?= $id ?>" class="primary-btn">
            Prepare Appeal
        </a>

        <a href="followups.php?id=<?= $id ?>" class="secondary-btn">
            Follow-up Tasks
        </a>

        <a href="recovery.php?id=<?= $id ?>" class="primary-btn">
            Allocate Recovery
        </a>

        <a href="../claims/view.php?id=<?= (int)$d['claim_id'] ?>"
           class="secondary-btn">
            View Claim
        </a>

    </div>

</div>

<div class="denial-panel">

    <h2>Activity Timeline</h2>

    <?php foreach ($history as $event): ?>

        <div class="denial-timeline">

            <div class="denial-timeline-dot"></div>

            <div>

                <strong><?= e(denialLabel($event['action'])) ?></strong>

                <p><?= e($event['remarks']) ?></p>

                <small>
                    <?= e($event['full_name']) ?> |
                    <?= e($event['created_at']) ?> UTC
                </small>

            </div>

        </div>

    <?php endforeach; ?>

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>