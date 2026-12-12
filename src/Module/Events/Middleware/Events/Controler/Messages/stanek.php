<?php
/** B3 (#259): e-mail zástupci firmy – kontakt ze stánku nebo seznam kontaktů (obsah HTML sestavený StandMailer). */
/** @var string $data_logo_grafia */
/** @var string $title */
/** @var string $bodyHtml */
?>
<!DOCTYPE html>
<html>
    <head>
        <meta charset="UTF-8">
    </head>
    <body style="font-size: 13px; font-family: Roboto, 'Segoe UI', Ubuntu, 'lucida grande', tahoma, sans-serif; background-color: #fff; color: #000; padding: 16px 30px;">
        <div>
            <img src="<?= $data_logo_grafia ?>" width="70" />
            <h2>Veletrh práce a vzdělávání – <?= htmlspecialchars($title) ?></h2>
            <hr/>
            <?= $bodyHtml ?>
            <p>Tato zpráva je zaslána aplikací z webu Veletrh práce a vzdělávání na vaši žádost. Neodpovídejte na ni.</p>
            <p>S pozdravem<br/>tým realizátora Grafia, s.r.o.</p>
        </div>
    </body>
</html>
