<?php
/**
 * H2c (#332, docs/vp/zadani/H2c.md): dokumenty profilu návštěvníka s typem – životopis a dopis mají místo vždy
 * (offer_always), další typy přes „Přidat dokument“; celkem nejvýše upload.events.maxdocuments souborů.
 * H2e (#336): jediný formulář dokumentů (starý dokumenty.php odebrán); u každého dokumentu volba
 * „přikládat k zájmu o pozici“ (předvýběr u zájmu, karta u stánku).
 * Vkládají šablony profilu pro roli visitor. Očekává $container, $loginName, $statusViewModel. Ukládá DocumentControler.
 */
use Events\Middleware\Events\Controler\VisitorProfileControler;
use Events\Model\Repository\VisitorProfileRepo;
use Events\Service\Document\DocumentFile;
use Events\Service\Document\DocumentLimits;
use Events\Service\Document\ProfileDocumentService;
use Events\Service\JobRequest\DocumentUpload;
use Pes\Core\Text\Text;

$visitorProfile = $container->get(VisitorProfileRepo::class)->get($loginName);
/** @var DocumentUpload $documentUpload */
$documentUpload = $container->get(DocumentUpload::class);
$uploadField = VisitorProfileControler::UPLOADED_KEY . $statusViewModel->getUserLoginHash();
$accept = implode(',', $documentUpload->acceptedExtensions());

/** @var ProfileDocumentService $profileDocuments */
$profileDocuments = $container->get(ProfileDocumentService::class);
$e = fn($v) => Text::esc((string) $v);
$base = 'events/v1/visitorprofile/' . $loginName . '/document';   // bez kódování – jako cascade apiuri profilu
$types = $profileDocuments->types();
$offered = DocumentLimits::offeredTypes($types);
$rows = isset($visitorProfile) ? $profileDocuments->list($visitorProfile) : [];
$max = $profileDocuments->maxDocuments();
$canAdd = DocumentLimits::canAddMore(count($rows), $max);

