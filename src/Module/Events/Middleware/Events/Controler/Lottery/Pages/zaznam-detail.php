<?php
/** T3: kroky a časová osa jednoho průchodu testu. */
/** @var array $run */
/** @var list<array> $steps TestRecordReport::steps */
/** @var list<array> $events */
/** @var string $scenarioTitle */
use Application\TestRecord\TestRecordReport;
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
$labels = ['request' => 'stránka', 'flash' => 'hláška', 'step_start' => 'začátek kroku', 'step_done' => 'hotovo',
    'hint1' => 'nápověda 1', 'hint2' => 'nápověda 2', 'stuck' => 'nejde to', 'note' => 'poznámka', 'js_error' => 'chyba JS'];
?>
<div class="card">
    <h1><?= $h($run['scenario'] . ($scenarioTitle !== '' ? ' – ' . $scenarioTitle : '')) ?></h1>
    <p>Tester <b><?= $h($run['tester']) ?></b> · telefon: <?= $h($run['device']) ?> · <?= $h($run['started']) ?> – <?= $h($run['ended'] ?? 'běží') ?></p>
    <p class="muted"><?= $h($run['user_agent']) ?> · <?= $h($run['screen']) ?></p>
    <p><a class="btn small" href="events/v1/zaznam-testu/prehled/<?= (int) $run['id'] ?>/protokol">Protokol (.md)</a>
        <a class="btn small secondary" href="events/v1/zaznam-testu/prehled">Zpět na přehled</a></p>
</div>
<div class="card">
    <h2>Kroky</h2>
    <p class="muted">Hodnocení je návrh: E nejde to, D nápověda 2, C nápověda 1, B dlouho / mimo cestu / chyba, A samo.</p>
    <table>
        <tr><th>Krok</th><th>Hodn.</th><th>Doba</th><th>Stránek</th><th>Poznámky a hlášky</th></tr>
        <?php foreach ($steps as $s): ?>
        <tr>
            <td><?= $h($s['step']) ?> <?= $h($s['title']) ?></td>
            <td><b><?= $h($s['grade']) ?></b></td>
            <td><?= $h(TestRecordReport::duration((int) $s['seconds'])) ?><?= $s['done'] ? '' : ' <span class="muted">bez Hotovo</span>' ?></td>
            <td><?= count($s['pages']) ?><?= $s['offPath'] ? ' (mimo cestu ' . (int) $s['offPath'] . ')' : '' ?><?= $s['errors'] ? ' <span class="bad">chyby ' . (int) $s['errors'] . '</span>' : '' ?></td>
            <td><?= $h(implode(' · ', array_merge($s['notes'], array_map(fn($f) => 'Hláška: ' . $f, $s['flashes'])))) ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
</div>
<div class="card">
    <h2>Časová osa</h2>
    <table>
        <tr><th>Čas</th><th>Krok</th><th>Událost</th><th>Podrobnosti</th></tr>
        <?php foreach ($events as $e): ?>
        <tr>
            <td><?= $h(substr((string) $e['created'], 11)) ?></td>
            <td><?= $h($e['step'] ?? '') ?></td>
            <td><?= $h($labels[$e['type']] ?? $e['type']) ?></td>
            <td><?= $e['type'] === 'request'
                ? $h(trim($e['method'] . ' ' . $e['path'] . ' ' . $e['status'] . ' ' . ($e['text'] ?? '')))
                : $h($e['text'] ?? '') ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
</div>
