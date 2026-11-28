<?php
use Pes\Core\Text\Text;

/**
 * #188: e-mail zástupci firmy po přiřazení k firmě (dřív auth/Messages/confirmRepre2.php přes HTTP volání auth).
 * @var string $data_logo_grafia
 * @var string $companyName
 */
?>
<!DOCTYPE html>
<html lang="cs">
    <head>
        <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
        <title></title>
    </head>
    <body  style="margin: 0; padding: 0;">
        <table role="presentation"  cellspacing="0" cellpadding="0" border="0" style="border-collapse: collapse;">
            <thead>
                 <tr>
                     <th>
                         <img src="<?= $data_logo_grafia ?>"  width="70" />
                         <h1>Veletrh práce a vzdělávání</h1>
                     </th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <p style="margin:  10px 0px 10px 0px;"> Vaše registrace byla dokončena. Se zadaným jménem a heslem se nyní můžete přihlásit.</p>
                        <p style="margin:  10px 0px 10px 0px;"> Jste zástupcem firmy <?= Text::esc($companyName) ?>. Tento status Vám dovoluje využívat funkce určené jen zástupcům firem. <br/>
                                   Jsou to například úpravy údajů o Vaší společnosti a o nabízených pracovních pozicích.</p>
                    </td>
                </tr>
                <tr>
                    <td><p style="margin:  5px 0px 5px 0px;" > S pozdravem <br/> tým realizátora Grafia, s.r.o.</p></td>
                </tr>
            </tbody>
        </table>
    </body>
</html>
