<?php
/** B3 (#259): návštěvník – navštívené stánky, pozice firem se značkami, zájem o pozici, losy do hry stánků (D2). */
/** @var array $stands */
/** @var bool $mayUseData */
/** @var array $profileRaw */
/** @var array{stands: int, tickets: int, toNext: ?int} $progress */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
?>
<h1>Navštívené stánky</h1>
<?php if ($progress['tickets'] > 0 || $progress['toNext'] !== null): ?>
<p><b>Hra stánků.</b> Navštívené stánky: <b><?= (int) $progress['stands'] ?></b>. Losy do hry: <b><?= (int) $progress['tickets'] ?></b>
    <?= $progress['toNext'] !== null ? ' – do dalšího losu do hry chybí ' . (int) $progress['toNext'] . ' ' . ((int) $progress['toNext'] === 1 ? 'stánek' : ((int) $progress['toNext'] < 5 ? 'stánky' : 'stánků')) . '.' : '' ?>
    Losy do hry hrají v kolech hry stánků, když jste zapojeni do losování a máte platnou vstupenku.</p>
<?php endif; ?>
<?php if (!$stands): ?>
<p>Zatím žádné. Když necháte zástupce firmy na stánku naskenovat svou vstupenku, firma se tu objeví i s nabídkou pozic.</p>
<?php endif; ?>
<?php if ($stands && !$mayUseData): ?>
<p class="muted">Zájem o pozici můžete odeslat po udělení <a href="auth/v1/consent">souhlasu se zpracováním osobních údajů</a>.</p>
<?php endif; ?>
<?php foreach ($stands as $s): ?>
<h2><?= $h($s['company']) ?><?= $s['test'] ? ' (zkušební)' : '' ?></h2>
<p class="muted">Návštěva <?= $h((new DateTimeImmutable($s['created']))->format('j. n. H:i')) ?></p>
<table>
    <?php foreach ($s['jobs'] as $j): ?>
    <tr>
        <td><?= $h($j['name']) ?>
            <?= $j['myTalked'] ? '<br><small>mluvili jsme o ní</small>' : '' ?></td>
        <td style="text-align:right">
            <?php if ($j['myInterest']): ?>
                <small>zájem odeslán</small>
            <?php elseif ($mayUseData && $profileRaw): ?>
                <form method="POST" action="events/v1/job/<?= (int) $j['id'] ?>/jobrequest" onsubmit="return confirm('Odeslat údaje z profilu zaměstnavateli?');">
                    <?php foreach (['prefix' => 'prefix', 'name' => 'name', 'surname' => 'surname', 'postfix' => 'postfix', 'phone' => 'phone',
                        'cv-education-text' => 'cv_education_text', 'cv-skills-text' => 'cv_skills_text'] as $field => $col): ?>
                    <input type="hidden" name="<?= $field ?>" value="<?= $h($profileRaw[$col] ?? '') ?>">
                    <?php endforeach; ?>
                    <button type="submit" class="small">Mám zájem</button>
                </form>
            <?php elseif ($mayUseData): ?>
                <small>Nejdřív vyplňte profil návštěvníka</small>
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$s['jobs']): ?><tr><td>Firma zatím nemá zveřejněné pozice.</td></tr><?php endif; ?>
</table>
<?php endforeach; ?>
<p><a href="events/v1/ticket/page">Moje vstupenka</a></p>
