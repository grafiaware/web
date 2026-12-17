<?php
/**
 * #170 (ADR 004): menu administrace – stejné značky, třídy a atributy jako svislé menu Red (LevelRenderer, ItemRenderer,
 * driver), aby převzalo vzhled webu a menuSwap.js přepínal jen obsah. Sekce (administrační menu podle role) = první
 * úroveň, skupiny = druhá úroveň (obě vedou na rozcestník), stránky = třetí úroveň; vše rozbalené.
 * První položka „Zpět na web“ nemá data-red-content – menuSwap.js ji nechá načíst celou stránku.
 */
use Application\Admin\AdminCatalog;
use Application\Admin\AdminMenuDriver;

/** @var array $sections klíč => ['title', 'groups' => [klíč => ['title', 'pages' => [klíč => stránka]]]] */
/** @var string|null $currentKey */
/** @var string $area oblast (administrace, profil návštěvníka, profil vystavovatele) */
$first = true;
?>
<div class="navigation"><ul class="ui vertical menu">
<li id="item_adm_web" class="item leaf"><a class="" href="index.php"><span><i class="arrow left icon"></i>Zpět na web</span></a></li>
<?php foreach ($sections as $sectionKey => $section): ?>
<li id="item_adm_s_<?= htmlspecialchars($sectionKey) ?>" class="item parent"><?= AdminMenuDriver::html(null, $section['title'], $currentKey === null && $first, AdminCatalog::sectionNavKey($sectionKey), $area) ?>
<ul class="menu onpath">
<?php foreach ($section['groups'] as $groupKey => $group): ?>
<li id="item_adm_g_<?= htmlspecialchars("$sectionKey-$groupKey") ?>" class="item<?= $currentKey !== null && array_key_exists($currentKey, $group['pages']) ? ' parent' : '' ?>"><?= AdminMenuDriver::html(null, $group['title'], false, AdminCatalog::groupNavKey($sectionKey, $groupKey), $area) ?>
<ul class="menu onpath">
<?php foreach ($group['pages'] as $key => $page): ?>
<li id="item_adm_<?= htmlspecialchars($key) ?>" class="item leaf<?= $key === $currentKey ? ' parent' : '' ?>"><?= AdminMenuDriver::html($page, $page['title'], $key === $currentKey) ?></li>
<?php endforeach; ?>
</ul>
</li>
<?php endforeach; ?>
</ul>
</li>
<?php $first = false; endforeach; ?>
</ul></div>
