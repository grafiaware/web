<?php
/** D1: přehled losování. */
/** @var array $lotteries */
/** @var bool $isAdmin */
use Events\Service\Lottery\LotteryService;
use Events\Service\Lottery\TextLimits;
?>
<div class="card">
    <h1>Losování</h1>
    <?php if (!$lotteries): ?><p class="muted">Zatím žádné losování.</p><?php endif; ?>
    <table>
        <?php foreach ($lotteries as $l): ?>
        <tr>
            <td><a href="events/v1/lottery/<?= (int) $l['id'] ?>"><b><?= htmlspecialchars($l['name']) ?></b></a>
                <?php if (LotteryService::isTestLottery($l)): ?><span class="muted">(zkušební)</span><?php endif; ?></td>
            <td><?= htmlspecialchars(LotteryService::STATUSES[$l['status']] ?? $l['status']) ?></td>
            <td><a class="btn small" href="events/v1/lottery/<?= (int) $l['id'] ?>/scanner">Skener</a></td>
        </tr>
        <?php endforeach; ?>
    </table>
</div>
<?php if ($isAdmin): ?>
<div class="card">
    <h2>Nové losování</h2>
    <form method="POST" action="events/v1/lottery">
        <label for="name">Název</label><input type="text" id="name" name="name" maxlength="<?= TextLimits::LOTTERY['name'] ?>" required placeholder="např. Veletrh 2027 – na místě">
        <label><input type="checkbox" name="test" value="1"> Zkušební losování</label>
        <p class="muted">Pro zkoušku obsluhy před veletrhem: návštěvníkům se nenabízí, zapojíte do něj testery, skeny před začátkem
            veletrhu vydávají losy jen ve zkušebních losováních. Příznak nejde později změnit; po zkoušce losování smažte.</p>
        <p><button type="submit">Založit</button></p>
    </form>
</div>
<?php endif; ?>
