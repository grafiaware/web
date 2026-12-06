<?php

namespace Events\Service\Scan;

use Site\ConfigurationCache;

/**
 * B1 (#234): konfigurace skeneru vstupenek – ConfigurationEvents::scan().
 */
final class ScanConfig {

    public function __construct(
        public readonly ?\DateTimeImmutable $liveFrom = null,
        public readonly int $repeatSeconds = 120,
        public readonly int $maxOfflineMinutes = 240,
    ) {
    }

    public static function fromArray(array $c, ?\DateTimeZone $tz = null): self {
        $tz ??= new \DateTimeZone('Europe/Prague');
        $live = null;
        if (!empty($c['liveFrom'])) {
            $live = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', (string) $c['liveFrom'], $tz) ?: null;
        }
        return new self($live, max(0, (int) ($c['repeatSeconds'] ?? 120)), max(1, (int) ($c['maxOfflineMinutes'] ?? 240)));
    }

    public static function fromConfiguration(): self {
        return self::fromArray(ConfigurationCache::scan());
    }

    /** Sken před začátkem veletrhu je zkušební. */
    public function isTest(\DateTimeImmutable $at): bool {
        return $this->liveFrom !== null && $at < $this->liveFrom;
    }

    /** Po dni začátku veletrhu je převzetí výhry „na pracovišti“ (D1 claim office). */
    public function isAfterEventDay(\DateTimeImmutable $at): bool {
        return $this->liveFrom !== null && $at->format('Y-m-d') > $this->liveFrom->format('Y-m-d');
    }
}
