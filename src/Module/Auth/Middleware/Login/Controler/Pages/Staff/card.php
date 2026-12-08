<?php
/** B1 (#234): kartička stanoviště – jedno tlačítko (GET nic nespustí, náhledy odkazů se nepřihlásí). */
/** @var array $station */
/** @var string $kindLabel */
/** @var string $token */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
?>
<h1>Přihlášení obsluhy</h1>
<p class="station"><?= $h($station['name']) ?></p>
<p class="muted"><?= $h($kindLabel) ?></p>
<form method="POST" action="auth/v1/staff/card/<?= $h(rawurlencode($token)) ?>">
    <button type="submit" class="full">Přihlásit na stanoviště</button>
</form>
