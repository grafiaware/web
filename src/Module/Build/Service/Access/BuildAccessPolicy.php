<?php

namespace Build\Service\Access;

use Access\Enum\RoleEnum;
use Psr\Http\Message\ServerRequestInterface;

/**
 * ADR 003 (docs/architektura/003-pristup-build.md): pravidla přístupu k Build panelu /build.
 *
 * Přístup má:
 * - přihlášený uživatel webu s rolí build_operator (z DB, přiděluje global_role_grantor / auth_role_grantor),
 * - účet global_build_operator z konfigurace (GlobalBuildOperator):
 *   - HTTP Basic auth – na produkčním serveru vždy, jinde při HTTPS (B2),
 *   - přihlašovací formulář /build/login – jen mimo produkci bez HTTPS, např. WAMP (B1).
 * Supervisor přístup nemá (dřívější dočasné řešení).
 * Na produkčním serveru jsou ničivé akce (FORBIDDEN_ON_PRODUCTION) zakázané pro všechny.
 * POST do /build jen ze stejného webu (prohlížeč posílá Basic auth i na požadavky z cizích stránek – ochrana proti CSRF).
 */
final class BuildAccessPolicy {

    public const MODE_BASIC = 'basic';
    public const MODE_FORM = 'form';

    public const ALLOWED_SESSION_ROLES = [RoleEnum::BUILD_OPERATOR, RoleEnum::GLOBAL_BUILD_OPERATOR];

    public function mode(bool $productionHost, bool $https): string {
        return ($productionHost || $https) ? self::MODE_BASIC : self::MODE_FORM;
    }

    public function isAllowedSessionRole(?string $role): bool {
        return $role !== null && in_array($role, self::ALLOWED_SESSION_ROLES, true);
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

    /** Cesta k panelu (i se základem webu, např. /web/build) a příznaky login / logout. */
    public function buildBasePath(string $path): string {
        $pos = strpos($path, '/build');
        return $pos === false ? '/build' : substr($path, 0, $pos) . '/build';
    }

    public function isLoginPath(string $path): bool {
        return (bool) preg_match('#/build/login/?$#', $path);
    }

    /** Ničivé akce Build panelu – na produkčním serveru zakázané (PES_RUNNING_ON_PRODUCTION_HOST). */
    public const FORBIDDEN_ON_PRODUCTION = ['dropdb', 'droptables', 'dropusers', 'import', 'make', 'convert'];

    public function isForbiddenOnProduction(string $path): bool {
        return (bool) preg_match('#/build/(' . implode('|', self::FORBIDDEN_ON_PRODUCTION) . ')/?$#', $path);
    }

    public function isLogoutPath(string $path): bool {
        return (bool) preg_match('#/build/logout/?$#', $path);
    }
}
