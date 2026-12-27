<?php
/**
 * B1 (#234): kartičky stanovišť k tisku – vizitky 85 × 55 mm. Tisk přes PDF v prohlížeči (staff-cards-pdf.js, společný
 * kód s anketními lístky pdf-sheet.js): zvolený počet kartiček na stránce A4, bez mezer, s řezovými značkami.
 * Náhled níže je jen pro kontrolu na obrazovce.
 */
/** @var array $cards [['name', 'kind', 'qr' (data URI), 'url']] */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
?>
<style>
    .cards { display: flex; flex-wrap: wrap; gap: 0; }
    .card { box-sizing: border-box; width: 85mm; height: 55mm; border: 1px dashed #999; padding: 4mm; display: flex; gap: 3mm; align-items: center; page-break-inside: avoid; }
    .card img { width: 40mm; height: 40mm; }
    .card .t { font-size: 13pt; font-weight: bold; line-height: 1.2; }
    .card .k { font-size: 9pt; color: #555; margin-top: 2mm; }
    .card .n { font-size: 7.5pt; color: #555; margin-top: 3mm; }
    @media print {
        @page { size: A4; margin: 10mm; }
        body { background: #fff; }
        main { box-shadow: none; margin: 0; padding: 0; max-width: none; }
        .noprint, .msg { display: none; }
    }
</style>
<div class="noprint">
    <h1>Kartičky stanovišť</h1>
    <p><strong>Kartičky se zobrazí jen teď</strong> – vytiskněte je (nebo uložte jako PDF) před zavřením stránky. Dosavadní kartičky
    těchto stanovišť už neplatí.</p>
    <form id="staff-cards-pdf" onsubmit="return false"
          data-cards="<?= $h(json_encode(array_map(fn($c) => ['name' => (string) $c['name'], 'kind' => (string) $c['kind'], 'url' => (string) $c['url']], $cards), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
          data-font-regular="public/assets/fonts/liberation-sans/LiberationSans-Regular.ttf"
          data-font-bold="public/assets/fonts/liberation-sans/LiberationSans-Bold.ttf">
        <label for="staff-cards-per">Počet kartiček na stránce A4 (nejvýš <span data-pdf-max>10</span>)</label>
        <input type="number" id="staff-cards-per" name="per" min="1" max="10" value="1" inputmode="numeric">
        <p class="muted">Každé stanoviště dostane vlastní stránku se zvoleným počtem stejných kartiček, bez mezer, s řezovými značkami.
            Tiskněte ve skutečné velikosti (100 %), ne „Přizpůsobit“.</p>
        <button type="button" class="full" data-pdf-print>Tisknout</button>
        <button type="button" class="full secondary" data-pdf-save>Stáhnout PDF</button>
        <p data-pdf-status class="muted" aria-live="polite"></p>
    </form>
    <p><a href="auth/v1/admin/staff">Zpět do administrace</a></p>
</div>
<div class="cards">
<?php foreach ($cards as $c): ?>
    <div class="card">
        <img src="<?= $h($c['qr']) ?>" alt="QR přihlášení">
        <div>
            <div class="t"><?= $h($c['name']) ?></div>
            <div class="k"><?= $h($c['kind']) ?></div>
            <div class="n">Naskenujte fotoaparátem telefonu a klepněte na „Přihlásit“. Při ztrátě ihned hlaste organizátorovi.</div>
        </div>
    </div>
<?php endforeach; ?>
</div>
<script src="public/assets/lib/jspdf-4.2.1.umd.min.js"></script>
<script src="public/assets/lib/qrcode-generator-2.0.4.js"></script>
<script src="public/site/common/js/pdf-sheet.js"></script>
<script src="public/site/common/js/staff-cards-pdf.js"></script>
