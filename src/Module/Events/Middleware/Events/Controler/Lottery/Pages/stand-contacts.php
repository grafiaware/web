<?php
/** B3 (#259): kontakty ze stánku firmy (všichni zástupci firmy) a pozice se značkami. */
/** @var array $contacts */
/** @var array $jobs */
/** @var string $order */
/** @var bool $test */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
?>
<h1>Kontakty ze stánku<?= $test ? ' (zkušební)' : '' ?></h1>
<p><a href="events/v1/scanner" class="btn">Skener</a>
   <a href="events/v1/stand/contacts?order=<?= $order === 'rating' ? 'time' : 'rating' ?>" class="btn secondary">Řadit podle <?= $order === 'rating' ? 'času' : 'hodnocení' ?></a></p>
<table>
    <tr><th>Čas</th><th>Kontakt</th><th>Nadějnost</th><th>Pozice</th><th>Poznámka</th></tr>
    <?php foreach ($contacts as $c): ?>
    <tr>
        <td><?= $h((new DateTimeImmutable((string) $c['created']))->format('j. n. H:i')) ?></td>
        <td><a href="events/v1/stand/contact/<?= (int) $c['id'] ?>"><?= $h($c['label']) ?></a></td>
        <td><?= $c['rating'] !== null ? $h(number_format((float) $c['rating'], 2, ',', '')) : '–' ?></td>
        <td><?= $h(implode(', ', $c['jobNames'])) ?></td>
        <td><?= $h(mb_strimwidth((string) ($c['note'] ?? ''), 0, 60, '…')) ?></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$contacts): ?><tr><td colspan="5">Zatím žádné kontakty.</td></tr><?php endif; ?>
</table>
<form method="POST" action="events/v1/stand/contacts/mail">
    <button type="submit" class="secondary">Poslat seznam kontaktů (CSV) na můj e-mail</button>
</form>

<h2>Pozice firmy</h2>
<table>
    <tr><th>Pozice</th><th>Zájem odeslán</th><th>Mluvili jsme o ní</th></tr>
    <?php foreach ($jobs as $j): ?>
    <tr><td><?= $h($j['name']) ?><?= $j['published'] ? '' : ' (nezveřejněná)' ?></td><td><?= (int) $j['interests'] ?></td><td><?= (int) $j['talked'] ?></td></tr>
    <?php endforeach; ?>
</table>
