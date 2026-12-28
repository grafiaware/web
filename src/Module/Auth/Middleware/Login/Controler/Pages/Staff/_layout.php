<?php
/** B1 (#234): rozvržení stránek obsluhy. */
/** @var string $title */
/** @var string $base */
/** @var string $body */
/** @var array $messages [['severity', 'message']] */
/** @var bool $wide */
/** @var array<string, string> $adminNav href => text (jen administrátorské stránky) */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
?>
<!DOCTYPE html>
<html lang="cs">
    <head>
        <meta charset="UTF-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <meta name="robots" content="noindex" />
        <meta name="referrer" content="no-referrer" />
        <base href="<?= $h($base) ?>">
        <title><?= $h($title) ?> – obsluha veletrhu</title>
        <style>
            body { margin: 0; font-family: Arial, sans-serif; background: #f4f4f4; color: #222; }
            main { max-width: <?= $wide ? '960px' : '480px' ?>; margin: 4vh auto; background: #fff; padding: 20px 16px; border-radius: 6px; box-shadow: 0 1px 4px rgba(0,0,0,.15); }
            h1 { font-size: 22px; margin: 0 0 12px; }
            h2 { font-size: 18px; margin: 24px 0 8px; }
            p { font-size: 16px; line-height: 1.5; }
            label { display: block; font-weight: bold; margin: 12px 0 6px; }
            select, input[type=text], input[type=password], input[type=tel], input[type=number] { width: 100%; box-sizing: border-box; padding: 12px; font-size: 18px; border: 1px solid #aaa; border-radius: 4px; background: #fff; }
            button, .button { display: inline-block; box-sizing: border-box; padding: 12px 16px; font-size: 17px; font-weight: bold; color: #fff; background: #e8590c; border: 0; border-radius: 4px; cursor: pointer; text-decoration: none; text-align: center; }
            button.full, .button.full { width: 100%; margin-top: 14px; }
            button.secondary, .button.secondary { background: #666; }
            button.small { padding: 6px 10px; font-size: 14px; }
            .msg { padding: 10px; margin: 0 0 12px; border-radius: 4px; background: #e7f1ff; }
            .msg.warning, .msg.error { background: #fff3cd; }
            .msg.success { background: #e6f4ea; }
            .station { font-size: 20px; font-weight: bold; }
            .person-missing { background: #ffd8a8; border: 2px solid #e8590c; padding: 10px; border-radius: 4px; }
            .person-ok { background: #e6f4ea; padding: 10px; border-radius: 4px; }
            table { width: 100%; border-collapse: collapse; font-size: 14px; }
            th, td { border-bottom: 1px solid #ddd; padding: 6px 4px; text-align: left; vertical-align: top; }
            td form { display: inline-block; margin: 2px 4px 2px 0; }
            td input[type=text], td input[type=tel] { width: auto; padding: 4px 6px; font-size: 14px; }
            .muted { color: #777; }
            .inactive { color: #999; text-decoration: line-through; }
        </style>
    </head>
    <body>
        <main>
            <?php if (!empty($adminNav)): ?>
                <p class="noprint"><?php foreach ($adminNav as $href => $text): ?><a href="<?= $h($href) ?>"><?= $h($text) ?></a> · <?php endforeach; ?><a href="auth/v1/admin/staff">Obsluha veletrhu</a></p>
            <?php endif; ?>
            <?php foreach ($messages as $m): ?>
                <div class="msg <?= $h($m['severity'] ?? '') ?>" role="status"><?= $h($m['message'] ?? '') ?></div>
            <?php endforeach; ?>
            <?= $body ?>
        </main>
        <?= \Application\TestRecord\TestRecordButton::html() /* T3: záznam testu – jen vp.zaznam-testu */ ?>
    </body>
</html>
