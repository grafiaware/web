<?php

namespace Auth\Service\Consent;

use Access\Consent\ConsentConfig;
use Access\Consent\ConsentState;
use Application\Feature\FeatureFlags;
use Status\Model\Entity\SecurityInterface;

/**
 * C1 (#263): přenese stav souhlasu přihlášeného návštěvníka do session (po přihlášení, obnově A10, udělení, odvolání).
 */
final class ConsentSession {

    /**
     * Nastaví ConsentState v session. Vrací true, když má návštěvník vidět stránku souhlasu (chybí souhlas s aktuální
     * verzí, nebo běží lhůta před smazáním). Vypnutý přepínač, nenastavená konfigurace, jiná role → false a stav se smaže.
     */
    public static function refresh(SecurityInterface $security, ConsentService $consents, ?FeatureFlags $features = null): bool {
        $features ??= FeatureFlags::fromConfiguration();
        $login = $security->getLoginAggregate();
        $role = $login?->getCredentials()?->getRoleFk();
        if ($login === null || !$features->isEnabled(ConsentConfig::FEATURE) || !$consents->config()->isConfigured()
                || $role !== ConsentConfig::SUBJECT_ROLE) {
            ConsentState::clear($security);
            return false;
        }
        $state = $consents->state($login->getLoginName());
        ConsentState::set($security, $state['granted'], $state['version'], $state['deletionDue']);
        return !$state['granted'] || $state['deletionDue'] !== null;
    }
}
