<?php
/** C1 (#263): administrace souhlasů. */
/** @var array<int, array{key: string, version: string, provisional: bool}> $purposes */
/** @var string $current */
/** @var array{byVersion: array<string, int>, pendingDeletions: int, dueDeletions: int, toMailData: int} $overview */
/** @var string|null $deadline */
/** @var int $revokeDays */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
?>
<h1>Souhlasy návštěvníků</h1>
<p>Texty a verze jsou v konfiguraci site (<code>ConfigurationConsent::consentTexts()</code>). Změna verze souhlasu
   <b>visitor_data</b> = nové podmínky (výzva při přihlášení, e-mail níže).</p>

<h2>Účely a verze</h2>
<table>
    <tr><th>Účel</th><th>Verze</th><th>Text</th></tr>
    <?php foreach ($purposes as $p): ?>
    <tr><td><?= $h($p['key']) ?></td><td><?= $h($p['version']) ?></td><td><?= $p['provisional'] ? 'provizorní' : 'finální' ?></td></tr>
    <?php endforeach; ?>
</table>

<h2>Platné souhlasy</h2>
<table>
    <tr><th>Verze</th><th>Účtů</th></tr>
    <?php foreach ($overview['byVersion'] as $version => $n): ?>
    <tr><td><?= $h($version) ?><?= $version === $current ? ' (aktuální)' : '' ?></td><td><?= (int) $n ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$overview['byVersion']): ?><tr><td colspan="2">Zatím žádné.</td></tr><?php endif; ?>
</table>

<h2>Nové podmínky / souhlas u stávajících údajů</h2>
<p>E-mail s textem podmínek a tlačítkem (jednorázové přihlášení) návštěvníkům bez souhlasu s aktuální verzí, kteří ho ještě
   nedostali – po dávkách 50. <?= $deadline ? 'Kdo do ' . $h($deadline) . ' nesouhlasí, tomu se údaje smažou.' : '' ?></p>
<form method="POST" action="auth/v1/admin/consents/newterms" onsubmit="return confirm('Odeslat další dávku e-mailů s podmínkami?');">
    <button type="submit">Odeslat dávku e-mailů</button>
</form>

<h2>Smazání údajů po lhůtě</h2>
<p>Čeká na smazání: <b><?= (int) $overview['pendingDeletions'] ?></b> (odvolání – lhůta <?= (int) $revokeDays ?> dní, nebo bez nového souhlasu).
   Termín do 24 h bez e-mailu s údaji: <b><?= (int) $overview['toMailData'] ?></b>. Po termínu: <b><?= (int) $overview['dueDeletions'] ?></b>.</p>
<p>Tlačítko pošle e-maily s údaji a dokumenty (termín do 24 h) a smaže údaje po termínu – po dávkách 30. Dokud není
   naplánovaná úloha, spouštějte ho denně.</p>
<form method="POST" action="auth/v1/admin/consents/deletions" onsubmit="return confirm('Poslat e-maily s údaji a smazat údaje po termínu?');">
    <button type="submit">Provést e-maily a smazání po lhůtě</button>
</form>
