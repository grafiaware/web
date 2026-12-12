<?php

namespace Auth\Middleware\Login\Controler;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;

use Access\Consent\ConsentConfig;
use Auth\Model\Dao\RegistrationDao;
use Auth\Service\Consent\ConsentService;
use Auth\Service\Consent\ConsentSession;
use Auth\Service\Consent\ConsentDeletionService;
use Auth\Service\Consent\EventsConsentClient;
use Status\Model\Repository\StatusSecurityRepo;
use Status\Model\Repository\StatusFlashRepo;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Model\Enum\FlashSeverityEnum;

use Pes\Http\Request\RequestParams;
use Pes\View\Renderer\PhpTemplateRenderer;
use Pes\View\ViewFactory;

/**
 * C1 (#263, docs/vp/zadani/C1.md): souhlas návštěvníka se zpracováním údajů (krok 1), odpočet před smazáním, odvolání.
 *
 * GET  /auth/v1/consent         – stránka souhlasu (po přihlášení bez platného souhlasu, nové podmínky, odpočet)
 * POST /auth/v1/consent         – udělení souhlasu (zaškrtnutí povinné, zruší naplánované smazání)
 * GET  /auth/v1/consent/revoke  – stránka odvolání
 * POST /auth/v1/consent/revoke  – odvolání: lhůta před smazáním, e-mail s termínem
 */
class ConsentControler extends LoginControlerAbstract {

    public function __construct(
            StatusSecurityRepo $statusSecurityRepo,
            StatusFlashRepo $statusFlashRepo,
            StatusPresentationRepo $statusPresentationRepo,
            private ConsentService $consents) {
        parent::__construct($statusSecurityRepo, $statusFlashRepo, $statusPresentationRepo);
    }

    public function page(ServerRequestInterface $request): ResponseInterface {
        $login = $this->visitorLogin();
        if ($login === null) {
            return $this->notVisitor($request);
        }
        $config = $this->consents->config();
        $state = $this->consents->state($login);
        if ($state['deletionDue'] !== null && $state['deletionDue'] <= date('Y-m-d H:i:s')) {
            try {   // lhůta uplynula – smazání při přihlášení (bez cronu Z2)
                $this->container->get(ConsentDeletionService::class)->eraseIfDue($request, $this->authMailer(), $login);
                $this->addFlashMessage('Lhůta uplynula – vaše údaje byly smazány. Pokud chcete web dál používat, udělte prosím souhlas.',
                    FlashSeverityEnum::INFO);
            } catch (\Throwable $e) {
                // smazání se zopakuje příště / z administrace
            }
            $state = $this->consents->state($login);
        }
        $this->refreshSession();
        $p = ConsentConfig::VISITOR_DATA;
        if ($state['granted'] && $state['deletionDue'] === null) {
            return $this->render($request, [
                'title' => $config->text($p, 'title'),
                'notice' => '<p>Souhlas se zpracováním údajů je udělen (verze ' . htmlspecialchars((string) $state['version']) . ').</p>',
                'textHtml' => $config->text($p, 'text'),
                'links' => [['href' => $this->getBasePath($request) . 'auth/v1/consent/revoke', 'text' => 'Odvolat souhlas']],
            ]);
        }
        try {
            $this->consents->markShown($login);
        } catch (\Throwable $e) {
            // evidence zobrazení nesmí zabránit souhlasu
        }
        $notice = '';
        if ($state['version'] !== null && !$state['granted']) {
            $notice = '<p>Podmínky zpracování osobních údajů se změnily. Pro další používání profilu prosím potvrďte nové podmínky.</p>';
        }
        return $this->render($request, [
            'title' => $config->text($p, 'title'),
            'textHtml' => $config->text($p, 'text'),
            'notice' => $notice,
            'formAction' => $this->getBasePath($request) . 'auth/v1/consent',
            'checkbox' => $config->text($p, 'checkbox'),
            'buttonText' => $config->text($p, 'button') ?: 'Souhlasím',
            'deletionDue' => $state['deletionDue'],
            'provisional' => $config->isProvisional($p),
        ]);
    }

    public function grant(ServerRequestInterface $request): ResponseInterface {
        $login = $this->visitorLogin();
        if ($login === null) {
            return $this->notVisitor($request);
        }
        if (!(new RequestParams())->getParsedBodyParam($request, 'agree', false)) {
            $this->addFlashMessage('Pro udělení souhlasu zaškrtněte políčko se souhlasem.', FlashSeverityEnum::WARNING);
            return $this->createResponseRedirectSeeOther($request, 'auth/v1/consent');
        }
        $cancelled = $this->consents->grant($login);
        $this->refreshSession();
        $this->mirrorToEvents($request, $login, true);
        $this->addFlashMessage($cancelled ? 'Děkujeme, souhlas je udělen. Smazání vašich údajů je zrušeno.' : 'Děkujeme, souhlas je udělen.',
            FlashSeverityEnum::SUCCESS);
        return $this->createResponseRedirectSeeOther($request, '');
    }

