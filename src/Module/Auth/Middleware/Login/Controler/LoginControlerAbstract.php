<?php

/*
 * To change this license header, choose License Headers in Project Properties.
 * To change this template file, choose Tools | Templates
 * and open the template in the editor.
 */

namespace Auth\Middleware\Login\Controler;

// controller
use FrontControler\FrontControlerAbstract;
use Application\Feature\FeatureFlags;
use Auth\Service\AuthMailer;
use Auth\Service\LoginTokenService;
use Auth\Service\Remember\RememberLoginService;
use Auth\Service\Consent\ConsentService;
use Auth\Service\Consent\ConsentSession;
use Pes\Http\Request\RequestParams;
use Auth\Service\DisplayNameService;
use Auth\Service\AccountOrigin;
use Auth\Service\LoginLog;
use Auth\Service\LoginThrottle;
use Auth\Service\RoleGrantPolicy;
use Auth\Model\Dao\LoginProfileDao;
use Auth\Model\Dao\RegistrationDao;
use Auth\Model\Entity\LoginAggregateFullInterface;
use Status\Model\Entity\SecurityInterface;
use Site\ConfigurationCache;
use Mail\MailSettings;
use Mail\MessageFactory\HtmlMessage;
use Pes\Mail\MailInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

// view a template
use \Pes\View\ViewFactory;
use \Pes\View\Renderer\PhpTemplateRenderer;

/**
 * Description of LoginControlerAbstract
 *
 * @author pes2704
 */
class LoginControlerAbstract extends FrontControlerAbstract {

    private ?FeatureFlags $featureFlags = null;

    /**
     * Přepínače funkcí – výchozí z konfigurace aktivní site; v testech lze podstrčit.
     */
    public function setFeatureFlags(FeatureFlags $featureFlags): static {
        $this->featureFlags = $featureFlags;
        return $this;
    }

    protected function featureFlags(): FeatureFlags {
        return $this->featureFlags ??= FeatureFlags::fromConfiguration();
    }

    /**
     * Přihlásí uživatele (nový bezpečnostní kontext v session) a načte jeho osobní jméno (A8) pro zobrazení.
     * Všechna přihlášení v Auth jdou přes tuto metodu.
     */
    protected function startUserContext(LoginAggregateFullInterface $loginAggregateFull, string $method = 'heslo',
            bool $fromConfiguration = false): SecurityInterface {
        $security = $this->statusSecurityRepo->get();
        $security->newContext($loginAggregateFull);
        \Access\Staff\StaffContext::clear($security);   // B1 (#234): kontext obsluhy nastaví jen StaffControler po přihlášení
        if ($this->featureFlags()->isEnabled(RoleGrantPolicy::FEATURE)) {
            // A9: čas posledního přihlášení, vynulování zpomalení, log přihlášení
            $loginName = $loginAggregateFull->getLoginName();
            try {
                if (!$fromConfiguration) {
                    $this->container->get(LoginThrottle::class)->success($loginName);
                }
                $this->container->get(LoginLog::class)->success($loginName, $fromConfiguration ? null : $this->accountOrigin($loginName), $method);
            } catch (\Throwable $e) {
                // log a statistika nesmí zabránit přihlášení
            }
        }
        $displayName = null;
        if ($this->featureFlags()->isEnabled('vp.osobni-jmeno')) {
            $displayName = $this->container->get(DisplayNameService::class)->get($loginAggregateFull->getLoginName());
        }
        $security->setInfo(SecurityInterface::INFO_DISPLAY_NAME, $displayName);
        try {
            $this->consentNeeded = ConsentSession::refresh($security, $this->container->get(ConsentService::class), $this->featureFlags());   // C1
        } catch (\Throwable $e) {
            $this->consentNeeded = false;   // chyba souhlasů nesmí zabránit přihlášení
        }
        return $security;
    }

    /** C1: po startUserContext – má návštěvník vidět stránku souhlasu? */
    private bool $consentNeeded = false;

    /**
     * C1 (#263): po přihlášení návštěvníka bez platného souhlasu (nebo s běžící lhůtou před smazáním) přesměruje
     * na stránku souhlasu místo výchozí odpovědi. Volat s odpovědí přihlášení (před withRememberCookie).
     */
    protected function withConsentRedirect(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        return $this->consentNeeded ? $this->createResponseRedirectSeeOther($request, 'auth/v1/consent') : $response;
    }

