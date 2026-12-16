<?php
/**
 * #170 (ADR 004): rozcestník administrace – sekce (administrační menu) a stránky, které uživatel smí otevřít.
 * Karta šablonové stránky má data-nav-item = id položky menu administrace – menuSwap.js přepne jen obsah jako klik v menu.
 */
use Application\Admin\AdminCatalog;

/** @var array $sections klíč => ['title', 'groups' => [klíč => ['title', 'pages' => [klíč => stránka]]]] */
$h = fn($v) => htmlspecialchars((string) $v);
?>
<?php foreach ($sections as $section): ?>
<h2 class="ui header"><?= $h($section['title']) ?></h2>
<?php foreach ($section['groups'] as $group): ?>
<div class="ui segment">
    <h3 class="ui header"><?= $h($group['title']) ?></h3>
    <div class="ui stackable four cards">
        <?php foreach ($group['pages'] as $key => $page): ?>
        <a class="ui card" href="<?= $h(AdminCatalog::href($page)) ?>"<?= isset($page['url']) ? '' : ' data-nav-item="item_adm_' . $h($key) . '"' ?>>
            <div class="content"><div class="header"><?= $h($page['title']) ?></div></div>
        </a>
        <?php endforeach; ?>
    </div>
</div>
<?php endforeach; ?>
<?php endforeach; ?>
