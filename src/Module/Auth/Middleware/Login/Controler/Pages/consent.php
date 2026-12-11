<?php
/**
 * C1 (#263): stránka souhlasu (krok 1, nové podmínky), odpočet před smazáním, odvolání souhlasu.
 */
/** @var string $title */
/** @var string $textHtml HTML z konfigurace */
/** @var string $formAction prázdné = bez formuláře */
/** @var string $checkbox */
/** @var string $buttonText */
/** @var string $homeUrl */
/** @var string|null $deletionDue 'Y-m-d H:i:s' – běží lhůta před smazáním */
/** @var string $notice HTML – stav (souhlas udělen …) */
/** @var array<int, array{href: string, text: string}> $links */
/** @var bool $provisional */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
?>
<!DOCTYPE html>
<html lang="cs">
    <head>
        <meta charset="UTF-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <meta name="robots" content="noindex" />
        <title><?= $h($title) ?> – Veletrh práce a vzdělávání</title>
        <style>
            body { margin: 0; font-family: Arial, sans-serif; background: #f4f4f4; color: #222; }
            main { max-width: 560px; margin: 6vh auto; background: #fff; padding: 24px 16px; border-radius: 6px; box-shadow: 0 1px 4px rgba(0,0,0,.15); }
            h1 { font-size: 22px; margin: 0 0 12px; }
            p, li { font-size: 16px; line-height: 1.5; }
            button { width: 100%; padding: 14px; font-size: 18px; font-weight: bold; color: #fff; background: #e8590c; border: 0; border-radius: 4px; cursor: pointer; }
            button:disabled { background: #bbb; cursor: not-allowed; }
            a { color: #e8590c; }
            .check { display: flex; gap: 10px; align-items: flex-start; margin: 16px 0; font-weight: bold; }
            .check input { width: 24px; height: 24px; margin: 0; flex: none; }
            .countdown { background: #fff4e6; border: 2px solid #e8590c; border-radius: 6px; padding: 12px; margin: 0 0 16px; }
            .countdown b { font-size: 20px; }
            .notice { background: #ebfbee; border-radius: 6px; padding: 12px; }
            .provisional { font-size: 13px; color: #777; }
        </style>
    </head>
    <body>
        <main>
            <h1><?= $h($title) ?></h1>
            <?php if ($deletionDue): ?>
            <div class="countdown">
                <p>Vaše údaje budou smazány za <b id="countdown" data-due="<?= $h(str_replace(' ', 'T', $deletionDue)) ?>">…</b><br>
                   (<?= $h((new DateTimeImmutable($deletionDue))->format('j. n. Y H:i')) ?>).</p>
                <p>Pokud souhlas udělíte znovu, údaje zůstanou.</p>
            </div>
            <?php endif; ?>
            <?php if ($notice !== ''): ?><div class="notice"><?= $notice ?></div><?php endif; ?>
            <?= $textHtml ?>
            <?php if ($formAction !== ''): ?>
            <form method="POST" action="<?= $h($formAction) ?>">
                <label class="check"><input type="checkbox" name="agree" value="1" id="agree"> <?= $h($checkbox) ?></label>
                <button type="submit" id="agree-btn" disabled><?= $h($buttonText) ?></button>
            </form>
            <?php endif; ?>
            <?php if (!empty($provisional)): ?><p class="provisional">Text je zatím provizorní.</p><?php endif; ?>
            <ul>
                <?php foreach ($links as $link): ?><li><a href="<?= $h($link['href']) ?>"><?= $h($link['text']) ?></a></li><?php endforeach; ?>
                <li><a href="<?= $h($homeUrl) ?>">Na úvodní stránku</a></li>
            </ul>
        </main>
        <script>
            (function () {
                var box = document.getElementById('agree'), btn = document.getElementById('agree-btn');
                if (box && btn) { box.addEventListener('change', function () { btn.disabled = !box.checked; }); btn.disabled = !box.checked; }
                var el = document.getElementById('countdown');
                if (!el) { return; }
                var due = new Date(el.getAttribute('data-due'));
                function tick() {
                    var s = Math.max(0, Math.floor((due - new Date()) / 1000));
                    var d = Math.floor(s / 86400), hh = Math.floor(s % 86400 / 3600), mm = Math.floor(s % 3600 / 60);
                    el.textContent = (d > 0 ? d + ' d ' : '') + hh + ' h ' + mm + ' min';
                }
                tick(); setInterval(tick, 30000);
            })();
        </script>
    </body>
</html>
