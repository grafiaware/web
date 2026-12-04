<?php
use Pes\View\Renderer\PhpTemplateRendererInterface;
/** @var PhpTemplateRendererInterface $this */

use Access\Enum\RoleEnum;
use Component\ViewModel\StatusViewModel;
use Component\ViewModel\StatusViewModelInterface;
use Events\Service\Company\CompanyYearRules;
use Events\Service\Company\CompanyYearService;

/**
 * I0 (#181, #182): převzetí údajů o firmě a pozic z minulých ročníků v profilu zástupce firmy (přepínač vp.firmy-rocniky).
 * Standardní PHP šablona – po rozhodnutí o Components (Z15) se převede.
 *
 * Volitelná proměnná $companyId – firma vybraná zástupcem (profil firmy).
 */

/** @var StatusViewModelInterface $statusViewModel */
$statusViewModel = $container->get(StatusViewModel::class);
$loginName = (string) $statusViewModel->getUserLoginName();
$role = $statusViewModel->getUserRole();
if ($loginName === '' || !in_array($role, [RoleEnum::REPRESENTATIVE, RoleEnum::EVENTS_ADMINISTRATOR], true)) {
    return;
}
/** @var CompanyYearService $companyYear */
$companyYear = $container->get(CompanyYearService::class);
$current = $companyYear->currentVersion();
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
$selected = isset($companyId) ? $companyYear->company((int) $companyId) : null;
$offers = $companyYear->takeOverOffers($loginName);
?>
<div class="ui segment" id="rocnik">
    <h3 class="ui header">Ročník <?= $h($current) ?></h3>

<?php if ($offers): ?>
    <h4>Převzít údaje o firmě z minulého ročníku</h4>
    <p>Převezmou se údaje o firmě, kontakty, adresa, sítě a zástupci z posledního ročníku, kdy firma vystavovala.
       Pozice vyberete potom. Převzaté údaje nejsou zveřejněné, dokud firmu nezveřejníte.</p>
    <div class="ui list">
    <?php foreach ($offers as $offer): ?>
        <div class="item">
            <strong><?= $h($offer['name']) ?></strong> (ročník <?= $h(CompanyYearRules::yearOf((string) $offer['version_fk']) ?? $offer['version_fk']) ?>)
            <?php if ($offer['missing_registration']): ?>
                – <em>firma nemá vyplněné IČ, převzetí není možné. Obraťte se na organizátora veletrhu.</em>
            <?php else: ?>
                <form method="POST" action="events/v1/company/<?= (int) $offer['id'] ?>/takeover#rocnik" style="display: inline; margin-left: 1em;">
                    <button class="ui small primary button" type="submit">Převzít údaje do ročníku <?= $h($current) ?></button>
                </form>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($selected && (string) $selected['version_fk'] === $current): ?>
    <?php $published = (string) $selected['published'] !== '0'; ?>
    <h4>Zveřejnění firmy</h4>
    <form method="POST" action="events/v1/company/<?= (int) $selected['id'] ?>/publish#rocnik">
        <p>Firma <strong><?= $h($selected['name']) ?></strong> je <?= $published ? 'zveřejněná' : '<strong>nezveřejněná</strong>' ?>.</p>
        <input type="hidden" name="published" value="<?= $published ? 0 : 1 ?>">
        <button class="ui small <?= $published ? '' : 'green' ?> button" type="submit"><?= $published ? 'Skrýt firmu' : 'Zveřejnit firmu' ?></button>
    </form>

    <?php $reg = CompanyYearRules::normalizeRegistrationNumber($selected['registration_number'] ?? null); ?>
    <h4>Převzít pozice z minulých ročníků</h4>
    <?php if ($reg === null): ?>
        <p><em>Firma nemá vyplněné IČ – pozice z minulých ročníků nelze dohledat. Obraťte se na organizátora veletrhu.</em></p>
    <?php else: ?>
        <?php $pastJobs = $companyYear->pastJobs($reg); ?>
        <?php if (!$pastJobs): ?>
            <p>Firma v minulých ročnících nemá žádné pozice.</p>
        <?php else: ?>
            <p>Vybrané pozice se zkopírují jako nezveřejněné – pak je upravte a zveřejněte.</p>
            <form method="POST" action="events/v1/company/<?= (int) $selected['id'] ?>/takeoverjobs#rocnik" class="ui form">
                <?php $year = null; foreach ($pastJobs as $job): ?>
                    <?php if ($job['year'] !== $year): $year = $job['year']; ?>
                        <h5 class="ui header">Ročník <?= $h($year) ?></h5>
                    <?php endif; ?>
                    <div class="field">
                        <div class="ui checkbox">
                            <input type="checkbox" name="jobs[]" value="<?= (int) $job['id'] ?>" id="job-<?= (int) $job['id'] ?>" <?= $job['taken'] ? 'disabled' : '' ?>>
                            <label for="job-<?= (int) $job['id'] ?>"><?= $h($job['nazev']) ?><?= $job['misto_vykonu'] ? ' – ' . $h($job['misto_vykonu']) : '' ?><?= $job['taken'] ? ' (už převzato)' : '' ?></label>
                        </div>
                    </div>
                <?php endforeach; ?>
                <button class="ui small primary button" type="submit">Převzít vybrané pozice</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
<?php elseif ($selected && !$offers): ?>
    <p>Vybraná firma je z ročníku <?= $h($selected['version_fk']) ?>. Pro práci s ročníkem <?= $h($current) ?> vyberte firmu ročníku <?= $h($current) ?>.</p>
<?php endif; ?>
</div>
