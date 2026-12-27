<?php
/** B1 (#234): administrace obsluhy – stanoviště, kartičky, jména a PINy. */
/** @var array $stations */
/** @var array $persons */
/** @var array<string, string> $kinds */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
?>
<h1>Obsluha veletrhu</h1>
<p>Stanoviště = místo a činnost obsluhy (vchod, infostánek, výdej výher, moderátor losování, poradna). Každé stanoviště má
<strong>kartičku</strong> (vizitka s QR) – obsluha ji naskenuje telefonem a je přihlášená. Kartička platí od vytištění do
zneplatnění; nová kartička stanoviště starou zruší. Jméno obsluhy je nepovinné; s PINem slouží i k přihlášení bez kartičky.</p>
<p>Přihlášení obsluhy: <code>auth/v1/staff</code></p>

<h2 id="stanoviste">Stanoviště</h2>
<table>
    <thead><tr><th>Název</th><th>Druh</th><th>Stav</th><th>Akce</th></tr></thead>
    <tbody>
    <?php foreach ($stations as $s): $l = rawurlencode($s['login']); ?>
        <tr>
            <td>
                <form method="POST" action="auth/v1/admin/staff/station/<?= $h($l) ?>/rename">
                    <input type="text" name="name" value="<?= $h($s['name']) ?>" maxlength="100" required>
                    <button type="submit" class="small secondary">Uložit</button>
                </form>
                <div class="muted"><?= $h($s['login']) ?></div>
            </td>
            <td><?= $h($kinds[$s['kind']] ?? $s['kind']) ?></td>
            <td>
                <?php if (!$s['active']): ?><span class="inactive">zneplatněné</span>
                <?php elseif ($s['card']): ?>aktivní, kartička platí<?= $s['cardIssued'] ? ' – vydána ' . $h((new DateTimeImmutable($s['cardIssued']))->format('j. n. Y H:i')) : '' ?>
                <?php else: ?>aktivní, <strong>bez kartičky</strong><?php endif; ?>
            </td>
            <td>
                <?php if ($s['active']): ?>
                    <form method="POST" action="auth/v1/admin/staff/station/<?= $h($l) ?>/card" target="_blank">
                        <button type="submit" class="small" onclick="return <?= $s['card'] ? "confirm('Nová kartička zruší dosavadní kartičku stanoviště. Pokračovat?')" : 'true' ?>;">Nová kartička</button>
                    </form>
                    <form method="POST" action="auth/v1/admin/staff/station/<?= $h($l) ?>/deactivate">
                        <button type="submit" class="small secondary" onclick="return confirm('Zneplatnit stanoviště? Kartička ani PIN na něj nepřihlásí.');">Zneplatnit</button>
                    </form>
                <?php else: ?>
                    <form method="POST" action="auth/v1/admin/staff/station/<?= $h($l) ?>/activate">
                        <button type="submit" class="small secondary">Aktivovat</button>
                    </form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<form method="POST" action="auth/v1/admin/staff/station">
    <label for="station-name">Nové stanoviště</label>
    <input type="text" id="station-name" name="name" maxlength="100" placeholder="např. Vchod 1, Poradna – CV" required>
    <label for="station-kind">Druh</label>
    <select id="station-kind" name="kind" required>
        <?php foreach ($kinds as $kind => $label): ?>
            <option value="<?= $h($kind) ?>"><?= $h($label) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="full">Založit stanoviště</button>
</form>

<form method="POST" action="auth/v1/admin/staff/cards" target="_blank">
    <button type="submit" class="full secondary" onclick="return confirm('Vytisknout novou sadu kartiček všech aktivních stanovišť? Dosavadní kartičky přestanou platit.');">Nová sada kartiček (všechna aktivní stanoviště)</button>
</form>

<h2 id="jmena">Jména obsluhy</h2>
<table>
    <thead><tr><th>Jméno</th><th>PIN</th><th>Stav</th></tr></thead>
    <tbody>
    <?php foreach ($persons as $p): ?>
        <tr>
            <td>
                <form method="POST" action="auth/v1/admin/staff/person/<?= (int) $p['id'] ?>/rename">
                    <input type="text" name="name" value="<?= $h($p['name']) ?>" maxlength="100" required>
                    <button type="submit" class="small secondary">Uložit</button>
                </form>
            </td>
            <td>
                <form method="POST" action="auth/v1/admin/staff/person/<?= (int) $p['id'] ?>/pin">
                    <input type="tel" name="pin" inputmode="numeric" pattern="\d{4}" maxlength="4" size="5" placeholder="<?= $p['pin'] ? '••••' : 'bez PINu' ?>" autocomplete="off">
                    <button type="submit" class="small secondary"><?= $p['pin'] ? 'Změnit / smazat' : 'Nastavit' ?></button>
                </form>
            </td>
            <td>
                <?php if ($p['active']): ?>
                    <form method="POST" action="auth/v1/admin/staff/person/<?= (int) $p['id'] ?>/deactivate"><button type="submit" class="small secondary">Vyřadit</button></form>
                <?php else: ?>
                    <span class="inactive">vyřazené</span>
                    <form method="POST" action="auth/v1/admin/staff/person/<?= (int) $p['id'] ?>/activate"><button type="submit" class="small secondary">Vrátit</button></form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<p class="muted">Prázdný PIN a „Změnit / smazat“ PIN smaže.</p>

<form method="POST" action="auth/v1/admin/staff/person">
    <label for="person-name">Nové jméno</label>
    <input type="text" id="person-name" name="name" maxlength="100" placeholder="zkratka, jméno, nebo „Vchod 1“" required>
    <label for="person-pin">PIN (4 číslice, nepovinné)</label>
    <input type="tel" id="person-pin" name="pin" inputmode="numeric" pattern="\d{4}" maxlength="4" autocomplete="off">
    <button type="submit" class="full">Přidat jméno</button>
</form>

<?php if (!empty($rememberEnabled)): ?>
<h2 id="trvale">Zůstat přihlášen</h2>
<p>Zruší všechna trvalá přihlášení návštěvníků a zástupců firem (po veletrhu, při ztrátě telefonu). Přihlášení, která právě běží, skončí s vypršením session.</p>
<form method="POST" action="auth/v1/admin/remember/revokeall" onsubmit="return confirm('Zrušit všechna trvalá přihlášení?');">
    <button type="submit" class="secondary">Zrušit všechna trvalá přihlášení</button>
</form>
<?php endif; ?>
