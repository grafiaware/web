<?php

namespace Auth\Middleware\Login\Controler;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;

use Access\Consent\ConsentConfig;
use Auth\Service\Consent\ConsentService;
use Auth\Service\Consent\ConsentDeletionService;
use Auth\Service\LoginTokenService;
use Status\Model\Repository\StatusSecurityRepo;
use Status\Model\Repository\StatusFlashRepo;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Model\Enum\FlashSeverityEnum;

/**
 * C1 (#263): administrace souhlasů – přehled účelů a verzí (provizorní texty), počty, rozeslání nových podmínek
 * (dávkově), e-maily s údaji a smazání po lhůtě (dávkově, bez cronu Z2).
 *
 * GET  /auth/v1/admin/consents
 * POST /auth/v1/admin/consents/newterms  – dávka e-mailů s podmínkami (u stávajících údajů naplánuje smazání k termínu)
 * POST /auth/v1/admin/consents/deletions – dávka: e-maily s údaji (termín do 24 h), smazání po termínu
 */
class ConsentAdminControler extends LoginControlerAbstract {

    use StaffPagesTrait;

    public function __construct(
            StatusSecurityRepo $statusSecurityRepo,
            StatusFlashRepo $statusFlashRepo,
            StatusPresentationRepo $statusPresentationRepo,
            private ConsentService $consents,
            private ConsentDeletionService $deletions) {
        parent::__construct($statusSecurityRepo, $statusFlashRepo, $statusPresentationRepo);
    }

    public function page(ServerRequestInterface $request): ResponseInterface {
        if (!$this->isAdmin()) {
            return $this->staffPage($request, 'Přístup odepřen', 'denied.php', [], 403);
        }
        $config = $this->consents->config();
        $purposes = [];
        foreach ($config->purposes() as $p) {
            $purposes[] = ['key' => $p, 'version' => $config->version($p), 'provisional' => $config->isProvisional($p)];
        }
        return $this->staffPage($request, 'Souhlasy', 'consent-admin.php', [
            'adminNav' => true,
            'purposes' => $purposes,
            'current' => $config->version(ConsentConfig::VISITOR_DATA),
            'overview' => $this->consents->overview(),
            'deadline' => $config->existingDataDeadline()?->format('j. n. Y'),
            'revokeDays' => $config->revokeDays(),
            'wide' => true,
        ]);
    }

    public function newTerms(ServerRequestInterface $request): ResponseInterface {
        if (!$this->isAdmin()) {
            return $this->staffPage($request, 'Přístup odepřen', 'denied.php', [], 403);
        }
        $days = $this->consents->config()->newTermsLinkDays();
        $linkEnabled = $this->featureFlags()->isEnabled('vp.prihlaseni-odkazem');
        $tokens = $this->container->get(LoginTokenService::class);
        $result = $this->deletions->mailNewTerms($this->authMailer(), function (string $login) use ($request, $tokens, $days, $linkEnabled) {
            if (!$linkEnabled) {
                return $this->absoluteUrl($request, '');
            }
            return $this->absoluteUrl($request, 'auth/v1/loginlink/' . $tokens->issue($login, LoginTokenService::PURPOSE_LOGIN, $days * 24 * 60));
        });
        $this->addFlashMessage("Odesláno e-mailů s podmínkami: {$result['sent']}, zbývá: {$result['remaining']}.",
            $result['errors'] ? FlashSeverityEnum::WARNING : FlashSeverityEnum::SUCCESS);
        foreach (array_slice($result['errors'], 0, 5) as $e) {
            $this->addFlashMessage($e, FlashSeverityEnum::WARNING);
        }
        return $this->createResponseRedirectSeeOther($request, 'auth/v1/admin/consents');
    }

    public function deletions(ServerRequestInterface $request): ResponseInterface {
        if (!$this->isAdmin()) {
            return $this->staffPage($request, 'Přístup odepřen', 'denied.php', [], 403);
        }
        $result = $this->deletions->processDue($request, $this->authMailer());
        $this->addFlashMessage("E-mailů s údaji: {$result['mailed']}, smazáno účtů: {$result['deleted']}.",
            $result['errors'] ? FlashSeverityEnum::WARNING : FlashSeverityEnum::SUCCESS);
        foreach (array_slice($result['errors'], 0, 5) as $e) {
            $this->addFlashMessage($e, FlashSeverityEnum::WARNING);
        }
        return $this->createResponseRedirectSeeOther($request, 'auth/v1/admin/consents');
    }

    private function isAdmin(): bool {
        $role = $this->statusSecurityRepo->get()?->getLoginAggregate()?->getCredentials()?->getRoleFk();
        return in_array($role, StaffAdminControler::ADMIN_ROLES, true);
    }
}
