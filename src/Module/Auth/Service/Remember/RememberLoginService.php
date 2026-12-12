<?php

namespace Auth\Service\Remember;

use Auth\Model\Dao\LoginTokenDao;
use Auth\Service\LoginTokenService;

/**
 * A10 (docs/vp/zadani/A10.md): „Zůstat přihlášen“ – trvalé přihlášení cookie s tokenem.
 *
 * - Token = 32 náhodných bajtů (base64url) v HttpOnly cookie; v DB `login_token` jen SHA-256 hash, účel `remember`.
 * - Platnost: `days` dní od přihlášení, nejdéle do `until` (datum, např. den po veletrhu), co nastane dřív.
 * - Jen pro role z konfigurace (výchozí visitor, representative) – správci a obsluha se přihlašují vždy znovu.
 * - Zneplatnění: odhlášením (token z cookie), hromadně administrátorem (všechny tokeny `remember`).
 */
class RememberLoginService {

    public const PURPOSE = 'remember';
    public const FEATURE = 'vp.zustat-prihlasen';
    public const FIELD = 'remember';

    /** @var callable():\DateTimeImmutable */
    private $clock;

    /**
     * @param list<string> $roles
     */
    public function __construct(
            private LoginTokenService $tokens,
            private LoginTokenDao $dao,
            private string $cookieName = 'vp_remember',
            private int $days = 30,
            private ?string $until = null,
            private array $roles = ['visitor', 'representative'],
            ?callable $clock = null) {
        $this->clock = $clock ?? fn() => new \DateTimeImmutable();
    }

    public static function fromConfiguration(LoginTokenService $tokens, LoginTokenDao $dao): self {
        $cfg = \Site\ConfigurationCache::auth()['remember'] ?? [];
        return new self($tokens, $dao,
            (string) ($cfg['cookieName'] ?? 'vp_remember'),
            max(1, (int) ($cfg['days'] ?? 30)),
            isset($cfg['until']) && $cfg['until'] !== '' ? (string) $cfg['until'] : null,
            array_values(array_map('strval', (array) ($cfg['roles'] ?? ['visitor', 'representative']))));
    }

    public function cookieName(): string {
        return $this->cookieName;
    }

    public function allowsRole(?string $role): bool {
        return $role !== null && in_array($role, $this->roles, true);
    }

    /** Konec platnosti nového tokenu, nebo null, pokud už `until` prošlo. */
    public function expiresAt(): ?\DateTimeImmutable {
        $now = $this->now();
        $expires = $now->modify("+{$this->days} days");
        if ($this->until !== null) {
            $until = new \DateTimeImmutable($this->until . (strlen($this->until) === 10 ? ' 23:59:59' : ''));
            if ($until <= $now) {
                return null;
            }
            $expires = min($expires, $until);
        }
        return $expires;
    }

    /**
     * Vydá token pro login s povolenou rolí. Vrací [token, expires] nebo null (role nepovolená, platnost prošla).
     *
     * @return array{0: string, 1: \DateTimeImmutable}|null
     */
    public function issue(string $loginName, ?string $role): ?array {
        $expires = $this->allowsRole($role) ? $this->expiresAt() : null;
        if ($expires === null) {
            return null;
        }
        $minutes = max(1, (int) ceil(($expires->getTimestamp() - $this->now()->getTimestamp()) / 60));
        return [$this->tokens->issue($loginName, self::PURPOSE, $minutes), $expires];
    }

    /** Login platného tokenu z cookie, jinak null. Token se nespotřebuje (platí do konce platnosti nebo odhlášení). */
    public function loginName(string $token): ?string {
        return $this->tokens->peek($token, self::PURPOSE);
    }

    /** Zneplatní token z cookie (odhlášení). */
    public function revoke(string $token): void {
        if (LoginTokenService::isWellFormed($token)) {
            $this->dao->markUsed(LoginTokenService::hash($token), self::PURPOSE, $this->now());
        }
    }

    /** Zneplatní všechna trvalá přihlášení; vrací počet. */
    public function revokeAll(): int {
        return $this->dao->revokePurpose(self::PURPOSE, $this->now());
    }

    /**
     * Hlavička Set-Cookie: HttpOnly, SameSite=Lax, Secure na HTTPS, cesta = base path webu.
     * $expires null = smazání cookie.
     */
    public function setCookieHeader(?string $token, ?\DateTimeImmutable $expires, string $path, bool $secure): string {
        $path = $path === '' ? '/' : $path;
        $parts = [rawurlencode($this->cookieName) . '=' . ($token === null ? '' : rawurlencode($token))];
        if ($token === null || $expires === null) {
            $parts[] = 'Expires=Thu, 01 Jan 1970 00:00:00 GMT';
            $parts[] = 'Max-Age=0';
        } else {
            $parts[] = 'Expires=' . $expires->setTimezone(new \DateTimeZone('UTC'))->format('D, d M Y H:i:s') . ' GMT';
            $parts[] = 'Max-Age=' . max(0, $expires->getTimestamp() - $this->now()->getTimestamp());
        }
        $parts[] = 'Path=' . $path;
        if ($secure) {
            $parts[] = 'Secure';
        }
        $parts[] = 'HttpOnly';
        $parts[] = 'SameSite=Lax';
        return implode('; ', $parts);
    }

    /** HTTPS podle požadavku nebo serveru (za proxy jako session v pes-session). */
    public static function isHttps(\Psr\Http\Message\ServerRequestInterface $request): bool {
        if ($request->getUri()->getScheme() === 'https') {
            return true;
        }
        $https = $_SERVER['HTTPS'] ?? '';
        return ($https !== '' && $https !== 'off') || ($_SERVER['REQUEST_SCHEME'] ?? '') === 'https';
    }

    private function now(): \DateTimeImmutable {
        return ($this->clock)();
    }
}
