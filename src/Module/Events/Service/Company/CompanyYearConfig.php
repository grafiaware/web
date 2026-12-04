<?php

namespace Events\Service\Company;

use Site\ConfigurationCache;

/**
 * I0 (#181): aktuální ročník firem (verze `company.version_fk`) – konfigurace ConfigurationEvents::companyYear().
 * Bez konfigurace platí nejvyšší číselný ročník, který není archivní (CompanyYearService::currentVersion()).
 */
final class CompanyYearConfig {

    public function __construct(
        public readonly ?string $current = null,
    ) {
    }

    public static function fromArray(array $c): self {
        $current = isset($c['current']) ? trim((string) $c['current']) : '';
        return new self($current !== '' ? $current : null);
    }

    public static function fromConfiguration(): self {
        return self::fromArray(ConfigurationCache::companyYear());
    }
}
