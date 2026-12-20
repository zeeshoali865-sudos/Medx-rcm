<?php

require_once __DIR__ .
    '/../../config/assistant-functions.php';

$user = requireLogin();

$metrics = assistantMetrics();

$health = assistantHealth($metrics);

$recommendations = assistantRecommendations($metrics);

$knowledge = assistantKnowledge();

$canViewFinancials = hasPermission('reports.view');

$canViewClaims = hasPermission('claims.view');

$canViewDenials = hasPermission('denials.manage');

$canViewAR = hasPermission('ar.manage');

$canViewPayments = hasPermission('payments.manage');

$clientData = [
    'recommendations' => array_map(
        fn($item) => [
            'title' => $item['title'],
            'description' => $item['description'],
            'action' => $item['action'],
            'priority' => $item['priority']
        ],
        $recommendations
    ),

    'financial' => $canViewFinancials ? [
        'billed' => assistantMoney($metrics['total_billed']),
        'paid' => assistantMoney($metrics['total_paid']),
        'outstanding' => assistantMoney($metrics['outstanding']),
        'adjustments' => assistantMoney($metrics['total_adjustments']),
        'score' => $health['score'],
        'label' => $health['label']
    ] : null,

    'claims' => $canViewClaims ? [
        'total' => (int)$metrics['total_claims'],
        'submitted' => (int)$metrics['submitted_claims'],
        'ready' => (int)$metrics['ready_claims'],
        'review' => (int)$metrics['review_claims'],
        'paid' => (int)$metrics['paid_claims'],
        'draft' => (int)$metrics['draft_claims']
    ] : null,

    'denials' => $canViewDenials ? [
        'open' => (int)$metrics['open_denials'],
        'urgent' => (int)$metrics['urgent_appeals'],
        'followups' => (int)$metrics['due_followups']
    ] : null,

    'ar' => $canViewAR ? [
        'insurance' =>
            assistantMoney($metrics['insurance_balance']),
        'patient' =>
            assistantMoney($metrics['patient_balance']),
        'aged' =>
            assistantMoney($metrics['aged_balance'])
    ] : null
];

$pageTitle = 'Smart RCM Assistant';

require __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/modules.css">

<link rel="stylesheet"
      href="<?= BASE_URL ?>assets/css/assistant.css">

<div class="ai-hero">

    <div class="ai-hero-content">

        <div class="ai-brand-icon">
            <i data-lucide="bot"></i>
        </div>

        <div>

            <span class="ai-eyebrow">
                MEDX INTELLIGENCE ENGINE
            </span>

            <h1>Smart RCM Assistant</h1>

            <p>
                Intelligent insights. Smarter workflows.
                Better revenue visibility.
            </p>

            <div class="ai-online">
                <span></span>
                Rule-based intelligence active
            </div>

        </div>

    </div>

    <a href="index.php" class="primary-btn">

        <i data-lucide="refresh-cw"></i>

        Refresh Intelligence

    </a>

</div>

<div class="ai-notice">

    <i data-lucide="info"></i>

    Test mode environment.
    Recommendations are generated from configured rules
    and recorded data, not external AI or live payer systems.

</div>

<div class="ai-stats">

    <?php
    $cards = [];

    $cards[] = [
        'Recommended Actions',
        count($recommendations),
        'list-checks',
        'teal'
    ];

    if ($canViewClaims) {

        $cards[] = [
            'Claims Needing Review',
            $metrics['review_claims'],
            'scan-search',
            'blue'
        ];
    }

    if ($canViewDenials) {

        $cards[] = [
            'Unresolved Denials',
            $metrics['open_denials'],
            'shield-alert',
            'red'
        ];
    }

    if ($canViewFinancials || $canViewAR) {

        $cards[] = [
            'Outstanding Revenue',
            assistantMoney($metrics['outstanding']),
            'wallet',
            'amber'
        ];
    }

    foreach ($cards as $card):
    ?>

        <div class="ai-stat">

            <div class="ai-stat-icon <?= e($card[3]) ?>">

                <i data-lucide="<?= e($card[2]) ?>"></i>

            </div>

            <span><?= e($card[0]) ?></span>

            <h2><?= e($card[1]) ?></h2>

        </div>

    <?php endforeach; ?>

</div>

