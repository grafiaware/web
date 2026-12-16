<?php
/**
 * #170 (ADR 004): menu administrace – stejné značky a třídy jako svislé menu Red (Red LevelRenderer / ItemRenderer),
 * aby převzalo vzhled webu. Skupiny = položky první úrovně, stránky = vnořená úroveň (vždy rozbalená).
 */
use Application\Admin\AdminCatalog;

/** @var array $grouped titulek skupiny => [klíč => stránka] */
/** @var string|null $currentKey */
$h = fn($v) => htmlspecialchars((string) $v);
?>
<div class="navigation"><ul class="ui vertical menu">
<li class="item<?= $currentKey === null ? ' leaf parent' : ' leaf' ?>"><a class="<?= $currentKey === null ? 'presented' : '' ?>" href="<?= $h(AdminCatalog::indexHref()) ?>"><span>Administrace – přehled</span></a></li>
<?php foreach ($grouped as $groupTitle => $pages): ?>
<?php $onPath = $currentKey !== null && array_key_exists($currentKey, $pages); ?>
<li class="item<?= $onPath ? ' parent' : '' ?>"><a class="" href="<?= $h(AdminCatalog::indexHref()) ?>"><span><?= $h($groupTitle) ?></span></a>
<ul class="menu onpath">
<?php foreach ($pages as $key => $page): ?>
<li class="item leaf<?= $key === $currentKey ? ' parent' : '' ?>"><a class="<?= $key === $currentKey ? 'presented' : '' ?>" href="<?= $h(AdminCatalog::href($page)) ?>"><span><?= $h($page['title']) ?></span></a></li>
<?php endforeach; ?>
</ul>
</li>
<?php endforeach; ?>
</ul></div>
