<?php

namespace Firewall\Middleware\OperatorAccess;

use Psr\Http\Message\ServerRequestInterface;

/**
 * ADR 003 (docs/architektura/003-pristup-build.md): pravidla přístupu k oblasti chráněné OperatorAccess
 * (Build panel /build, e-maily /authmail – OperatorArea).
 *
 * Přístup má:
 * - uživatel, který má v session roli oblasti (build_operator) – uživatel webu z DB (roli přiděluje
 *   global_role_grantor / auth_role_grantor) nebo účet z konfigurace přihlášený formulářem; projde bez dalšího ověření,
 * - jinak účet global_build_operator z konfigurace (GlobalBuildOperator):
 *   - HTTP Basic auth – na produkčním serveru vždy, jinde při HTTPS (B2); ověřuje se v každém požadavku, session se nemění
 *     (případné přihlášení na webu zůstane),
 *   - přihlašovací formulář /<segment>/login – jen mimo produkci bez HTTPS, např. WAMP (B1); přihlášení nahradí
 *     uživatele v session (formulář na to upozorní).
 * Supervisor přístup nemá (dřívější dočasné řešení).
 * Na produkčním serveru jsou akce OperatorArea::forbiddenOnProduction zakázané pro všechny.
 * POST jen ze stejného webu (prohlížeč posílá Basic auth i na požadavky z cizích stránek – ochrana proti CSRF).
 */
final class OperatorAccessPolicy {

    public const MODE_BASIC = 'basic';
    public const MODE_FORM = 'form';

    public function __construct(private readonly OperatorArea $area) {
    }

    public function area(): OperatorArea {
        return $this->area;
    }

    public function mode(bool $productionHost, bool $https): string {
        return ($productionHost || $https) ? self::MODE_BASIC : self::MODE_FORM;
    }

    public function isAllowedSessionRole(?string $role): bool {
        return $role !== null && $role === $this->area->role;
    }

    public function isHttps(ServerRequestInterface $request): bool {
        if (strtolower($request->getUri()->getScheme()) === 'https') {
            return true;
        }
        $https = strtolower((string) ($request->getServerParams()['HTTPS'] ?? ''));
        return $https !== '' && $https !== 'off';
    }

    /**
     * Jméno a heslo z HTTP Basic auth. Apache s CGI/FPM předává hlavičku jen přes proměnnou prostředí
     * (.htaccess: RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]).
     *
     * @return array{0: string, 1: string}|null
     */
    public function basicCredentials(ServerRequestInterface $request): ?array {
        $server = $request->getServerParams();
        if (isset($server['PHP_AUTH_USER'])) {
            return [(string) $server['PHP_AUTH_USER'], (string) ($server['PHP_AUTH_PW'] ?? '')];
        }
        $header = $request->getHeaderLine('Authorization');
        if ($header === '') {
            $header = (string) ($server['HTTP_AUTHORIZATION'] ?? $server['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        }
        if (stripos($header, 'Basic ') !== 0) {
            return null;
        }
        $decoded = base64_decode(trim(substr($header, 6)), true);
        if ($decoded === false || !str_contains($decoded, ':')) {
            return null;
        }
        [$user, $password] = explode(':', $decoded, 2);
        return [$user, $password];
    }

    /**
     * POST ze stejného webu? Bez hlaviček Origin / Referer / Sec-Fetch-Site (např. curl) = povoleno.
     */
    public function isSameOriginPost(ServerRequestInterface $request): bool {
        if (strtoupper($request->getMethod()) !== 'POST') {
            return true;
        }
        $fetchSite = strtolower($request->getHeaderLine('Sec-Fetch-Site'));
        if ($fetchSite !== '') {
            return in_array($fetchSite, ['same-origin', 'none'], true);
        }
        $host = strtolower($request->getUri()->getHost());
        foreach (['Origin', 'Referer'] as $name) {
            $value = $request->getHeaderLine($name);
            if ($value !== '' && $value !== 'null') {
                return strtolower((string) parse_url($value, PHP_URL_HOST)) === $host;
            }
        }
        return true;
    }

    /** Základ cesty oblasti (i se základem webu, např. /web/build) a příznaky login / logout. */
    public function basePath(string $path): string {
        $segment = '/' . $this->area->segment;
        if (preg_match('#^(.*?' . preg_quote($segment, '#') . ')(?:/|$)#', $path, $m)) {
            return $m[1];
        }
        return $segment;
    }

    public function isLoginPath(string $path): bool {
        return $this->isAction($path, 'login');
    }

    public function isLogoutPath(string $path): bool {
        return $this->isAction($path, 'logout');
    }

    /** Akce oblasti zakázaná na produkčním serveru (PES_RUNNING_ON_PRODUCTION_HOST)? */
    public function isForbiddenOnProduction(string $path): bool {
        foreach ($this->area->forbiddenOnProduction as $action) {
            if ($this->isAction($path, $action)) {
                return true;
            }
        }
        return false;
    }

    private function isAction(string $path, string $action): bool {
        return (bool) preg_match('#/' . preg_quote($this->area->segment, '#') . '/' . preg_quote($action, '#') . '/?$#', $path);
    }
}
