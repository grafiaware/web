<?php
/** B1 (#234): přihlášená obsluha – stanoviště, jméno (nepovinné, barevné upozornění), skener, odhlášení. */
/** @var array $station */
/** @var string $kindLabel */
/** @var string|null $person */
/** @var array $persons */
/** @var bool $scannerEnabled */
/** @var bool $lotteryEnabled */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
?>
<h1>Obsluha veletrhu</h1>
<p class="station"><?= $h($station['name']) ?></p>
<p class="muted"><?= $h($kindLabel) ?></p>

<form method="POST" action="auth/v1/staff/person" class="<?= $person === null ? 'person-missing' : 'person-ok' ?>">
    <?php if ($person === null): ?>
        <p><strong>Zatím jste nezadali své jméno.</strong> Můžete pracovat i bez něj, ale vyberte ho prosím, ať víme, kdo skenoval.</p>
    <?php else: ?>
        <p>Pracujete jako <strong><?= $h($person) ?></strong>.</p>
    <?php endif; ?>
    <label for="person">Moje jméno</label>
    <select id="person" name="person">
        <option value="0">– bez jména –</option>
        <?php foreach ($persons as $p): ?>
            <option value="<?= (int) $p['id'] ?>" <?= $person === $p['name'] ? 'selected' : '' ?>><?= $h($p['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="full secondary">Uložit jméno</button>
</form>

<?php if ($station['kind'] === \Access\Staff\StaffStationKind::MODERATOR): ?>
    <?php if ($lotteryEnabled): ?>
        <a class="button full" href="events/v1/lottery/moderator">Losování</a>
    <?php else: ?>
        <p class="muted">Losování zatím není zapnuté.</p>
    <?php endif; ?>
<?php elseif ($scannerEnabled): ?>
    <a class="button full" href="events/v1/scanner">Skener</a>
<?php else: ?>
    <p class="muted">Skener zatím není zapnutý.</p>
<?php endif; ?>

<form method="POST" action="auth/v1/logout">
    <button type="submit" class="full secondary">Odhlásit</button>
</form>