    /**
     * A10: zaškrtnuté „Zůstat přihlášen“ (pole `remember`) a povolená role → trvalý token v cookie.
     * Volat po úspěšném přihlášení s odpovědí, kterou kontrolér vrací.
     */
    protected function withRememberCookie(ServerRequestInterface $request, ResponseInterface $response,
            ?LoginAggregateFullInterface $loginAggregateFull): ResponseInterface {
        if ($loginAggregateFull === null || !$this->featureFlags()->isEnabled(RememberLoginService::FEATURE)
                || !(new RequestParams())->getParsedBodyParam($request, RememberLoginService::FIELD, false)) {
            return $response;
        }
        try {
            /** @var RememberLoginService $remember */
            $remember = $this->container->get(RememberLoginService::class);
            $issued = $remember->issue($loginAggregateFull->getLoginName(), $loginAggregateFull->getCredentials()?->getRoleFk());
            if ($issued === null) {
                return $response;
            }
            return $response->withAddedHeader('Set-Cookie', $remember->setCookieHeader($issued[0], $issued[1],
                    $this->getBasePath($request), RememberLoginService::isHttps($request)));
        } catch (\Throwable $e) {
            return $response;   // trvalé přihlášení nesmí zabránit přihlášení
        }
    }

    /** A10: nabídnout zaškrtávátko „Zůstat přihlášen“? */
    protected function rememberFieldEnabled(): bool {
        return $this->featureFlags()->isEnabled(RememberLoginService::FEATURE);
    }

    /** A10: odhlášení – zneplatní token z cookie a cookie smaže. */
    protected function withoutRememberCookie(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        if (!$this->featureFlags()->isEnabled(RememberLoginService::FEATURE)) {
            return $response;
        }
        /** @var RememberLoginService $remember */
        $remember = $this->container->get(RememberLoginService::class);
        $token = (string) ($request->getCookieParams()[$remember->cookieName()] ?? '');
        if ($token === '') {
            return $response;
        }
        try {
            $remember->revoke($token);
        } catch (\Throwable $e) {
            // cookie se smaže i při chybě DB
        }
        return $response->withAddedHeader('Set-Cookie', $remember->setCookieHeader(null, null,
                $this->getBasePath($request), RememberLoginService::isHttps($request)));
    }

    /**
     * A9: typ účtu (self | admin | legacy) – z login_profile.origin, jinak odvozený z registrace.
     */
    protected function accountOrigin(string $loginName): string {
        $stored = $this->container->get(LoginProfileDao::class)->getOrigin($loginName);
        $registration = $stored === null ? $this->container->get(RegistrationDao::class)->get(['login_name_fk' => $loginName]) : null;
        return AccountOrigin::resolve($stored, $registration !== null ? (string) $registration['email'] : null);
    }

    protected function authMailer(): AuthMailer {
        return new AuthMailer(
            $this->container->get(MailInterface::class),
            $this->container->get(HtmlMessage::class),
            MailSettings::fromConfiguration());
    }

    /**
     * Jednoduchá samostatná stránka s jedním tlačítkem (potvrzení registrace, přihlášení odkazem).
     * Akce se provádí až POSTem – GET odkaz z e-mailu může otevřít i bezpečnostní skener pošty.
     */
    protected function createActionPageResponse(ServerRequestInterface $request, string $title, string $text,
            string $formRestUri = '', string $buttonText = '', array $passwordField = [], bool $rememberField = false): ResponseInterface {
        $html = (string) (new ViewFactory())->phpTemplateView(__DIR__ . '/Pages/action.php', [
                'title' => $title,
                'text' => $text,
                'formAction' => $formRestUri === '' ? '' : $this->getBasePath($request) . $formRestUri,
                'buttonText' => $buttonText,
                'homeUrl' => $this->getBasePath($request),
                // A6: volitelné pole pro nové heslo ['name', 'pattern', 'info', 'error']
                'passwordField' => $passwordField,
                'rememberField' => $rememberField,   // A10 Zůstat přihlášen
            ])->setRenderer(new PhpTemplateRenderer());
        return $this->createStringOKResponse($html)->withHeader('Cache-Control', 'no-store');
    }

    /**
     * Pošle jeden e-mail s přihlašovacím odkazem pro každý z loginů (nad limit odkazů se login vynechá).
     *
     * @param string[] $loginNames
     */
    protected function sendLoginLinks(ServerRequestInterface $request, string $email, array $loginNames): void
    {
        $auth = ConfigurationCache::auth();
        $ttl = (int) ($auth['loginLinkTtlMinutes'] ?? 30);
        /** @var LoginTokenService $tokens */
        $tokens = $this->container->get(LoginTokenService::class);
        $links = [];
        foreach ($loginNames as $loginName) {
            if ($tokens->canIssue($loginName, LoginTokenService::PURPOSE_LOGIN, (int) ($auth['loginLinkLimitCount'] ?? 3), (int) ($auth['loginLinkLimitMinutes'] ?? 15))) {
                $token = $tokens->issue($loginName, LoginTokenService::PURPOSE_LOGIN, $ttl);
                $links[] = ['loginName' => $loginName, 'url' => $this->absoluteUrl($request, "auth/v1/loginlink/{$token}")];
            }
        }
        if ($links) {
            $this->authMailer()->sendLoginLinks($email, $links, $ttl);
        }
    }
}
