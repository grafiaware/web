<?php

namespace Events\Service\LoginSync;

use Site\ConfigurationCache;

/**
 * Z1b (#249, docs/vp/zadani/Z1b.md): nastavení synchronizace účtů auth → events (ConfigurationEvents::loginSync()).
 */
final class LoginSyncConfig {

    /** klíč v Security::setInfo – čas (unix) poslední úplné synchronizace v této session */
    public const INFO_LAST_SYNC = 'events.loginSync.last';

    /** klíč v Security::setInfo – poslední ověření přihlášeného uživatele u auth: ['login', 'at', 'role', 'ok'] */
    public const INFO_LAST_VALIDATE = 'events.loginSync.validated';

    /**
     * @param string[] $adminRoles
     * @param int $validateIntervalSeconds ověření přihlášeného uživatele u auth nejvýš jednou za tolik sekund (0 = každý požadavek)
     * @param ?string $authBaseUrl adresa auth (např. http://127.0.0.1/); null = adresa z příchozího požadavku
     * @param ?string $authHost hlavička Host pro volání na $authBaseUrl (např. revoluce.org); null = bez ní
     */
    public function __construct(
            public readonly array $adminRoles = [],
            public readonly int $intervalSeconds = 60,
            public readonly ?string $secret = null,
            public readonly int $timeoutSeconds = 10,
            public readonly int $validateIntervalSeconds = 0,
            public readonly ?string $authBaseUrl = null,
            public readonly ?string $authHost = null) {
    }

    public static function fromArray(array $c): self {
        $secret = trim((string) ($c['secret'] ?? ''));
        return new self(
            array_values(array_filter(array_map('strval', (array) ($c['adminRoles'] ?? [])), 'strlen')),
            max(0, (int) ($c['intervalSeconds'] ?? 60)),
            $secret === '' ? null : $secret,
            max(1, (int) ($c['timeoutSeconds'] ?? 10)),
            max(0, (int) ($c['validateIntervalSeconds'] ?? 0)),   // bez konfigurace jako dřív: každý požadavek
            self::nonEmpty($c['authBaseUrl'] ?? null) !== null ? rtrim((string) $c['authBaseUrl'], '/') . '/' : null,
            self::nonEmpty($c['authHost'] ?? null));
    }

    private static function nonEmpty($v): ?string {
        $v = trim((string) ($v ?? ''));
        return $v === '' ? null : $v;
    }

    public static function fromConfiguration(): self {
        return self::fromArray(ConfigurationCache::loginSync());
    }

    public function isAdminRole(?string $role): bool {
        return $role !== null && in_array($role, $this->adminRoles, true);
    }

    /** Má se přihlášený uživatel znovu ověřit u auth, když poslední pokus byl v $lastAt (null = v této session ještě ne)? */
    public function isValidationDue(?int $lastAt, int $now): bool {
        return $this->validateIntervalSeconds === 0 || $lastAt === null || $now - $lastAt >= $this->validateIntervalSeconds;
    }

    /** Má proběhnout úplná synchronizace, když poslední byla v $lastSync (null = v této session ještě ne)? */
    public function isDue(?int $lastSync, int $now): bool {
        return $lastSync === null || $now - $lastSync >= $this->intervalSeconds;
    }
}
