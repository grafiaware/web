<?php
/**
 * #170 (ADR 004): layout administrace – bez menu Red. Navigace z katalogu administrace (AdminCatalog) podle role.
 * Styly a skripty webu (Semantic UI, cascade.js) – převzaté šablony ze static je používají beze změny.
 */
use Application\Admin\AdminCatalog;
use Events\Middleware\Events\Controler\RepresentationControler;
use Status\Session\SessionUnlockPolicy;

/** @var string $title */
/** @var string $body */
/** @var string $base */
/** @var array $grouped titulek skupiny => [klíč => stránka] */
/** @var string|null $currentKey */
/** @var string $userName */
/** @var array $messages [['severity', 'message']] */
/** @var bool|null $editToggle null = bez přepínače editace */
/** @var string $linksCommon */
/** @var string $linksSite */
/** @var string $cascadeClass */
$h = fn($v) => htmlspecialchars((string) $v);
$severityClass = ['success' => 'positive', 'info' => 'info', 'warning' => 'warning', 'error' => 'negative', 'danger' => 'negative'];
?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex" />
    <base href="<?= $h($base) ?>" />
    <title><?= $h($title) ?> – Administrace</title>
    <link rel="stylesheet" type="text/css" href="<?= $h($linksSite) ?>semantic-ui/semantic.min.css" />
    <link rel="stylesheet" type="text/css" href="<?= $h($linksCommon) ?>css/templates.css" />
    <style>
        body { background: #f4f4f4; }
        .admin-header { background: #1b1c1d; color: #fff; padding: 10px 16px; display: flex; gap: 16px; align-items: center; flex-wrap: wrap; }
        .admin-header a { color: #fff; } .admin-header .t { font-size: 18px; font-weight: bold; flex: 1; }
        .admin-wrap { display: flex; gap: 16px; padding: 16px; align-items: flex-start; }
        .admin-nav { flex: 0 0 230px; } .admin-main { flex: 1 1 auto; min-width: 0; }
        .admin-nav .header.item { color: #888 !important; }
        @media (max-width: 800px) { .admin-wrap { flex-direction: column; } .admin-nav { flex: none; width: 100%; } }
        #loader { visibility: hidden; }
    </style>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js" integrity="sha256-/xUj+3OJU5yExlq6GSYGSHk7tPXikynS7ogEvDej/m4=" crossorigin="anonymous"></script>
    <script>window.jQuery || document.write('<script src="<?= $h($linksCommon) ?>js/lib/jquery-3.6.0.min.js"><\/script>');</script>
    <script type="text/javascript" src="<?= $h($linksCommon) ?>js/head.js"></script>
    <script type="text/javascript" src="<?= $h($linksSite) ?>semantic-ui/semantic.min.js"></script>
</head>
<body>
    <header class="admin-header">
        <a class="t" href="<?= $h(AdminCatalog::indexHref()) ?>">Administrace</a>
        <?php if ($editToggle !== null): ?>
        <form method="POST" action="events/v1/representation" style="margin:0">
            <input type="hidden" name="<?= $h(RepresentationControler::FORM_REPRESENTATION_EDIT_DATA) ?>" value="<?= $editToggle ? '' : '1' ?>">
            <button class="ui mini <?= $editToggle ? 'green' : 'grey' ?> button" type="submit">
                <i class="power off icon"></i><?= $editToggle ? 'Editace údajů zapnutá – vypnout' : 'Zapnout editaci údajů' ?>
            </button>
        </form>
        <?php endif; ?>
        <?php if ($userName !== ''): ?><span><i class="user icon"></i><?= $h($userName) ?></span><?php endif; ?>
        <a href="">Web</a>
    </header>
    <div class="admin-wrap">
        <?php if ($grouped): ?>
        <nav class="admin-nav">
            <div class="ui vertical fluid menu">
                <?php foreach ($grouped as $groupTitle => $pages): ?>
                    <div class="header item"><?= $h($groupTitle) ?></div>
                    <?php foreach ($pages as $key => $page): ?>
                        <a class="item<?= $key === $currentKey ? ' active' : '' ?>" href="<?= $h(AdminCatalog::href($page)) ?>"><?= $h($page['title']) ?></a>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </div>
        </nav>
        <?php endif; ?>
        <main class="admin-main">
            <?php foreach ($messages as $m): ?>
                <div class="ui message <?= $h($severityClass[$m['severity'] ?? ''] ?? '') ?>"><?= $h($m['message'] ?? '') ?></div>
            <?php endforeach; ?>
            <h2 class="ui header"><?= $h($title) ?></h2>
            <div id="loader"></div>
            <div id="loaded">
                <?= $body ?>
            </div>
        </main>
    </div>
    <script type="text/javascript">
        var navConfig = {
            basePath: <?= json_encode($base) ?>,
            cascadeClass: <?= json_encode($cascadeClass) ?>,
            cascadeHeader: <?= json_encode(SessionUnlockPolicy::CASCADE_HEADER) ?>,
            apiActionClass: '',
            menuSwapEnabled: false
        };
    </script>
    <script type="module" src="<?= $h($linksCommon) ?>js/body.js"></script>
</body>
</html>
