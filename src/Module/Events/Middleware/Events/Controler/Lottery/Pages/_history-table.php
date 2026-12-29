<?php
/** B1 (#234): tabulka vylosovaných (nejnovější nahoře) – moderátor, historie u výdeje výher. */
/** @var array $winners */
// D2: druh losování u výhry jen se zapnutou hrou stánků
$kinds = \Application\Feature\FeatureFlags::fromConfiguration()->isEnabled(\Events\Service\Lottery\LotteryService::FEATURE_GAME);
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
        <tr><th>Čas</th><?= $kinds ? '<th>Losování</th>' : '' ?><th>Výherce</th><th>Cena</th><th>Stav</th></tr>
        <?php foreach ($winners as $w): [$label, $cls] = $state[$w['status']] ?? [$w['status'], '']; ?>
            <tr class="<?= $cls ?>">
                <td><?= $h($w['drawn'] ? (new DateTimeImmutable($w['drawn']))->format('G:i') : '') ?></td>
                <?php if ($kinds): ?><td><?= $h(\Events\Service\Lottery\LotteryService::kindLabel($w['round_kind'] ?? \Events\Service\Lottery\LotteryService::KIND_VISITORS)) ?></td><?php endif; ?>
                <td><?= $h($w['display_name']) ?></td>
                <td><?= $h($w['prize_name']) ?></td>
                <td><?= $h($label) ?></td>
            </tr>
        <?php endforeach; ?>
    </table>
<?php endif; ?>
