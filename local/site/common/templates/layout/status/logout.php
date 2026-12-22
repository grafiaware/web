    <?php
        $osobniJmeno = \Application\Feature\FeatureFlags::fromConfiguration()->isEnabled('vp.osobni-jmeno');  // A8
        if (\Application\Feature\FeatureFlags::fromConfiguration()->isEnabled('vp.panel-uzivatele')) {
            include __DIR__ . '/panel/logout.php';   // A11 (#107): panel „Můj účet“
            return;
        }
    ?>

    <div class="logout">
        <!--<p class="profil-ikona"><a class="link-img" href=""><i class="inverted user circle icon"></i></a></p>-->
        
            <div class="ui icon top left pointing dropdown button item">
                <i class="sign out alternate icon"></i>              
                <div class="menu">
                    <div class="text nastred">
                        <p class=""><i class="user icon"></i><?= htmlspecialchars((string) $userName) ?></p>
                        <span class="item"></span>
                    </div>
                    <?php
                        // B1 (#234): návštěvník – Moje vstupenka; obsluha veletrhu – stránka obsluhy; zástupce a administrátor – skener
                        $b1Flags = \Application\Feature\FeatureFlags::fromConfiguration();
                        $b1Role = (string) ($userRole ?? '');
                    ?>
                    <?php if ($b1Role === \Access\Enum\RoleEnum::VISITOR && $b1Flags->isEnabled('vp.vstupenka')): ?>
                        <a class="ui fluid primary button" href="events/v1/ticket/page">Moje vstupenka</a>
                    <?php elseif ($b1Role === \Access\Enum\RoleEnum::STAFF && $b1Flags->isEnabled('vp.obsluha')): ?>
                        <a class="ui fluid primary button" href="auth/v1/staff">Obsluha</a>
                    <?php elseif (in_array($b1Role, [\Access\Enum\RoleEnum::REPRESENTATIVE, \Access\Enum\RoleEnum::EVENTS_ADMINISTRATOR], true)
                            && $b1Flags->isEnabled('vp.vstupenka')): ?>
                        <a class="ui fluid primary button" href="events/v1/scanner">Skener vstupenek</a>
                    <?php endif; ?>
                    <?php $adminCatalog = \Application\Admin\AdminCatalog::fromConfiguration(); /* #170 (ADR 004): tlačítko každé oblasti, kterou role má – Můj profil, Profil vystavovatele, Administrace */ ?>
                    <?php foreach ($adminCatalog->areasFor($b1Role) as $adminArea): ?>
                        <a class="ui fluid black button" href="<?= htmlspecialchars(\Application\Admin\AdminCatalog::indexHref($adminArea)) ?>"><?= htmlspecialchars($adminCatalog->areaButton($adminArea)) ?></a>
                    <?php endforeach; ?>
                    <form class="ui form" method="POST" action="">
                        <button class="ui fluid button" type="submit" name="logout" value="1"
                        formtarget="_self" formaction='auth/v1/logout'>
                        Odhlásit
                        </button>
                    </form>
                    <?php include __DIR__ . '/panel/ucet.php'; /* A11: jméno a heslo – společné s panelem Můj účet */ ?>
                </div>
            </div>
    </div>
