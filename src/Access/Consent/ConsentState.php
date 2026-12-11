<?php

namespace Access\Consent;

use Application\Feature\FeatureFlags;
use Status\Model\Entity\SecurityInterface;

/**
 * C1 (#263): stav souhlasu přihlášeného návštěvníka v session (SecurityInterface info). Nastavuje auth po přihlášení
 * a při udělení / odvolání; čte events (vynucení souhlasu, krok 2) – events nesahá do DB auth.
 *
 * Hodnota: ['granted' => bool (souhlas s aktuální verzí), 'version' => ?string, 'deletionDue' => ?string 'Y-m-d H:i:s'].
 */
final class ConsentState {

    private const INFO = 'consent';

    public static function set(SecurityInterface $security, bool $granted, ?string $version, ?string $deletionDue): void {
        $security->setInfo(self::INFO, ['granted' => $granted, 'version' => $version, 'deletionDue' => $deletionDue]);
    }

    public static function clear(SecurityInterface $security): void {
        $security->setInfo(self::INFO, null);
    }

    /** @return array{granted: bool, version: ?string, deletionDue: ?string}|null */
    public static function get(?SecurityInterface $security): ?array {
        $v = $security?->getInfo(self::INFO);
        return is_array($v) ? ['granted' => (bool) ($v['granted'] ?? false), 'version' => $v['version'] ?? null,
            'deletionDue' => $v['deletionDue'] ?? null] : null;
    }

    /**
     * Smí přihlášený uživatel ukládat a odesílat osobní údaje (profil, dokumenty, zájem o pozici, údaje firmě)?
     * Vypnutý přepínač `vp.souhlasy`, jiná role než návštěvník → ano. Návštěvník jen s platným souhlasem kroku 1.
     */
    public static function mayUsePersonalData(?SecurityInterface $security, ?FeatureFlags $features = null): bool {
        $features ??= FeatureFlags::fromConfiguration();
        if (!$features->isEnabled(ConsentConfig::FEATURE)) {
            return true;
        }
        $role = $security?->getLoginAggregate()?->getCredentials()?->getRoleFk();
        if ($role !== ConsentConfig::SUBJECT_ROLE) {
            return true;
        }
        return (bool) (self::get($security)['granted'] ?? false);
    }
}