<div class="ai-main-grid">

    <section class="ai-panel ai-chat-panel">

        <div class="ai-panel-heading">

            <div class="ai-heading-icon">

                <i data-lucide="messages-square"></i>

            </div>

            <div>

                <h2>MEDX Assistant</h2>

                <p>Your intelligent billing companion</p>

            </div>

            <span class="ai-live">Online</span>

        </div>

        <div class="ai-chat-messages"
             id="assistantMessages"
             role="log"
             aria-live="polite">

            <div class="ai-message bot">

                <div class="ai-avatar">
                    <i data-lucide="bot"></i>
                </div>

                <div class="ai-bubble">

                    <strong>MEDX Assistant</strong>

                    <p>
                        Hello, <?= e($user['full_name']) ?>!
                        I can help you understand your
                        revenue cycle, review claims,
                        identify denials and prioritize
                        your daily work.
                    </p>

                    <p>
                        Select a quick question below
                        or enter your own billing question.
                    </p>

                </div>

            </div>

        </div>

        <div class="ai-quick-questions">

            <?php if ($canViewClaims): ?>

                <button type="button"
                        data-question="Analyze my claims">

                    Analyze Claims

                </button>

            <?php endif; ?>

            <?php if ($canViewDenials): ?>

                <button type="button"
                        data-question="Review my denials">

                    Review Denials

                </button>

            <?php endif; ?>

            <?php if ($canViewFinancials): ?>

                <button type="button"
                        data-question="Show financial health">

                    Financial Health

                </button>

            <?php endif; ?>

            <?php if ($canViewAR): ?>

                <button type="button"
                        data-question="Show outstanding AR">

                    Outstanding AR

                </button>

            <?php endif; ?>

            <button type="button"
                    data-question="Show today's tasks">

                Today's Tasks

            </button>

            <button type="button"
                    data-question="What is claim scrubbing?">

                Claim Scrubbing

            </button>

        </div>

        <form id="assistantForm" class="ai-chat-form">

            <input type="text"
                   id="assistantInput"
                   maxlength="250"
                   autocomplete="off"
                   aria-label="Ask MEDX Assistant"
                   placeholder="Ask about your revenue cycle..."
                   required>

            <button type="submit"
                    aria-label="Send message">

                <i data-lucide="send"></i>

            </button>

        </form>

        <div class="ai-chat-footer">

            Local intelligence · No external AI API

        </div>

    </section>

    <section class="ai-panel">

        <?php if ($canViewFinancials): ?>

            <div class="ai-panel-heading">

                <div class="ai-heading-icon">

                    <i data-lucide="activity"></i>

                </div>

                <div>

                    <h2>Financial Health</h2>

                    <p>Revenue cycle performance score</p>

                </div>

            </div>

            <div class="ai-score-area">

                <div class="ai-score-ring <?= e($health['color']) ?>"
                     style="--score:<?= (int)($health['score'] ?? 0) ?>">

                    <div class="ai-score-inner">

                        <strong>
                            <?= $health['score'] === null
                                ? 'N/A'
                                : (int)$health['score'] ?>
                        </strong>

                        <span>OUT OF 100</span>

                    </div>

                </div>

                <h3 class="<?= e($health['color']) ?>">

                    <?= e($health['label']) ?>

                </h3>

                <p>
                    Internal rule-based score
                </p>

            </div>

            <?php
            $maximums = [
                'Collection Performance' => 40,
                'Denial Control' => 25,
                'Claim Quality' => 20,
                'AR Aging Control' => 15
            ];

            foreach ($health['components'] as $name => $value):
            ?>

                <div class="ai-component">

                    <div class="ai-component-label">

                        <span><?= e($name) ?></span>

                        <strong>

                            <?= e($value) ?> /
                            <?= $maximums[$name] ?>

                        </strong>

                    </div>

                    <div class="ai-progress">

                        <div style="width:<?= min(
                            100,
                            $value / $maximums[$name] * 100
                        ) ?>%"></div>

                    </div>

                </div>

            <?php endforeach; ?>

            <a href="../analytics/"
               class="ai-report-link">

                View Executive Analytics

                <i data-lucide="arrow-right"></i>

            </a>

        <?php else: ?>

            <div class="ai-panel-heading">

                <div class="ai-heading-icon">

                    <i data-lucide="list-checks"></i>

                </div>

                <div>

                    <h2>Work Summary</h2>

                    <p>Role-based recommendations</p>

                </div>

            </div>

            <div class="ai-score-area">

                <h1><?= count($recommendations) ?></h1>

                <p>Recommended actions available</p>

            </div>

        <?php endif; ?>

    </section>

</div>

<section class="ai-panel">

    <div class="ai-panel-heading">

        <div class="ai-heading-icon">

            <i data-lucide="brain-circuit"></i>

        </div>

        <div>

            <h2>Intelligent Work Recommendations</h2>

            <p>
                Automatically prioritized from current records
            </p>

        </div>

    </div>

    <div class="ai-recommendations">

        <?php foreach ($recommendations as $item): ?>

            <article class="ai-recommendation">

                <div class="ai-recommendation-top">

                    <div class="ai-task-icon <?= e($item['priority']) ?>">

                        <i data-lucide="<?= e($item['icon']) ?>"></i>

                    </div>

                    <span class="ai-priority <?= e($item['priority']) ?>">

                        <?= e(ucfirst($item['priority'])) ?>

                    </span>

                </div>

                <small><?= e($item['code']) ?></small>

                <h3><?= e($item['title']) ?></h3>

                <p><?= e($item['description']) ?></p>

                <div class="ai-action">

                    <span>RECOMMENDED ACTION</span>

                    <p><?= e($item['action']) ?></p>

                </div>

                <a href="<?= BASE_URL . e($item['url']) ?>">

                    Review Now

                    <i data-lucide="arrow-right"></i>

                </a>

            </article>

        <?php endforeach; ?>

    </div>

    <?php if (!$recommendations): ?>

        <div class="ai-empty">

            <i data-lucide="shield-check"></i>

            <h3>No Current Recommendations</h3>

            <p>
                No applicable risk conditions were detected
                by the configured rules for your permissions.
            </p>

        </div>

    <?php endif; ?>

</section>

<section class="ai-panel">

    <div class="ai-panel-heading">

        <div class="ai-heading-icon">

            <i data-lucide="book-open"></i>

        </div>

        <div>

            <h2>RCM Knowledge Center</h2>

            <p>Essential US medical billing concepts</p>

        </div>

    </div>

    <div class="ai-knowledge-grid">

        <?php foreach ($knowledge as $item): ?>

            <article class="ai-knowledge-card">

                <i data-lucide="<?= e($item['icon']) ?>"></i>

                <h3><?= e($item['title']) ?></h3>

                <p><?= e($item['description']) ?></p>

            </article>

        <?php endforeach; ?>

    </div>

</section>

<script type="application/json" id="assistantData">
<?= json_encode(
    $clientData,
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_INVALID_UTF8_SUBSTITUTE
) ?>
</script>

<script src="<?= BASE_URL ?>assets/js/assistant.js"
        defer></script>

<?php require __DIR__ . '/../../includes/footer.php'; ?>