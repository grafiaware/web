<?php
use Pes\View\Renderer\PhpTemplateRendererInterface;
/** @var PhpTemplateRendererInterface $this */

use Events\Model\Repository\CompanyRepo;
use Events\Service\Company\CompanyYearService;

/**
 * I0 (#181): IČ firem v administraci (role events_administrator, přepínač vp.firmy-rocniky).
 * IČ určuje firmu napříč ročníky – bez něj zástupce nemůže převzít údaje ani pozice z minulých ročníků.
 */
$companyYear = $container->get(CompanyYearService::class);
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
$companies = $container->get(CompanyRepo::class)->find("1 ORDER BY name, version_fk DESC", []);
?>
<div class="ui segment" id="ic-firem">
    <h4 class="ui header">IČ firem (aktuální ročník <?= $h($companyYear->currentVersion()) ?>)</h4>
    <p>IČ z veřejného rejstříku zůstává při přejmenování firmy. „Všem ročníkům“ = stejné IČ dostanou i firmy stejného názvu
       v jiných ročnících, které IČ nemají.</p>
    <table class="ui compact celled table">
        <thead><tr><th>Firma</th><th>Ročník</th><th>Zveřejněná</th><th>IČ</th></tr></thead>
        <tbody>
        <?php foreach ($companies as $company): ?>
            <tr>
                <td><?= $h($company->getName()) ?></td>
                <td><?= $h($company->getVersionFk()) ?></td>
                <td><?= (string) ($company->getPublished() ?? '1') === '0' ? 'ne' : 'ano' ?></td>
                <td>
                    <form method="POST" action="events/v1/company/<?= (int) $company->getId() ?>/registrationnumber#ic-firem" class="ui mini form" style="display: flex; gap: .5em; align-items: center;">
                        <input type="text" name="registration_number" value="<?= $h($company->getRegistrationNumber()) ?>" maxlength="20" size="12">
                        <label><input type="checkbox" name="all" value="1" checked> všem ročníkům</label>
                        <button class="ui mini button" type="submit">Uložit</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
