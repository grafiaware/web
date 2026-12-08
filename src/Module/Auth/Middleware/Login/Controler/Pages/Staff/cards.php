<?php
/** B1 (#234): kartičky stanovišť k tisku – vizitky 85 × 55 mm na A4 (tisk z prohlížeče, i do PDF). */
/** @var array $cards [['name', 'kind', 'qr' (data URI)]] */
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
    <button type="button" class="full" onclick="window.print()">Tisknout</button>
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
