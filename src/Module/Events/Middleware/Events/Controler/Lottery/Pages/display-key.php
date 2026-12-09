<?php
/** B1 (#234, krok 4): nový odkaz na promítání – zobrazí se jen teď (v DB je jen hash klíče). */
/** @var array $lottery */
/** @var string $url */
/** @var string $qr data URI */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
?>
<div class="card">
    <h1>Promítání – <?= $h($lottery['name']) ?></h1>
    <p>Odkaz otevřete na počítači u projektoru (případně i na dalších zařízeních). Stránka se sama aktualizuje.
       <b>Odkaz se zobrazí jen teď</b> – uložte si ho. Nový odkaz ten starý zneplatní.</p>
    <p><input type="text" readonly value="<?= $h($url) ?>" style="width:100%" onclick="this.select()"></p>
    <p><a class="btn" href="<?= $h($url) ?>" target="_blank" rel="noopener noreferrer">Otevřít promítání</a></p>
    <p style="text-align:center"><img src="<?= $h($qr) ?>" alt="QR odkazu na promítání" style="max-width:240px"></p>
    <p><a class="btn secondary" href="events/v1/lottery/<?= (int) $lottery['id'] ?>">Zpět na losování</a></p>
</div>
