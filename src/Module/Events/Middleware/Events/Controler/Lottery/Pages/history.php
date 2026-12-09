<?php
/** B1 (#234, krok 4): historie vylosovaných – pro výherce, kteří přijdou pozdě (výdej výher, infostánek). */
/** @var array $lottery */
/** @var array $winners */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
?>
<div class="card">
    <h1>Vylosovaní – <?= $h($lottery['name']) ?></h1>
    <p class="muted">Nejnovější nahoře. Výhru předáte skenem vstupenky na výdeji výher.</p>
    <?php include __DIR__ . '/_history-table.php'; ?>
</div>
