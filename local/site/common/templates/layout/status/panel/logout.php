<?php
/**
 * A11 (#107): panel přihlášeného uživatele „Můj účet“ – kolečko s iniciálami (spouštěč, trvale viditelné, ukazatel
 * zapnuté editace) a pod ním všechny příkazy uživatele. Přepínač vp.panel-uzivatele (include z logout.php).
 *
 * Editace: komponenty red presentationAction a events representativeAction se načtou kaskádou přímo do panelu
 * (vlastní šablony panel/editorAction.php, panel/representationAction.php); kdo oprávnění nemá, dostane prázdný obsah.
 */
use Access\Enum\RoleEnum;
use Application\Admin\AdminCatalog;
use Application\Feature\FeatureFlags;
use Pes\Core\Text\Html;

/** @var string $userName zobrazované jméno */
/** @var string $loginName */
/** @var string $displayName */
/** @var string $userRole */
/** @var string $initials */
/** @var string $avatarColor */
/** @var bool $editActive */
/** @var bool $osobniJmeno */
$h = fn($v) => htmlspecialchars((string) $v);
$flags = FeatureFlags::fromConfiguration();
$role = (string) ($userRole ?? '');
$label = 'Můj účet – ' . (string) $userName;
$adminCatalog = AdminCatalog::fromConfiguration();
?>
<style>
    .ucet-panel .ucet-spoustec { position: relative; padding: 4px !important; background: none !important; }
    .ucet-panel .ucet-avatar { width: 34px; height: 34px; line-height: 34px; padding: 0 !important; margin: 0 !important;
        font-size: 13px; text-align: center; letter-spacing: 0; }
    .ucet-panel .ucet-avatar .icon { margin: 0; }
    .ucet-panel .ucet-edit { position: absolute; right: -3px; bottom: -3px; margin: 0 !important; font-size: 11px;
        background: #fff; border-radius: 50%; width: 17px; height: 17px; line-height: 17px; box-shadow: 0 0 0 1px #21ba45; }
    .ucet-panel .menu { min-width: 260px; max-height: 80vh; overflow-y: auto; }
    .ucet-panel .ucet-hlavicka { padding: 10px 12px 4px; }
    .ucet-panel .ucet-hlavicka .jmeno { font-weight: bold; }
    .ucet-panel .ucet-hlavicka .login { font-size: 12px; color: #767676; }
    .ucet-panel .ucet-sekce { padding: 6px 12px; }
    .ucet-panel .ucet-sekce > .button, .ucet-panel .ucet-sekce > form, .ucet-panel .ucet-sekce > p { margin-bottom: 6px; }
    .ucet-panel .ucet-nadpis { font-size: 12px; color: #767676; text-transform: uppercase; padding: 6px 12px 0; }
</style>
<div class="logout ucet-panel">
    <?php /* bez tabindex: Fomantic dropdown s tabindex otevře menu už při fokusu (mousedown) a následný klik ho hned zavře */ ?>
    <div class="ui icon top left pointing dropdown button item ucet-spoustec"
         aria-label="<?= $h($label) ?>" title="<?= $h($label) ?>">
        <?php /* kolečko v obalu: Fomantic dropdown zachytí klik na přímého potomka .label (štítky vícenásobného výběru)
                 a zastaví ho – panel by se neotevřel */ ?>
        <span><span class="ui circular <?= $h($avatarColor) ?> label ucet-avatar" aria-hidden="true"><?= $initials !== '' ? $h($initials) : '<i class="user icon"></i>' ?></span></span>
        <?php if ($editActive): ?>
            <i class="green pencil alternate icon ucet-edit" title="Editace zapnutá" aria-label="Editace zapnutá"></i>
        <?php endif; ?>
        <div class="menu">
            <?php /* Fomantic dropdown menu otevře, jen když v něm je aspoň jedna .item (module.can.show → has.items);
                     panel položky výběru nemá – prázdná skrytá .item jako ve staré nabídce (logout.php) */ ?>
            <span class="item" hidden aria-hidden="true"></span>
            <div class="ucet-hlavicka">
                <div class="jmeno"><?= $h($userName) ?></div>
                <?php if ((string) $displayName !== '' && (string) $loginName !== (string) $userName): ?>
                    <div class="login"><?= $h($loginName) ?></div>
                <?php endif; ?>
            </div>

            <?php $areas = $adminCatalog->areasFor($role); /* #170 (ADR 004): Můj profil, Profil vystavovatele, Administrace */ ?>
            <?php if ($areas): ?>
            <div class="ucet-sekce">
                <?php foreach ($areas as $area): ?>
                    <a class="ui fluid black button" href="<?= $h(AdminCatalog::indexHref($area)) ?>"><?= $h($adminCatalog->areaButton($area)) ?></a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php /* B1 (#234): den veletrhu */ ?>
            <?php if ($role === RoleEnum::VISITOR && $flags->isEnabled('vp.vstupenka')): ?>
                <div class="ucet-sekce"><a class="ui fluid primary button" href="events/v1/ticket/page">Moje vstupenka</a></div>
            <?php elseif ($role === RoleEnum::STAFF && $flags->isEnabled('vp.obsluha')): ?>
                <div class="ucet-sekce"><a class="ui fluid primary button" href="auth/v1/staff">Obsluha</a></div>
            <?php elseif (in_array($role, [RoleEnum::REPRESENTATIVE, RoleEnum::EVENTS_ADMINISTRATOR], true) && $flags->isEnabled('vp.vstupenka')): ?>
                <div class="ucet-sekce"><a class="ui fluid primary button" href="events/v1/scanner">Skener vstupenek</a></div>
            <?php endif; ?>

            <?php /* Editace – komponenty red a events (prázdné, když uživatel oprávnění nemá) */ ?>
            <?= Html::tag('div', ['class' => 'cascade', 'data-red-apiuri' => 'events/v1/component/representativeAction']) ?>
            <?= Html::tag('div', ['class' => 'cascade', 'data-red-apiuri' => 'red/v1/component/presentationAction']) ?>

            <div class="ucet-sekce">
                <?php include __DIR__ . '/ucet.php'; ?>
                <form class="ui form" method="POST" action="">
                    <button class="ui fluid button" type="submit" name="logout" value="1" formtarget="_self" formaction="auth/v1/logout">
                        <i class="sign out alternate icon"></i>Odhlásit
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
