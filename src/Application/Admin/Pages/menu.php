<?php
/**
 * #170 (ADR 004): menu administrace – stejné značky a třídy jako svislé menu Red (Red LevelRenderer / ItemRenderer),
 * aby převzalo vzhled webu. Každá sekce (administrační menu podle role) = položka první úrovně s odkazem na rozcestník,
 * skupiny = druhá úroveň, stránky = třetí úroveň (vždy rozbalené).
 */
use Application\Admin\AdminCatalog;

/** @var array $sections klíč => ['title', 'groups' => [titulek skupiny => [klíč => stránka]]] */
/** @var string|null $currentKey */
$h = fn($v) => htmlspecialchars((string) $v);
?>
<div class="navigation"><ul class="ui vertical menu">
<?php foreach ($sections as $section): ?>
<li class="item parent"><a class="<?= $currentKey === null ? 'presented' : '' ?>" href="<?= $h(AdminCatalog::indexHref()) ?>"><span><?= $h($section['title']) ?></span></a>
<ul class="menu onpath">
<?php foreach ($section['groups'] as $groupTitle => $pages): ?>
<?php $onPath = $currentKey !== null && array_key_exists($currentKey, $pages); ?>
<li class="item<?= $onPath ? ' parent' : '' ?>"><a class="" href="<?= $h(AdminCatalog::indexHref()) ?>"><span><?= $h($groupTitle) ?></span></a>
<ul class="menu onpath">
<?php foreach ($pages as $key => $page): ?>
<li class="item leaf<?= $key === $currentKey ? ' parent' : '' ?>"><a class="<?= $key === $currentKey ? 'presented' : '' ?>" href="<?= $h(AdminCatalog::href($page)) ?>"><span><?= $h($page['title']) ?></span></a></li>
<?php endforeach; ?>
</ul>
</li>
<?php endforeach; ?>
</ul>
</li>
<?php endforeach; ?>
</ul></div>
