<?php
/**
 * H2d (#333): dokumenty uloženého zájmu o pozici. Vkládá visitor-job-request.php (mimo formulář komponenty).
 * $documents – řádky JobRequestDocumentService::list() s href a inline; zástupce firmy dostává jen předané firmě.
 * $documentActions – jen autor zájmu: přiložení z profilu, odeslání doplněných, odebrání neodeslaných.
 */
use Pes\Core\Text\Text;

/** @var array<int, array<string, mixed>> $documents */
/** @var array<string, mixed>|null $documentActions */
$actions = $documentActions ?? null;
$e = fn($v) => Text::esc((string) $v);
?>
<div class="ui basic segment">
    <h4 class="ui header">Přiložené dokumenty</h4>
    <?php if (!$documents): ?>
        <p>Bez přiložených dokumentů.</p>
    <?php else: ?>
    <table class="ui very basic unstackable table">
        <tbody>
        <?php foreach ($documents as $row): ?>
            <tr>
                <td>
                    <b><?= $e($row['type_title']) ?></b><?= $row['label'] ? ' – ' . $e($row['label']) : '' ?>
                    <div><?= $e($row['filename']) ?> (<?= number_format(((int) $row['size']) / 1024, 0, ',', ' ') ?> kB)</div>
                </td>
                <td>
                    <?= $row['sent'] !== null
                        ? 'Odesláno firmě ' . $e(date('j. n. Y H:i', strtotime((string) $row['sent'])))
                        : '<span class="ui orange text">Zatím neodesláno</span>' ?>
                </td>
                <td class="right aligned">
                    <?php if ($row['inline']): ?>
                    <a class="ui basic icon button" href="<?= $e($row['href']) ?>" target="_blank" rel="noopener" title="Zobrazit"><i class="eye icon"></i></a>
                    <?php endif; ?>
                    <a class="ui basic icon button" href="<?= $e($row['href'] . '?stahnout=1') ?>" title="Stáhnout"><i class="download icon"></i></a>
                    <?php if (isset($actions) && $row['sent'] === null): ?>
                    <button class="ui basic red icon button" type="submit" form="vp-jr-remove-<?= (int) $row['id'] ?>" title="Odebrat ze zájmu"><i class="trash icon"></i></button>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if (isset($actions)): foreach ($documents as $row): if ($row['sent'] === null): ?>
    <form id="vp-jr-remove-<?= (int) $row['id'] ?>" method="POST" action="<?= $e($actions['removeBase'] . '/' . $row['id'] . '/remove') ?>"></form>
    <?php endif; endforeach; endif; ?>
    <?php endif; ?>

    <?php if (isset($actions)): ?>
        <?php if ($actions['unsent'] > 0): ?>
        <form class="ui form" method="POST" action="<?= $e($actions['send']) ?>">
            <button class="ui primary button" type="submit"><i class="paper plane icon"></i>Odeslat doplněné dokumenty firmě (<?= (int) $actions['unsent'] ?>)</button>
        </form>
        <?php endif; ?>
        <?php if ($actions['canAddMore'] && $actions['attachable']): ?>
        <form class="ui form" method="POST" action="<?= $e($actions['add']) ?>">
            <div class="grouped fields">
                <label>Přiložit další dokumenty z profilu</label>
                <?php foreach ($actions['attachable'] as $doc): ?>
                <div class="field">
                    <div class="ui checkbox">
                        <input type="checkbox" name="documents[]" value="<?= (int) $doc['id'] ?>">
                        <label><?= $e($doc['type_title']) ?><?= $doc['label'] ? ' – ' . $e($doc['label']) : '' ?>: <?= $e($doc['filename']) ?></label>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <button class="ui button" type="submit"><i class="paperclip icon"></i>Přiložit vybrané</button>
        </form>
        <?php elseif (!$actions['canAddMore']): ?>
        <p>K zájmu lze přiložit nejvýše <?= (int) $actions['max'] ?> dokumentů.</p>
        <?php endif; ?>
        <p>Další dokumenty nahrajte nejdříve do svého profilu (Můj profil → Pracovní údaje a dokumenty).</p>
    <?php endif; ?>
</div>