$fileButtons = function (array $row) use ($e, $base) {
    $href = $base . '/' . $row['id'] . '/file';
    $ret = '';
    if (in_array(strtolower((string) $row['mimetype']), DocumentFile::INLINE_MIMETYPES, true)) {
        $ret .= '<a class="ui basic button" href="' . $e($href) . '" target="_blank" rel="noopener"><i class="eye icon"></i>Zobrazit</a>';
    }
    return $ret . '<a class="ui basic button" href="' . $e($href . '?stahnout=1') . '"><i class="download icon"></i>Stáhnout</a>';
};
// H2e: volba „přikládat k zájmu o pozici“ – zaškrtnutí formulář hned odešle (skryté pole = nová hodnota)
$jobRequestToggle = function (array $row) use ($e, $base) {
    $on = (int) $row['job_request'] === 1;
    $id = 'vp-doc-jr-' . (int) $row['id'];
    return '<form class="ui form" method="POST" action="' . $e($base . '/' . $row['id'] . '/jobrequest') . '">'
        . '<input type="hidden" name="job_request" value="' . ($on ? '0' : '1') . '">'
        . '<div class="field"><div class="ui checkbox">'
        . '<input type="checkbox" id="' . $id . '"' . ($on ? ' checked' : '') . ' onchange="this.form.submit()">'
        . '<label for="' . $id . '">Přikládat k zájmu o pozici a ukázat firmě, na jejímž stánku si necháte naskenovat vstupenku</label>'
        . '</div></div></form>';
};
$fileInput = '<input type="file" name="' . $e($uploadField) . '" accept="' . $e($accept) . '" required>';
?>
<div class="ui segment vp-profil-dokumenty">
    <h3 class="ui header">Životopis, motivační dopis a další dokumenty</h3>
    <?php if (!isset($visitorProfile)): ?>
        <p>Soubory můžete nahrát, až uložíte údaje profilu (formulář výše).</p>
    <?php else: ?>
        <p>K zájmu o pozici vyberete, které dokumenty z profilu se přiloží – předvybrané jsou ty, které mají zaškrtnuto
           „Přikládat k zájmu o pozici“. Tytéž dokumenty uvidí firma, na jejímž stánku si necháte naskenovat vstupenku.
           Povolené typy: <?= $e(implode(', ', $documentUpload->acceptedExtensions())) ?>, nejvýše <?= $documentUpload->maxSizeMb() ?> MB
           na soubor, celkem nejvýše <?= $max ?> souborů (nahráno <?= count($rows) ?>).</p>

        <?php foreach ($offered['always'] as $type):
            $row = null;
            foreach ($rows as $r) { if ($r['type'] === $type) { $row = $r; break; } } ?>
            <h4 class="ui header"><?= $e($types[$type]['title']) ?></h4>
            <?php if (isset($row)): ?>
                <p>Uloženo: <b><?= $e($row['filename']) ?></b> (<?= number_format(((int) $row['size']) / 1024, 0, ',', ' ') ?> kB)</p>
                <p><?= $fileButtons($row) ?></p>
                <?= $jobRequestToggle($row) ?>
                <form class="ui form" method="POST" action="<?= $e($base . '/' . $row['id']) ?>" enctype="multipart/form-data">
                    <div class="inline fields">
                        <div class="field"><?= $fileInput ?></div>
                        <div class="field"><button class="ui primary button" type="submit">Vyměnit soubor</button></div>
                    </div>
                </form>
                <form method="POST" action="<?= $e($base . '/' . $row['id'] . '/remove') ?>"
                      onsubmit="return confirm('Opravdu smazat soubor <?= $e(addslashes((string) $row['filename'])) ?> z profilu? Zájmů o pozici, které jste už odeslali, se to netýká.');">
                    <button class="ui basic red button" type="submit">Smazat soubor</button>
                </form>
            <?php elseif ($canAdd): ?>
                <p>Zatím nenahráno.</p>
                <form class="ui form" method="POST" action="<?= $e($base) ?>" enctype="multipart/form-data">
                    <input type="hidden" name="type" value="<?= $e($type) ?>">
                    <div class="inline fields">
                        <div class="field"><?= $fileInput ?></div>
                        <div class="field"><button class="ui primary button" type="submit">Nahrát soubor</button></div>
                    </div>
                </form>
            <?php else: ?>
                <p>Zatím nenahráno. Nejdříve smažte některý z dalších dokumentů (nejvýše <?= $max ?> souborů).</p>
            <?php endif; ?>
        <?php endforeach; ?>

        <h4 class="ui header">Další dokumenty</h4>
        <?php $others = array_values(array_filter($rows, fn($r) => !in_array($r['type'], $offered['always'], true))); ?>
        <?php if (!$others): ?>
            <p>Žádné další dokumenty (certifikát, reference, portfolio…).</p>
        <?php endif; ?>
        <?php foreach ($others as $row): ?>
            <div class="ui segment">
                <p><b><?= $e($row['type_title']) ?></b><?= $row['label'] ? ' – ' . $e($row['label']) : '' ?><br>
                    <?= $e($row['filename']) ?> (<?= number_format(((int) $row['size']) / 1024, 0, ',', ' ') ?> kB)</p>
                <p><?= $fileButtons($row) ?></p>
                <?= $jobRequestToggle($row) ?>
                <form class="ui form" method="POST" action="<?= $e($base . '/' . $row['id']) ?>" enctype="multipart/form-data">
                    <div class="inline fields">
                        <div class="field"><?= $fileInput ?></div>
                        <div class="field"><button class="ui button" type="submit">Vyměnit soubor</button></div>
                    </div>
                </form>
                <form method="POST" action="<?= $e($base . '/' . $row['id'] . '/remove') ?>"
                      onsubmit="return confirm('Opravdu smazat soubor <?= $e(addslashes((string) $row['filename'])) ?> z profilu? Zájmů o pozici, které jste už odeslali, se to netýká.');">
                    <button class="ui basic red button" type="submit">Smazat soubor</button>
                </form>
            </div>
        <?php endforeach; ?>

        <?php if ($canAdd && $offered['selectable']): ?>
            <form class="ui form" method="POST" action="<?= $e($base) ?>" enctype="multipart/form-data">
                <h5 class="ui header">Přidat dokument</h5>
                <div class="three fields">
                    <div class="field">
                        <label>Typ</label>
                        <select class="ui dropdown" name="type" required>
                            <?php foreach ($offered['selectable'] as $type): ?>
                            <option value="<?= $e($type) ?>"><?= $e($types[$type]['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Popis (nepovinný)</label>
                        <input type="text" name="label" maxlength="200" placeholder="např. Řidičský průkaz sk. C">
                    </div>
                    <div class="field">
                        <label>Soubor</label>
                        <?= $fileInput ?>
                    </div>
                </div>
                <button class="ui primary button" type="submit">Přidat dokument</button>
            </form>
        <?php elseif (!$canAdd): ?>
            <p>Máte nahráno nejvýše <?= $max ?> souborů. Další můžete přidat po smazání některého z nich.</p>
        <?php endif; ?>
    <?php endif; ?>
</div>
