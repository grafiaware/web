<?php

namespace Access\Consent;

use Site\ConfigurationCache;

/**
 * C1 (#263, docs/vp/zadani/C1.md): texty souhlasů s verzí z konfigurace site (ConfigurationConsent::consentTexts()).
 * Sdílí auth (stránka souhlasu, odvolání, e-maily) i events (texty u odeslání údajů, vynucení souhlasu).
 */
final class ConsentConfig {

    public const FEATURE = 'vp.souhlasy';
    public const VISITOR_DATA = 'visitor_data';
    public const SEND_TO_EMPLOYER = 'send_to_employer';
    public const STAND_SCAN = 'stand_scan';
    public const REVOKE = 'revoke';
    public const UPDATE_MAIL = 'update_mail';
    public const DELETION_MAIL = 'deletion_mail';

    /** Role, pro kterou platí souhlas C1 (zástupci firem bez souhlasu – rozhodnutí 11. 12.). */
    public const SUBJECT_ROLE = 'visitor';

    /** @param array<string, mixed> $config */
    public function __construct(private array $config) {
    }

    public static function fromConfiguration(): self {
        return new self(ConfigurationCache::consentTexts());
    }

    /** Konfigurace obsahuje souhlas kroku 1 (site bez C1 = false). */
    public function isConfigured(): bool {
        return $this->purpose(self::VISITOR_DATA) !== [];
    }

    /** @return array<string, mixed> */
    public function purpose(string $purpose): array {
        $p = $this->config['purposes'][$purpose] ?? [];
        return is_array($p) ? $p : [];
    }

    public function version(string $purpose): string {
        return (string) ($this->purpose($purpose)['version'] ?? '');
    }

    public function text(string $purpose, string $key, array $replace = []): string {
        $text = (string) ($this->purpose($purpose)[$key] ?? '');
        foreach ($replace as $k => $v) {
            $text = str_replace('{' . $k . '}', (string) $v, $text);
        }
        return $text;
    }

    public function isProvisional(string $purpose): bool {
        return (bool) ($this->purpose($purpose)['provisional'] ?? true);
    }

    /** @return list<string> */
    public function purposes(): array {
        return array_keys((array) ($this->config['purposes'] ?? []));
    }

    public function revokeDays(): int {
        return max(1, (int) ($this->config['revokeDays'] ?? 7));
    }

    public function existingDataDeadline(): ?\DateTimeImmutable {
        $d = (string) ($this->config['existingDataDeadline'] ?? '');
        return $d === '' ? null : new \DateTimeImmutable($d);
    }

    public function newTermsLinkDays(): int {
        return max(1, (int) ($this->config['newTermsLinkDays'] ?? 7));
    }

    public function dataMailMaxBytes(): int {
        return max(0, (int) ($this->config['dataMailMaxBytes'] ?? 15 * 1024 * 1024));
    }
}
