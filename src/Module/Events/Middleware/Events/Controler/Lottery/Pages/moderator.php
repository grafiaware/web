<?php
/** B1 (#234, krok 4): moderátor losování – kolo, „Losovat další cenu“, velký výherce, historie. */
/** @var array<int, array> $rounds kola otevřených losování (s 'lottery', 'available') */
/** @var array|null $round */
/** @var array|null $last poslední platný výherce kola */
/** @var array $roundWinners */
/** @var array $lotteryWinners */
/** @var int $participants */
/** @var bool $isAdmin */
/** @var bool $allRounds true = všechna kola, false = jen dnešní (výchozí) */
/** @var bool $anyRounds je vůbec nějaké kolo otevřeného losování */
/** @var bool $gameEnabled D2: hra stánků zapnutá – u kol se ukazuje druh losování */
use Events\Middleware\Events\Controler\Lottery\LotteryModeratorControler;
use Events\Service\Lottery\LotteryService;
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
$t = fn($v) => (new DateTimeImmutable($v))->format('j. n. Y G:i');
$kola = $allRounds ? '&kola=' . LotteryModeratorControler::ALL_ROUNDS : '';
$kind = fn(array $r) => !empty($gameEnabled) ? LotteryService::kindLabel(LotteryService::kindOf($r)) : '';   // D2
$render = fn(array $winners) => (function () use ($winners) { include __DIR__ . '/_history-table.php'; })();
?>
<?php if ($round === null): ?>
    <div class="card"><p><?= $anyRounds && !$allRounds ? 'Dnes není žádné kolo losování.' : 'Není otevřené žádné losování s koly.' ?></p></div>
<?php else: ?>
<div class="card">
    <?php if ($kind($round) !== ''): ?><p class="muted" style="margin:0"><b><?= $h($kind($round)) ?></b></p><?php endif; ?>
    <h1><?= $h($round['lottery']['name']) ?><?= \Events\Service\Lottery\LotteryService::isTestLottery($round['lottery']) ? ' (zkušební)' : '' ?>
        – kolo <?= $h($t($round['draw_at'])) ?></h1>
    <p class="muted">Účastníků s platným losem: <?= (int) $participants ?> · zbývá cen: <?= (int) $round['available'] ?></p>
    <form method="POST" action="events/v1/lottery/moderator/draw/<?= (int) $round['id'] ?>">
        <?php if ($allRounds): ?><input type="hidden" name="kola" value="<?= $h(LotteryModeratorControler::ALL_ROUNDS) ?>"><?php endif; ?>
        <button type="submit" class="big" <?= $round['available'] > 0 ? '' : 'disabled' ?>>Losovat další cenu</button>
    </form>
</div>
<div class="card" style="text-align:center">
    <?php if ($last === null): ?>
        <p class="muted">V tomto kole zatím nikdo nevyhrál.</p>
    <?php else: ?>
        <p class="muted">Vyhrává</p>
        <div class="winner" style="font-size:40px; font-weight:bold"><?= $h($last['display_name']) ?></div>
        <p style="font-size:24px"><?= $h($last['prize_name']) ?></p>
        <p><b>Dostavte se prosím na pódium.</b></p>
        <?php if ((int) $round['substitute'] === 1 && $last['status'] === 'drawn'): ?>
            <form method="POST" action="events/v1/lottery/moderator/substitute/<?= (int) $last['id'] ?>"
                  onsubmit="return confirm('Výherce se nedostavil – výhra propadne a vylosuje se náhradník. Pokračovat?');">
                <?php if ($allRounds): ?><input type="hidden" name="kola" value="<?= $h(LotteryModeratorControler::ALL_ROUNDS) ?>"><?php endif; ?>
                <button type="submit" class="secondary">Nedostavil se – losovat náhradníka</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</div>
<div class="card">
    <h2>Vylosovaní v tomto kole</h2>
    <?php $render($roundWinners); ?>
</div>
<div class="card">
    <h2>Vylosovaní v celém losování</h2>
    <?php $render($lotteryWinners); ?>
</div>
<?php endif; ?>
<div class="card">
    <h2>Kola</h2>
    <p class="row">
        <a class="btn <?= $allRounds ? 'secondary' : '' ?>" href="events/v1/lottery/moderator"<?= $allRounds ? '' : ' aria-current="true"' ?>>Jen dnešní kola losování</a>
        <a class="btn <?= $allRounds ? '' : 'secondary' ?>" href="events/v1/lottery/moderator?kola=<?= $h(LotteryModeratorControler::ALL_ROUNDS) ?>"<?= $allRounds ? ' aria-current="true"' : '' ?>>Všechna kola losování</a>
    </p>
    <?php if (!$rounds): ?>
        <p class="muted"><?= $allRounds ? 'Žádné kolo.' : 'Dnes není žádné kolo.' ?></p>
    <?php endif; ?>
    <div class="row">
        <?php foreach ($rounds as $r): ?>
            <a class="btn <?= $round !== null && (int) $r['id'] === (int) $round['id'] ? '' : 'secondary' ?>"
               href="events/v1/lottery/moderator?round=<?= (int) $r['id'] ?><?= $h($kola) ?>"><?= \Events\Service\Lottery\LotteryService::isTestLottery($r['lottery']) ? 'zkouška ' : '' ?><?= $kind($r) !== '' ? $h($kind($r)) . ' ' : '' ?><?= $h($t($r['draw_at'])) ?> (zbývá <?= (int) $r['available'] ?>)</a>
        <?php endforeach; ?>
    </div>
    <?php if ($isAdmin && $round !== null): ?>
        <p class="muted">Odkaz na promítání vytvoříte v nastavení losování.</p>
    <?php endif; ?>
</div>
