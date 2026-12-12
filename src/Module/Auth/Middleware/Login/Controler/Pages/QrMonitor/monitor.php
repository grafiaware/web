<?php
/** B1 doplněk (10. 12. 2026): QR na monitoru – celá obrazovka, bez layoutu webu. */
/** @var string $title */
/** @var string $text */
/** @var string|null $qr data URI obrázku */
/** @var string $url adresa pro lidi */
/** @var int $refresh sekundy, 0 = bez obnovy */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
?>
<!DOCTYPE html>
<html lang="cs">
    <head>
        <meta charset="UTF-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <meta name="robots" content="noindex" />
        <?php if ($refresh > 0): ?><meta http-equiv="refresh" content="<?= (int) $refresh ?>" /><?php endif; ?>
        <title><?= $h($title) ?></title>
        <style>
            html, body { height: 100%; margin: 0; }
            body { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2vh;
                   background: #fff; color: #222; font-family: Arial, sans-serif; text-align: center; padding: 2vh 4vw; box-sizing: border-box; }
            h1 { font-size: clamp(24px, 5vh, 64px); margin: 0; color: #e8590c; }
            .qr { height: 62vh; max-width: 92vw; aspect-ratio: 1; image-rendering: pixelated; }
            p { font-size: clamp(18px, 3vh, 40px); margin: 0; max-width: 70ch; line-height: 1.35; }
            .url { font-size: clamp(16px, 2.6vh, 34px); font-weight: bold; color: #555; }
        </style>
    </head>
    <body>
        <h1><?= $h($title) ?></h1>
        <?php if ($qr): ?><img class="qr" src="<?= $h($qr) ?>" alt="QR kód"><?php endif; ?>
        <p><?= $h($text) ?></p>
        <?php if ($url !== ''): ?><div class="url"><?= $h($url) ?></div><?php endif; ?>
    </body>
</html>
