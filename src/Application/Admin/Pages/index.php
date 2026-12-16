<?php
/** #170 (ADR 004): rozcestník administrace – sekce (administrační menu) a stránky, které uživatel smí otevřít. */
use Application\Admin\AdminCatalog;

/** @var array $sections klíč => ['title', 'groups' => [titulek skupiny => [klíč => stránka]]] */
$h = fn($v) => htmlspecialchars((string) $v);
?>
<?php foreach ($sections as $section): ?>
<h2 class="ui header"><?= $h($section['title']) ?></h2>
<?php foreach ($section['groups'] as $groupTitle => $pages): ?>
<div class="ui segment">
    <h3 class="ui header"><?= $h($groupTitle) ?></h3>
    <div class="ui stackable four cards">
        <?php foreach ($pages as $page): ?>
        <a class="ui card" href="<?= $h(AdminCatalog::href($page)) ?>">
            <div class="content"><div class="header"><?= $h($page['title']) ?></div></div>
        </a>
        <?php endforeach; ?>
    </div>
</div>
<?php endforeach; ?>
<?php endforeach; ?>
