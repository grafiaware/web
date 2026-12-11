<?php

namespace Auth\Middleware\RememberLogin;

use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Http\Message\ResponseInterface;

use Pes\Application\Middleware\AppMiddlewareAbstract;
use Pes\Container\Container;
use Pes\Http\Request;
use Pes\Http\Helper\UriInfoInterface;

use Container\AuthContainerConfigurator;
use Container\StaticItemContainerConfigurator;
use Container\AuthStaticRegistryContainerConfigurator;
use Container\AuthDbContainerConfigurator;
use Container\MailContainerConfigurator;

use Application\Feature\FeatureFlags;
use Status\Model\Repository\StatusSecurityRepo;
use Status\Model\Entity\SecurityInterface;
use Auth\Model\Repository\LoginAggregateFullRepo;
use Auth\Service\Remember\RememberLoginService;
use Auth\Service\DisplayNameService;
use Auth\Service\LoginLog;
use Auth\Service\RoleGrantPolicy;

/**
 * A10 (docs/vp/zadani/A10.md): obnoví přihlášení z cookie „Zůstat přihlášen“, když session vypršela.
 *
 * Řadí se hned za SecurityStatus (stacky `/`, `/web`, `/auth`, `/events`). Nic nedělá při vypnutém `vp.zustat-prihlasen`,
 * u přihlášeného uživatele a bez cookie – kontejner auth se staví jen při obnově. Neplatný token → cookie se smaže.
 * Obnova jako přihlášení (StartUserContext v LoginControlerAbstract): nový kontext, bez kontextu obsluhy, osobní jméno (A8),
 * log přihlášení (A9) s metodou „trvalé přihlášení“.
 */
class RememberLogin extends AppMiddlewareAbstract implements MiddlewareInterface {

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface {
        $features = FeatureFlags::fromConfiguration();
        if (!$features->isEnabled(RememberLoginService::FEATURE)) {
            return $handler->handle($request);
        }
        $cookieName = (string) (\Site\ConfigurationCache::auth()['remember']['cookieName'] ?? 'vp_remember');
        $token = (string) ($request->getCookieParams()[$cookieName] ?? '');
        if ($token === '') {
            return $handler->handle($request);
        }
        $appContainer = $this->getApp()->getAppContainer();
        /** @var StatusSecurityRepo $statusSecurityRepo */
        $statusSecurityRepo = $appContainer->get(StatusSecurityRepo::class);
        $security = $statusSecurityRepo->get();
        if ($security === null || $security->getLoginAggregate() !== null) {
            return $handler->handle($request);
        }

        $clearCookie = false;
        try {
            $container = $this->authContainer();
            /** @var RememberLoginService $remember */
            $remember = $container->get(RememberLoginService::class);
            $loginName = $remember->loginName($token);
            $loginAggregateFull = $loginName !== null ? $container->get(LoginAggregateFullRepo::class)->get($loginName) : null;
            $role = $loginAggregateFull?->getCredentials()?->getRoleFk();
            if ($loginAggregateFull === null || !$remember->allowsRole($role)) {
                $clearCookie = true;
            } else {
                $this->startContext($security, $loginAggregateFull, $container, $features);
                $statusSecurityRepo->flush();
            }
        } catch (\Throwable $e) {
            // chyba DB nebo konfigurace: pokračuje se nepřihlášeně, cookie zůstává (příště se zkusí znovu)
            return $handler->handle($request);
        }

        $response = $handler->handle($request);
        if ($clearCookie) {
            $response = $response->withAddedHeader('Set-Cookie', $remember->setCookieHeader(null, null,
                    $this->basePath($request), RememberLoginService::isHttps($request)));
        }
        return $response;
    }

    private function startContext(SecurityInterface $security, $loginAggregateFull, $container, FeatureFlags $features): void {
        $security->newContext($loginAggregateFull);
        \Access\Staff\StaffContext::clear($security);
        $displayName = null;
        if ($features->isEnabled('vp.osobni-jmeno')) {
            $displayName = $container->get(DisplayNameService::class)->get($loginAggregateFull->getLoginName());
        }
        $security->setInfo(SecurityInterface::INFO_DISPLAY_NAME, $displayName);
        try {
            \Auth\Service\Consent\ConsentSession::refresh($security, $container->get(\Auth\Service\Consent\ConsentService::class), $features);   // C1
        } catch (\Throwable $e) {
            // stav souhlasu se načte při příštím přihlášení
        }
        if ($features->isEnabled(RoleGrantPolicy::FEATURE)) {
            try {
                $container->get(LoginLog::class)->success($loginAggregateFull->getLoginName(), null, 'trvalé přihlášení');
            } catch (\Throwable $e) {
                // log nesmí zabránit přihlášení
            }
        }
    }

    private function authContainer(): Container {
        return (new AuthContainerConfigurator())->configure(
                (new StaticItemContainerConfigurator())->configure(
                    (new AuthStaticRegistryContainerConfigurator())->configure(
                        (new AuthDbContainerConfigurator())->configure(
                            (new MailContainerConfigurator())->configure(
                                (new Container($this->getApp()->getAppContainer()))
                            )
                        )
                    )
                )
            );
    }

    private function basePath(ServerRequestInterface $request): string {
        $uriInfo = $request->getAttribute(Request::URI_INFO_ATTRIBUTE_NAME);
        return $uriInfo instanceof UriInfoInterface ? (string) $uriInfo->getSubdomainPath() : '/';
    }
}
