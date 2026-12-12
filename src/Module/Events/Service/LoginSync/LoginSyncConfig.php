<?php

namespace Events\Service\LoginSync;

use Site\ConfigurationCache;

/**
 * Z1b (#249, docs/vp/zadani/Z1b.md): nastavení synchronizace účtů auth → events (ConfigurationEvents::loginSync()).
 */
final class LoginSyncConfig {

    /** klíč v Security::setInfo – čas (unix) poslední úplné synchronizace v této session */
    public const INFO_LAST_SYNC = 'events.loginSync.last';

    /** @param string[] $adminRoles */
    public function __construct(
            public readonly array $adminRoles = [],
            public readonly int $intervalSeconds = 60,
            public readonly ?string $secret = null,
            public readonly int $timeoutSeconds = 10) {
    }

    public static function fromArray(array $c): self {
        $secret = trim((string) ($c['secret'] ?? ''));
        return new self(
            array_values(array_filter(array_map('strval', (array) ($c['adminRoles'] ?? [])), 'strlen')),
            max(0, (int) ($c['intervalSeconds'] ?? 60)),
            $secret === '' ? null : $secret,
            max(1, (int) ($c['timeoutSeconds'] ?? 10)));
    }

    public static function fromConfiguration(): self {
        return self::fromArray(ConfigurationCache::loginSync());
    }

    public function isAdminRole(?string $role): bool {
        return $role !== null && in_array($role, $this->adminRoles, true);
    }

    /** Má proběhnout úplná synchronizace, když poslední byla v $lastSync (null = v této session ještě ne)? */
    public function isDue(?int $lastSync, int $now): bool {
        return $lastSync === null || $now - $lastSync >= $this->intervalSeconds;
    }
}
