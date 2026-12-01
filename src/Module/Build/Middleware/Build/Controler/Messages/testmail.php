<?php
/**
 * #201: testovací e-mail z Build panelu (dřív auth/v1/testmail bez přihlášení).
 * @var string $data_logo_grafia
 * @var string $sentAt
 * @var string $host
 */
?>
<!DOCTYPE html>
<html lang="cs">
    <head>
        <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
        <title></title>
    </head>
    <body style="margin: 0; padding: 0;">
        <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="border-collapse: collapse;">
            <thead>
                <tr><th><img src="<?= $data_logo_grafia ?>" width="70" /><h1>Veletrh práce a vzdělávání</h1></th></tr>
            </thead>
            <tbody>
                <tr><td>
                    <p style="margin: 10px 0;">Testovací e-mail z Build panelu webu <?= htmlspecialchars($host) ?>, odesláno <?= htmlspecialchars($sentAt) ?>.</p>
                    <p style="margin: 10px 0;">Pokud jste ho dostali, odesílání e-mailů z webu funguje. Na tento e-mail neodpovídejte.</p>
                </td></tr>
            </tbody>
        </table>
    </body>
</html>
