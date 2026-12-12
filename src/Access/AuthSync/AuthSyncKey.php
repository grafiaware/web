<?php

namespace Access\AuthSync;

use Configuration\RootLocalConfiguration;

/**
 * Z1b (#249, docs/vp/zadani/Z1b.md): sdílené tajemství, kterým se events prokazuje při volání auth ze serveru na server
 * (auth/v1/synchro, auth/v1/validuser). Hodnota je jen na serveru v ConfigurationRoot.local.php (sekce authSync).
 *
 * Events posílá tajemství v hlavičce HEADER; auth ho porovná hash_equals. Bez nastavené hodnoty auth volání pustí,
 * s výjimkou produkce u site, která tajemství vyžaduje (requiredOnProduction) – tam odmítne.
 * Tajemství nikdy do logu ani odpovědi.
 */
final class AuthSyncKey {

    public const HEADER = 'X-Auth-Sync-Key';

    private ?string $secret;

    public function __construct(?string $secret, private bool $requiredOnProduction = false) {
        $secret = $secret === null ? null : trim($secret);
        $this->secret = ($secret === null || $secret === '') ? null : $secret;
    }

    /** @param array{secret?: ?string, requiredOnProduction?: bool}|null $config */
    public static function fromConfig(?array $config): self {
        return new self(isset($config['secret']) ? (string) $config['secret'] : null, (bool) ($config['requiredOnProduction'] ?? false));
    }

    /** Tajemství ze souboru ConfigurationRoot.local.php (sekce authSync), nebo null. */
    public static function loadSecret(string $file): ?string {
        $section = RootLocalConfiguration::section($file, RootLocalConfiguration::AUTH_SYNC);
        $secret = is_array($section) ? trim((string) ($section['secret'] ?? '')) : '';
        return $secret === '' ? null : $secret;
    }

    public function secret(): ?string {
        return $this->secret;
    }

    public function isConfigured(): bool {
        return $this->secret !== null;
    }

    /**
     * Smí auth odpovědět na volání s hlavičkou $presented?
     *
     * @param bool $production běží na produkčním serveru (PES_RUNNING_ON_PRODUCTION_HOST)
     */
    public function accepts(?string $presented, bool $production): bool {
        if ($this->secret === null) {
            return !($production && $this->requiredOnProduction);
        }
        return $presented !== null && hash_equals($this->secret, $presented);
    }

    public static function isProduction(): bool {
        return defined('PES_RUNNING_ON_PRODUCTION_HOST') && PES_RUNNING_ON_PRODUCTION_HOST;
    }
}