    public function revokePage(ServerRequestInterface $request): ResponseInterface {
        $login = $this->visitorLogin();
        if ($login === null) {
            return $this->notVisitor($request);
        }
        $state = $this->consents->state($login);
        if ($state['version'] === null || $state['deletionDue'] !== null) {
            return $this->createResponseRedirectSeeOther($request, 'auth/v1/consent');   // není co odvolat / lhůta už běží
        }
        $config = $this->consents->config();
        $r = ConsentConfig::REVOKE;
        return $this->render($request, [
            'title' => $config->text($r, 'title') ?: 'Odvolání souhlasu',
            'textHtml' => $config->text($r, 'text', ['days' => $config->revokeDays()]),
            'formAction' => $this->getBasePath($request) . 'auth/v1/consent/revoke',
            'checkbox' => $config->text($r, 'checkbox'),
            'buttonText' => $config->text($r, 'button') ?: 'Odvolat souhlas',
            'provisional' => $config->isProvisional($r),
            'links' => [['href' => $this->getBasePath($request) . 'auth/v1/consent', 'text' => 'Zpět – souhlas neodvolávat']],
        ]);
    }

    public function revoke(ServerRequestInterface $request): ResponseInterface {
        $login = $this->visitorLogin();
        if ($login === null) {
            return $this->notVisitor($request);
        }
        if (!(new RequestParams())->getParsedBodyParam($request, 'agree', false)) {
            $this->addFlashMessage('Pro odvolání souhlasu zaškrtněte potvrzení.', FlashSeverityEnum::WARNING);
            return $this->createResponseRedirectSeeOther($request, 'auth/v1/consent/revoke');
        }
        $due = $this->consents->revoke($login);
        $this->refreshSession();
        $this->mirrorToEvents($request, $login, false);
        $this->mailScheduled($request, $login, $due);
        $this->addFlashMessage('Souhlas je odvolán. Údaje budou smazány ' . (new \DateTimeImmutable($due))->format('j. n. Y H:i')
            . ' – do té doby můžete souhlas udělit znovu.', FlashSeverityEnum::INFO);
        return $this->createResponseRedirectSeeOther($request, 'auth/v1/consent');
    }

    ### pomocné ###

    private function visitorLogin(): ?string {
        $agg = $this->statusSecurityRepo->get()?->getLoginAggregate();
        if ($agg === null || $agg->getCredentials()?->getRoleFk() !== ConsentConfig::SUBJECT_ROLE
                || !$this->consents->config()->isConfigured()) {
            return null;
        }
        return $agg->getLoginName();
    }

    private function notVisitor(ServerRequestInterface $request): ResponseInterface {
        return $this->createActionPageResponse($request, 'Souhlas se zpracováním údajů',
            'Stránka je určena přihlášenému návštěvníkovi veletrhu. Přihlaste se prosím.')->withStatus(403);
    }

    private function refreshSession(): void {
        $security = $this->statusSecurityRepo->get();
        if ($security !== null) {
            ConsentSession::refresh($security, $this->consents, $this->featureFlags());
        }
    }

    /** Zrcadlo stavu do events – firmy během lhůty údaje neuvidí. Chyba se jen přejde (stav se pošle znovu při smazání). */
    private function mirrorToEvents(ServerRequestInterface $request, string $login, bool $granted): void {
        try {
            $this->container->get(EventsConsentClient::class)->state($request, $login, $granted,
                $this->consents->config()->version(ConsentConfig::VISITOR_DATA));
        } catch (\Throwable $e) {
        }
    }

    private function mailScheduled(ServerRequestInterface $request, string $login, string $due): void {
        try {
            $email = (string) ($this->container->get(RegistrationDao::class)->get(['login_name_fk' => $login])['email'] ?? '');
            if ($email === '') {
                return;
            }
            $config = $this->consents->config();
            $d = ConsentConfig::DELETION_MAIL;
            $this->authMailer()->sendConsentMail($email, $config->text($d, 'scheduledSubject'),
                $config->text($d, 'scheduledText', ['due' => (new \DateTimeImmutable($due))->format('j. n. Y H:i')]),
                \Web\Service\PublicBaseUrl::absolute($request, $this->getBasePath($request), 'auth/v1/consent'), 'Udělit souhlas znovu');
            $this->consents->event($login, $d, 'mail_sent', 'odvolání – termín ' . $due);
        } catch (\Throwable $e) {
            // e-mail s termínem nesmí zabránit odvolání
        }
    }

    private function render(ServerRequestInterface $request, array $data): ResponseInterface {
        $html = (string) (new ViewFactory())->phpTemplateView(__DIR__ . '/Pages/consent.php', $data + [
                'title' => '', 'textHtml' => '', 'formAction' => '', 'checkbox' => '', 'buttonText' => '',
                'homeUrl' => $this->getBasePath($request), 'deletionDue' => null, 'notice' => '', 'links' => [], 'provisional' => false,
            ])->setRenderer(new PhpTemplateRenderer());
        return $this->createStringOKResponse($html)->withHeader('Cache-Control', 'no-store');
    }
}
