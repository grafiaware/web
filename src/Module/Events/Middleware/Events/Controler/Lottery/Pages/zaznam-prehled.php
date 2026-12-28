<?php
/** T3: přehled průchodů testu (events_administrator). */
/** @var list<array> $runs */
/** @var array<int, array<string, int>> $summary hodnocení kroků podle průchodu */
/** @var list<string> $testers */
/** @var string $tester filtr */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
?>
<div class="card">
    <h1>Záznamy testu</h1>
    <form method="GET" action="events/v1/zaznam-testu/prehled" class="row">
        <div><label for="zp-tester">Tester</label>
            <select id="zp-tester" name="tester" onchange="this.form.submit()">
                <option value="">všichni</option>
                <?php foreach ($testers as $t): ?><option value="<?= $h($t) ?>"<?= $t === $tester ? ' selected' : '' ?>><?= $h($t) ?></option><?php endforeach; ?>
            </select></div>
        <div><a class="btn secondary" href="events/v1/zaznam-testu/kroky">Všechny kroky (.xlsx)</a></div>
    </form>
    <?php if (!$runs): ?>
        <p class="muted">Zatím žádný záznam.</p>
    <?php else: ?>
    <table>
        <tr><th>Tester</th><th>Scénář</th><th>Telefon</th><th>Začátek</th><th>Stránek</th><th>Kroky A–E</th><th></th></tr>
        <?php foreach ($runs as $r): $g = $summary[(int) $r['id']] ?? []; ?>
        <tr>
            <td><?= $h($r['tester']) ?></td>
            <td><?= $h($r['scenario']) ?></td>
            <td><?= $h($r['device']) ?></td>
            <td><?= $h(substr((string) $r['started'], 0, 16)) ?><?= $r['ended'] === null ? ' <span class="ok">běží</span>' : '' ?></td>
            <td><?= (int) $r['requests'] ?></td>
            <td><?= $h(implode(' ', array_map(fn($k) => $k . ':' . $g[$k], array_keys(array_intersect_key(array_flip(['A', 'B', 'C', 'D', 'E']), $g))))) ?></td>
            <td><a href="events/v1/zaznam-testu/prehled/<?= (int) $r['id'] ?>">Detail</a></td>
        </tr>
        <?php endforeach; ?>
    </table>
    <?php endif; ?>
</div>
