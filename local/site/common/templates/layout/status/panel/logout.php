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
<?php /* Vzhled jen třídami Fomantic: kolečko ui circular label, ukazatel editace ui floating label, záhlaví ui header,
         bloky ui basic segment s ui form / field (odsazení tlačítek), komponenty editace v ui basic segment.
         Pozor: .message ani .item nepoužívat pro obsah – Fomantic dropdown .message z menu maže (zprávy vyhledávání)
         a .item považuje za položky výběru. */ ?>
<div class="logout">
    <?php /* bez tabindex a title: Fomantic dropdown s tabindex otevře menu už při fokusu a klik ho hned zavře;
             title na celém dropdownu by se ukazoval jako nápověda u všech tlačítek v panelu */ ?>
    <div class="ui icon top left pointing dropdown button item" aria-label="<?= $h($label) ?>">
        <?php /* kolečko v obalu: Fomantic dropdown obsluhuje klik na přímé potomky .label (štítky výběru) */ ?>
        <span>
            <span class="ui circular <?= $h($avatarColor) ?> label" title="<?= $h($label) ?>" aria-hidden="true"><?= $initials !== '' ? $h($initials) : '<i class="fitted user icon"></i>' ?></span>
            <?php if ($editActive): ?>
                <span class="ui floating mini circular green label" title="Editace je zapnutá" aria-label="Editace je zapnutá"><i class="fitted pencil alternate icon"></i></span>
            <?php endif; ?>
        </span>
        <div class="menu">
            <?php /* Fomantic dropdown otevře menu, jen když v něm je .item (nebo .message) – module.can.show(); skrytá
                     prázdná .item jako ve staré nabídce pro jistotu */ ?>
            <span class="item" hidden aria-hidden="true"></span>
            <?php /* záhlaví a hlavní tlačítka */ ?>
            <div class="ui small header">
                <?= $h($userName) ?>
                <?php if ((string) $displayName !== '' && (string) $loginName !== (string) $userName): ?>
                    <div class="sub header"><?= $h($loginName) ?></div>
                <?php endif; ?>
            </div>

            <div class="ui basic segment"><div class="ui form">
            <?php $areas = $adminCatalog->areasFor($role); /* #170 (ADR 004): Můj profil, Profil vystavovatele, Administrace */ ?>
            <?php foreach ($areas as $area): ?>
                <div class="field"><a class="ui fluid black button" href="<?= $h(AdminCatalog::indexHref($area)) ?>"><?= $h($adminCatalog->areaButton($area)) ?></a></div>
            <?php endforeach; ?>

            <?php /* B1 (#234): den veletrhu */ ?>
            <?php if ($role === RoleEnum::VISITOR && $flags->isEnabled('vp.vstupenka')): ?>
                <div class="field"><a class="ui fluid primary button" href="events/v1/ticket/page">Moje vstupenka</a></div>
            <?php elseif ($role === RoleEnum::STAFF && $flags->isEnabled('vp.obsluha')): ?>
                <div class="field"><a class="ui fluid primary button" href="auth/v1/staff">Obsluha</a></div>
            <?php elseif (in_array($role, [RoleEnum::REPRESENTATIVE, RoleEnum::EVENTS_ADMINISTRATOR], true) && $flags->isEnabled('vp.vstupenka')): ?>
                <div class="field"><a class="ui fluid primary button" href="events/v1/scanner">Skener vstupenek</a></div>
            <?php endif; ?>
            </div></div>

            <?php /* Editace – komponenty red a events (prázdné, když uživatel oprávnění nemá) */ ?>
            <?= Html::tag('div', ['class' => 'cascade', 'data-red-apiuri' => 'events/v1/component/representativeAction']) ?>
            <?= Html::tag('div', ['class' => 'cascade', 'data-red-apiuri' => 'red/v1/component/presentationAction']) ?>

            <div class="divider"></div>
            <div class="ui basic segment"><div class="ui form">
                <?php include __DIR__ . '/ucet.php'; ?>
                <div class="field">
                    <form method="POST" action="">
                        <button class="ui fluid button" type="submit" name="logout" value="1" formtarget="_self" formaction="auth/v1/logout">
                            <i class="sign out alternate icon"></i>Odhlásit
                        </button>
                    </form>
                </div>
            </div></div>
        </div>
    </div>
</div>
