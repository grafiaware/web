<?php
/** B3 (#259): karta kontaktu na stánku (zástupce firmy, telefon). */
/** @var array $contact */
/** @var string $label */
/** @var array|null $visitor profile, documents, email – jen se souhlasem návštěvníka */
/** @var array $jobs pozice firmy */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
$rating = $contact['rating'] !== null ? (float) $contact['rating'] : 0.5;
?>
<h1><?= $h($label) ?></h1>
<p class="muted"><?= $h($contact['company_name']) ?> · kontakt č. <?= (int) $contact['number'] ?> ·
    <?= $h((new DateTimeImmutable((string) $contact['created']))->format('j. n. H:i')) ?><?= (int) $contact['scans'] > 1 ? ' · skenů: ' . (int) $contact['scans'] : '' ?>
    <?= !empty($contact['test']) ? ' · <b>zkušební</b>' : '' ?></p>

<?php if ($visitor !== null): ?>
<table>
    <?php foreach ($visitor['profile'] + ['E-mail' => (string) ($visitor['email'] ?? '')] as $k => $v): if ($v === '') { continue; } ?>
    <tr><th style="text-align:left; vertical-align:top"><?= $h($k) ?></th><td><?= nl2br($h($v)) ?></td></tr>
    <?php endforeach; ?>
    <?php foreach ($visitor['documents'] as $d): ?>
    <tr><th style="text-align:left"><?= $h($d['label']) ?></th><td><?= $h($d['name']) ?> (v e-mailu jako příloha)</td></tr>
    <?php endforeach; ?>
</table>
<form method="POST" action="events/v1/stand/contact/<?= (int) $contact['id'] ?>/mail">
    <button type="submit" class="secondary">Poslat kontakt, profil a životopis na můj e-mail</button>
</form>
<?php else: ?>
<p class="muted">Údaje návštěvníka se zobrazí jen tehdy, když dal souhlas se zpracováním osobních údajů.</p>
<?php endif; ?>

<form method="POST" action="events/v1/stand/contact/<?= (int) $contact['id'] ?>">
    <label for="rating">Nadějnost: <b id="rating-value"><?= $contact['rating'] !== null ? $h(number_format($rating, 2, ',', '')) : 'nezadáno' ?></b></label>
    <input type="range" id="rating" name="rating" min="0" max="1" step="0.05" value="<?= $h(number_format($rating, 2, '.', '')) ?>"
           style="width:100%; height:44px">
    <input type="hidden" name="rated" id="rated" value="<?= $contact['rating'] !== null ? '1' : '' ?>">

    <label>Pozice, o kterých jsme mluvili</label>
    <?php foreach ($jobs as $j): ?>
    <label style="font-weight:normal; display:flex; gap:8px; align-items:center; margin:6px 0">
        <input type="checkbox" name="jobs[]" value="<?= (int) $j['id'] ?>" style="width:22px; height:22px"
            <?= in_array($j['id'], $contact['jobIds'], true) ? 'checked' : '' ?>> <?= $h($j['name']) ?>
    </label>
    <?php endforeach; ?>
    <?php if (!$jobs): ?><p class="muted">Firma zatím nemá žádné pozice.</p><?php endif; ?>

    <label for="note">Poznámka</label>
    <textarea id="note" name="note" rows="4" style="width:100%; box-sizing:border-box; font-size:16px"><?= $h($contact['note'] ?? '') ?></textarea>
    <button type="submit" class="full" style="width:100%; margin-top:12px">Uložit</button>
</form>
<?php if (!empty($adminView)): ?>
<p><a href="events/v1/admin/stand-contacts">Kontakty ze stánků</a></p>
<?php else: ?>
<p><a href="events/v1/scanner">Zpět na skener</a> · <a href="events/v1/stand/contacts">Kontakty ze stánku</a></p>
<?php endif; ?>
<script>
    (function () {
        var r = document.getElementById('rating'), out = document.getElementById('rating-value'), rated = document.getElementById('rated');
        r.addEventListener('input', function () { rated.value = '1'; out.textContent = Number(r.value).toFixed(2).replace('.', ','); });
    })();
</script>
