<?php

require_once __DIR__ . '/navigation.php';

$medxSidebarGroups = medxVisibleNavigation();

?>

<aside class="medx-sidebar" id="medxSidebar">

    <a href="<?= BASE_URL ?>dashboards/index.php"
       class="medx-brand">

        <div class="medx-brand-logo">

            <i data-lucide="shield-plus"></i>

        </div>

        <div>

            <strong>MEDX<span> SOFT</span></strong>

            <small>ENTERPRISE HEALTHCARE</small>

        </div>

    </a>

    <div class="medx-workspace">

        <div class="medx-workspace-icon">

            <i data-lucide="building-2"></i>

        </div>

        <div>

            <strong>
                <?= e($medxLayoutUser['organization_name']) ?>
            </strong>

            <small>

                <span class="medx-online-dot"></span>

                Integrated Healthcare

            </small>

        </div>

    </div>

    <nav class="medx-navigation">

        <?php foreach (
            $medxSidebarGroups as
            $medxGroupName => $medxGroupItems
        ): ?>

            <?php $entGroupActive=false; foreach($medxGroupItems as $entNav) if(medxNavigationActive($entNav[2])) $entGroupActive=true; ?>
            <details class="medx-nav-group ent-nav-group" <?= ($entGroupActive||$medxGroupName==='WORKSPACE')?'open':'' ?>>
                <summary><span><?= e($medxGroupName) ?></span><i data-lucide="chevron-down"></i></summary>

                <?php foreach (
                    $medxGroupItems as $medxNavItem
                ): ?>

                    <?php

                    $medxIsActive =
                        medxNavigationActive($medxNavItem[2]);

                    ?>

                    <a href="<?= BASE_URL . e($medxNavItem[2]) ?>"
                       class="medx-nav-link <?= $medxIsActive
                           ? 'active' : '' ?>"
                       <?= $medxIsActive
                           ? 'aria-current="page"' : '' ?>>

                        <i data-lucide="<?= e($medxNavItem[1]) ?>"></i>

                        <span><?= e($medxNavItem[0]) ?></span>

                        <?php if (
                            $medxNavItem[0] === 'Notifications'
                            && $medxLayoutUnread > 0
                        ): ?>

                            <b class="medx-nav-count">

                                <?= $medxLayoutUnread > 99
                                    ? '99+'
                                    : (int)$medxLayoutUnread ?>

                            </b>

                        <?php endif; ?>

                    </a>

                <?php endforeach; ?>

            </details>

        <?php endforeach; ?>

    </nav>

    <div class="medx-sidebar-footer">

        <div class="medx-edition">

            <i data-lucide="shield-check"></i>

            <div>

                <strong>MEDX Enterprise</strong>

                <small>USA · USD · Test mode</small>

            </div>

        </div>

        <form method="POST"
              action="<?= BASE_URL ?>auth/logout.php">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e($_SESSION['csrf_token']) ?>">

            <button type="submit" class="medx-logout">

                <i data-lucide="log-out"></i>

                Sign Out

            </button>

        </form>

        <small class="medx-version">

            MEDX SOFT · Version 4.5

        </small>

    </div>

</aside>