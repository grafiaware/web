        <!-- #170 (ADR 004): stránky administrace – místo svislého menu Red menu administrace ($adminMenu, kaskáda z events) -->
        <div id="mySidenav" class="editMenu"<?= \Application\Feature\FeatureFlags::fromConfiguration()->isEnabled('vp.menu-zavrit-po-vyberu') ? ' data-zavrit-po-vyberu' : '' ?>><!-- M1: data-zavrit-po-vyberu = menu na mobilu se zavře po výběru položky bez potomků (head.js) -->
            <div class="close-item" onclick="hamburger_close()"><a href="javascript:void(0)"><i class="times circle outline large icon"></i>Zavřít</a></div>
            <nav class="svisle-menu">
                <?= $adminMenu ?>
            </nav>
        </div>
        <div id="myOverlay" onclick="hamburger_close()"></div>
