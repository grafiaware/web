<?php
use Events\Model\Entity\VisitorJobRequestInterface;
use Events\Model\Entity\JobInterface;
use Pes\Core\Text\Text;

/** H2d (#333): doplněné dokumenty k zájmu o pozici – zástupci firmy (soubory v příloze) nebo potvrzení návštěvníkovi. */
/** @var VisitorJobRequestInterface $visitorJobRequest */
/** @var JobInterface $job */
/** @var array<int, array{label: string, filename: string}> $documentNames */
/** @var bool $forVisitor */
$who = trim($visitorJobRequest->getPrefix() . ' ' . $visitorJobRequest->getName() . ' '
        . $visitorJobRequest->getSurname() . ($visitorJobRequest->getPostfix() ? ', ' . $visitorJobRequest->getPostfix() : ''));
?>
<!DOCTYPE html>
<html>
    <head>
        <meta charset="UTF-8">
    </head>
    <body style="font-size: 13px; font-family: Roboto, 'Segoe UI', Ubuntu, 'lucida grande', tahoma, sans-serif; background-color: #fff; color: #000; padding: 16px 30px;">
        <div>
            <img src="<?= $data_logo_grafia ?>" width="70" />
            <h2>Veletrh práce a vzdělávání – doplněné dokumenty k zájmu o pozici</h2>
            <h2><?= Text::esc($job->getNazev()) ?></h2>
            <hr/>
            <?php if ($forVisitor) { ?>
            <p>Doplněné dokumenty jsme odeslali zaměstnavateli. Zástupce firmy je uvidí i u vašeho zájmu o pozici na webu.</p>
            <?php } else { ?>
            <p>Zájemce <b><?= Text::esc($who) ?></b> (<?= Text::esc($visitorJobRequest->getEmail()) ?>) doplnil k zájmu o pozici
                další dokumenty. Soubory jsou v příloze, všechny dokumenty zájemce najdete u zájmu o pozici ve svém profilu na webu.</p>
            <?php } ?>
            <p>Doplněné soubory:</p>
            <ul>
                <?php foreach ($documentNames as $item) { ?>
                <li><?= Text::esc($item['label']) ?>: <?= Text::esc($item['filename']) ?></li>
                <?php } ?>
            </ul>
            <p>Tato zpráva je zaslána aplikací z webu Veletrh práce a vzdělávání – praci.najdisi.cz. Neodpovídejte na ni.</p>
            <p>S pozdravem<br/>tým realizátora Grafia, s.r.o.</p>
        </div>
    </body>
</html>
