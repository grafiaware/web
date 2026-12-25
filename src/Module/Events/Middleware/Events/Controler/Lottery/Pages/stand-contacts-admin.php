<?php
/** B3 doplněk: kontakty ze všech stánků – přehled pro administrátora veletrhu (Administrace → Veletrh). */
/** @var array $contacts */
/** @var array<int, string> $companies */
/** @var ?int $companyId */
/** @var string $order */
/** @var bool $test */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
$q = fn(array $p) => 'events/v1/admin/stand-contacts?' . http_build_query(array_filter($p, fn($v) => $v !== null && $v !== ''));
?>
<h1>Kontakty ze stánků<?= $test ? ' (zkušební)' : '' ?></h1>
<form method="GET" action="events/v1/admin/stand-contacts" class="row">
    <select name="company">
        <option value="">Všechny firmy</option>
        <?php foreach ($companies as $id => $name): ?>
        <option value="<?= (int) $id ?>"<?= $companyId === $id ? ' selected' : '' ?>><?= $h($name) ?></option>
        <?php endforeach; ?>
    </select>
    <input type="hidden" name="order" value="<?= $h($order) ?>">
    <button type="submit" class="secondary">Zobrazit</button>
</form>
<p>Řadit:
    <?php foreach (['time' => 'podle času', 'company' => 'podle firmy', 'rating' => 'podle nadějnosti'] as $key => $label): ?>
    <a href="<?= $h($q(['company' => $companyId, 'order' => $key])) ?>" class="btn <?= $order === $key ? '' : 'secondary' ?>"><?= $h($label) ?></a>
    <?php endforeach; ?>
</p>
<p class="muted">Kontaktů: <?= count($contacts) ?>. Údaje návštěvníka na kartě kontaktu jen s platným souhlasem (C1).</p>
<table>
    <tr><th>Čas</th><th>Firma</th><th>Kontakt</th><th>Nadějnost</th><th>Pozice</th><th>Poznámka</th></tr>
    <?php foreach ($contacts as $c): ?>
    <tr>
        <td><?= $h((new DateTimeImmutable((string) $c['created']))->format('j. n. H:i')) ?></td>
        <td><?= $h($c['company_name']) ?></td>
        <td><a href="events/v1/stand/contact/<?= (int) $c['id'] ?>"><?= $h($c['label']) ?></a></td>
        <td><?= $c['rating'] !== null ? $h(number_format((float) $c['rating'], 2, ',', '')) : '–' ?></td>
        <td><?= $h(implode(', ', $c['jobNames'])) ?></td>
        <td><?= $h(mb_strimwidth((string) ($c['note'] ?? ''), 0, 60, '…')) ?></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$contacts): ?><tr><td colspan="6">Zatím žádné kontakty.</td></tr><?php endif; ?>
</table>
