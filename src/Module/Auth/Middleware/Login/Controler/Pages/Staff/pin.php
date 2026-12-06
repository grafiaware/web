<?php
/** B1 (#234): přihlášení obsluhy jménem + PINem + stanovištěm (záloha za kartičku). */
/** @var array $persons jména s nastaveným PINem */
/** @var array $stations aktivní stanoviště */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
?>
<h1>Přihlášení obsluhy</h1>
<p>Nejrychleji se přihlásíte naskenováním <strong>kartičky stanoviště</strong> fotoaparátem telefonu. Bez kartičky vyberte jméno, zadejte PIN a stanoviště.</p>
<?php if (!$persons || !$stations): ?>
    <p class="muted">Přihlášení PINem teď není možné (chybí jména s PINem nebo stanoviště). Obraťte se na organizátora.</p>
<?php else: ?>
<form method="POST" action="auth/v1/staff">
    <label for="person">Jméno</label>
    <select id="person" name="person" required>
        <option value="">– vyberte –</option>
        <?php foreach ($persons as $p): ?>
            <option value="<?= (int) $p['id'] ?>"><?= $h($p['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <label for="pin">PIN (4 číslice)</label>
    <input type="tel" id="pin" name="pin" inputmode="numeric" pattern="\d{4}" maxlength="4" autocomplete="off" required>
    <label for="station">Stanoviště</label>
    <select id="station" name="station" required>
        <option value="">– vyberte –</option>
        <?php foreach ($stations as $s): ?>
            <option value="<?= $h($s['login']) ?>"><?= $h($s['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="full">Přihlásit</button>
</form>
<?php endif; ?>
