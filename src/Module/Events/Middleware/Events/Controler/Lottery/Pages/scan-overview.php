<?php
/** B1 (#234): přehled skenů vstupenek pro organizátora. */
/** @var bool $test */
/** @var array $data byStation, byPerson, byHour, entranceVisitors */
/** @var string|null $liveFrom */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
$kind = fn($k) => \Access\Staff\StaffStationKind::label((string) $k);
?>
<div class="card">
    <h1>Přehled skenů<?= $test ? ' – zkušební' : '' ?></h1>
    <p class="muted"><?= $liveFrom ? 'Skeny před ' . $h($liveFrom) . ' jsou zkušební.' : 'Všechny skeny jsou ostré.' ?></p>
    <div class="row">
        <a class="btn <?= $test ? 'secondary' : '' ?>" href="events/v1/admin/scans">Ostré</a>
        <a class="btn <?= $test ? '' : 'secondary' ?>" href="events/v1/admin/scans?test=1">Zkušební</a>
        <a class="btn secondary" href="events/v1/admin/scans/csv<?= $test ? '?test=1' : '' ?>">Export CSV</a>
    </div>
    <p><b>Unikátních návštěvníků u vchodu: <?= (int) $data['entranceVisitors'] ?></b></p>
    <?php if ($test): ?>
        <form method="POST" action="events/v1/admin/scans/deletetest" onsubmit="return confirm('Smazat všechny zkušební skeny?');">
            <button type="submit" class="secondary">Smazat zkušební skeny</button>
        </form>
    <?php endif; ?>
</div>
<div class="card">
    <h2>Podle stanoviště</h2>
    <table>
        <tr><th>Druh</th><th>Stanoviště</th><th>Skenů</th><th>Návštěvníků</th><th>z toho útržků</th><th>Opakovaných</th></tr>
        <?php foreach ($data['byStation'] as $r): ?>
            <tr><td><?= $h($kind($r['station_kind'])) ?></td><td><?= $h($r['station_name']) ?></td><td><?= (int) $r['scans'] ?></td><td><?= (int) $r['visitors'] ?></td><td><?= (int) $r['papers'] ?></td><td><?= (int) $r['repeats'] ?></td></tr>
        <?php endforeach; ?>
    </table>
</div>
<div class="card">
    <h2>Podle obsluhy</h2>
    <table>
        <tr><th>Stanoviště</th><th>Obsluha</th><th>Skenů</th></tr>
        <?php foreach ($data['byPerson'] as $r): ?>
            <tr><td><?= $h($r['station_name']) ?></td><td><?= $r['person'] === '' ? '<span class="muted">bez jména</span>' : $h($r['person']) ?></td><td><?= (int) $r['scans'] ?></td></tr>
        <?php endforeach; ?>
    </table>
</div>
<div class="card">
    <h2>Podle hodiny</h2>
    <table>
        <tr><th>Hodina</th><th>Druh</th><th>Skenů</th></tr>
        <?php foreach ($data['byHour'] as $r): ?>
            <tr><td><?= $h($r['hour']) ?></td><td><?= $h($kind($r['station_kind'])) ?></td><td><?= (int) $r['scans'] ?></td></tr>
        <?php endforeach; ?>
    </table>
</div>
