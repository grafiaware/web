<?php
/** B1 (#234): tabulka vylosovaných (nejnovější nahoře) – moderátor, historie u výdeje výher. */
/** @var array $winners */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
$state = [
    'drawn' => ['nepřevzato', 'bad'],
    'claimed' => ['převzato', 'ok'],
    'claimed_office' => ['převzato v sídle', 'ok'],
    'forfeited' => ['propadlo', 'muted'],
];
?>
<?php if (!$winners): ?>
    <p class="muted">Zatím nikdo nevyhrál.</p>
<?php else: ?>
    <table>
        <tr><th>Čas</th><th>Výherce</th><th>Cena</th><th>Stav</th></tr>
        <?php foreach ($winners as $w): [$label, $cls] = $state[$w['status']] ?? [$w['status'], '']; ?>
            <tr class="<?= $cls ?>">
                <td><?= $h($w['drawn'] ? (new DateTimeImmutable($w['drawn']))->format('G:i') : '') ?></td>
                <td><?= $h($w['display_name']) ?></td>
                <td><?= $h($w['prize_name']) ?></td>
                <td><?= $h($label) ?></td>
            </tr>
        <?php endforeach; ?>
    </table>
<?php endif; ?>
