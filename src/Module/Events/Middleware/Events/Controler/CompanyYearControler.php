<?php

namespace Events\Middleware\Events\Controler;

use Events\Service\Company\CompanyYearException;
use Events\Service\Company\CompanyYearRules;
use Events\Service\Company\CompanyYearService;
use FrontControler\FrontControlerAbstract;
use Pes\Http\Request\RequestParams;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Status\Model\Enum\FlashSeverityEnum;
use Site\ConfigurationCache;
use Status\Model\Repository\StatusFlashRepo;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Model\Repository\StatusSecurityRepo;

/**
 * I0 (#181): převzetí údajů o firmě (a) a pozic (b) z minulých ročníků zástupcem firmy, zveřejnění firmy, IČ firmy.
 * Routy jen se zapnutým přepínačem vp.firmy-rocniky (EventsRouteCatalog). Zadání docs/vp/zadani/I0.md.
 */
class CompanyYearControler extends FrontControlerAbstract {

    public function __construct(
            StatusSecurityRepo $statusSecurityRepo,
            StatusFlashRepo $statusFlashRepo,
            StatusPresentationRepo $statusPresentationRepo,
            private CompanyYearService $companyYear) {
        parent::__construct($statusSecurityRepo, $statusFlashRepo, $statusPresentationRepo);
    }

    private function role(): ?string {
        $loginAggregate = $this->statusSecurityRepo->getClone()->getLoginAggregate();
        return isset($loginAggregate) ? $loginAggregate->getCredentials()?->getRoleFk() : null;
    }

    private function isAdmin(): bool {
        return $this->role() === ConfigurationCache::auth()['roleEventsAdministrator'];
    }

    private function loginName(): ?string {
        $name = $this->getLoginUserName();
        return ($name === null || $name === '') ? null : (string) $name;
    }

    /** POST events/v1/company/:companyId/takeover – (a) údaje o firmě z posledního ročníku do aktuálního ročníku. */
    public function takeOverCompany(ServerRequestInterface $request, $companyId): ResponseInterface {
        $login = $this->loginName();
        if ($login === null) {
            $this->addFlashMessage('Pro převzetí údajů se přihlaste.', FlashSeverityEnum::WARNING);
            return $this->redirectSeeLastGet($request);
        }
        try {
            $this->companyYear->takeOverCompany((int) $companyId, $login, $this->isAdmin());
            $current = $this->companyYear->currentVersion();
            $this->addFlashMessage("Údaje o firmě jsou převzaté do ročníku $current. Zkontrolujte je, převezměte pozice a firmu zveřejněte.",
                FlashSeverityEnum::SUCCESS);
        } catch (CompanyYearException $e) {
            $this->addFlashMessage($e->getMessage(), FlashSeverityEnum::WARNING);
        }
        return $this->redirectSeeLastGet($request);
    }

    /** POST events/v1/company/:companyId/takeoverjobs – (b) vybrané pozice z minulých ročníků (pole jobs[]). */
    public function takeOverJobs(ServerRequestInterface $request, $companyId): ResponseInterface {
        $login = $this->loginName();
        if ($login === null) {
            $this->addFlashMessage('Pro převzetí pozic se přihlaste.', FlashSeverityEnum::WARNING);
            return $this->redirectSeeLastGet($request);
        }
        $jobs = (new RequestParams())->getParsedBodyParam($request, 'jobs', []);
        $jobs = is_array($jobs) ? $jobs : [];
        try {
            $count = $this->companyYear->takeOverJobs((int) $companyId, $jobs, $login, $this->isAdmin());
            $this->addFlashMessage($count > 0
                    ? "Převzato pozic: $count. Pozice jsou nezveřejněné – upravte je a zveřejněte."
                    : 'Vybrané pozice už byly převzaté dříve.',
                $count > 0 ? FlashSeverityEnum::SUCCESS : FlashSeverityEnum::INFO);
        } catch (CompanyYearException $e) {
            $this->addFlashMessage($e->getMessage(), FlashSeverityEnum::WARNING);
        }
        return $this->redirectSeeLastGet($request);
    }

    /** POST events/v1/company/:companyId/publish – zveřejnění (published=1) nebo skrytí (published=0) firmy. */
    public function publishCompany(ServerRequestInterface $request, $companyId): ResponseInterface {
        $login = $this->loginName();
        $published = (bool) (new RequestParams())->getParsedBodyParam($request, 'published', 0);
        try {
            if ($login === null) {
                throw new CompanyYearException('Pro zveřejnění firmy se přihlaste.');
            }
            $this->companyYear->setCompanyPublished((int) $companyId, $published, $login, $this->isAdmin());
            $this->addFlashMessage($published ? 'Firma je zveřejněná.' : 'Firma je skrytá (nezveřejněná).', FlashSeverityEnum::SUCCESS);
        } catch (CompanyYearException $e) {
            $this->addFlashMessage($e->getMessage(), FlashSeverityEnum::WARNING);
        }
        return $this->redirectSeeLastGet($request);
    }

    /** POST events/v1/company/:companyId/registrationnumber – IČ firmy (administrátor eventů); stejné IČ dostanou i firmy
     *  téhož názvu v jiných ročnících bez IČ (parametr all=1). */
    public function setRegistrationNumber(ServerRequestInterface $request, $companyId): ResponseInterface {
        if (!$this->isAdmin()) {
            $this->addFlashMessage('Nemáte oprávnění.', FlashSeverityEnum::WARNING);
            return $this->redirectSeeLastGet($request);
        }
        $params = new RequestParams();
        $value = CompanyYearRules::normalizeRegistrationNumber($params->getParsedBodyParam($request, 'registration_number', ''));
        if ($value !== null && !CompanyYearRules::isValidRegistrationNumber($value)) {
            $this->addFlashMessage('IČ může obsahovat jen písmena, číslice a pomlčku (nejvýš 20 znaků).', FlashSeverityEnum::WARNING);
            return $this->redirectSeeLastGet($request);
        }
        try {
            $count = $this->companyYear->setRegistrationNumber((int) $companyId, $value, (bool) $params->getParsedBodyParam($request, 'all', 0));
            $this->addFlashMessage($value === null ? 'IČ je smazané.' : "IČ uloženo (firem: $count).", FlashSeverityEnum::SUCCESS);
        } catch (CompanyYearException $e) {
            $this->addFlashMessage($e->getMessage(), FlashSeverityEnum::WARNING);
        }
        return $this->redirectSeeLastGet($request);
    }
}
