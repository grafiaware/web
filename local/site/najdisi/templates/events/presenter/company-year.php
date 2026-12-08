<?php
use Pes\Core\Text\Html;
use Pes\View\Renderer\PhpTemplateRendererInterface;
/** @var PhpTemplateRendererInterface $this */

use Events\Model\Repository\CompanyParameterRepo;
use Events\Model\Repository\CompanyParameterRepoInterface;
use Events\Model\Repository\CompanyRepo;
use Events\Model\Repository\JobRepo;
use Events\Service\Company\CompanyYearService;

/**
 * I0 (#181): jedna šablona stránky firmy v ročníku (presenter).
 *
 * Proměnné: $companyId (company_id_from_item_title.php), $version_fk (ročník stránky), volitelně $archive (bool) –
 * bez něj se archiv určí z ročníku (company_version.archive, CompanyYearService::isArchive()).
 * - archivní ročník: údaje o firmě a adresa bez kontaktů, z pozic jen názvy,
 * - ostatní ročníky: vše zveřejněné (info, kontakty, adresa, pozice podle limitu).
 * Nezveřejněná firma (převzatá a dosud nezveřejněná) se neukáže.
 */

if (isset($companyId)) {
    /** @var CompanyYearService $companyYear */
    $companyYear = $container->get(CompanyYearService::class);
    $archive = $archive ?? $companyYear->isArchive((string) $version_fk);
    $company = $container->get(CompanyRepo::class)->get($companyId);

    if (isset($company) && (string) ($company->getPublished() ?? '1') === '0') {
        echo Html::p("Firma zatím není zveřejněná.", ["class"=>"ui segment"]);
    } elseif ($archive) {
        echo Html::tag('div', ['class'=>'cascade nazev-firmy', 'data-red-apiuri'=>"events/v1/data/company/$companyId"]);
        echo Html::tag('div', ['class'=>'cascade', 'data-red-apiuri'=>"events/v1/data/company/$companyId/companyinfo"]);
        echo Html::tag('div', ['class'=>'cascade', 'data-red-apiuri'=>"events/v1/data/company/$companyId/companyaddress"]);
        $jobs = $container->get(JobRepo::class)->find("company_id = :company_id AND published = 1 ORDER BY nazev", ['company_id' => $companyId]);
        if ($jobs) {
            $items = '';
            foreach ($jobs as $job) {
                $items .= Html::tag('div', ['class'=>'item'], htmlspecialchars((string) $job->getNazev(), ENT_QUOTES));
            }
            echo Html::tag('div', ['class'=>'ui segment'],
                Html::tag('h4', [], "Pozice v ročníku " . htmlspecialchars((string) $version_fk, ENT_QUOTES))
                . Html::tag('div', ['class'=>'ui list'], $items));
        }
    } else {
        /** @var CompanyParameterRepoInterface $companyParameterRepo */
        $companyParameterRepo = $container->get(CompanyParameterRepo::class);
        $companyParameter = $companyParameterRepo->get($companyId);
        $jobLimit = isset($companyParameter) ? $companyParameter->getJobLimit() : null;

        echo Html::tag('div', ['class'=>'cascade nazev-firmy', 'data-red-apiuri'=>"events/v1/data/company/$companyId"]);
        echo Html::tag('div', ['class'=>'cascade', 'data-red-apiuri'=>"events/v1/data/company/$companyId/companyinfo"]);
        echo Html::tag('div', ['class'=>'cascade', 'data-red-apiuri'=>"events/v1/data/company/$companyId/companycontact"]);
        echo Html::tag('div', ['class'=>'cascade', 'data-red-apiuri'=>"events/v1/data/company/$companyId/companyaddress"]);
        if (!isset($jobLimit) || $jobLimit != 0) {
            echo Html::tag('div', ['class'=>'cascade', 'data-red-apiuri'=>"events/v1/data/company/$companyId/job"]);
        }
    }
}
