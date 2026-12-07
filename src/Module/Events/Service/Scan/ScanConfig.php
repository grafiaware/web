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
        public readonly string $ticketTitle = 'Vstupenka',
        /** text pod QR na útržku papírového lístku */
        public readonly string $ticketText = '',
        /** text pod QR vstupenky v mobilu („Moje vstupenka“) */
        public readonly string $ticketTextMobile = '',
    ) {
    }

    public static function fromArray(array $c, ?\DateTimeZone $tz = null): self {
        $tz ??= new \DateTimeZone('Europe/Prague');
        $live = null;
        if (!empty($c['liveFrom'])) {
            $live = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', (string) $c['liveFrom'], $tz) ?: null;
        }
        return new self($live, max(0, (int) ($c['repeatSeconds'] ?? 120)), max(1, (int) ($c['maxOfflineMinutes'] ?? 240)),
            (string) ($c['ticketTitle'] ?? 'Vstupenka'), (string) ($c['ticketText'] ?? ''), (string) ($c['ticketTextMobile'] ?? ''));
    }

    public static function fromConfiguration(): self {
        return self::fromArray(ConfigurationCache::scan());
    }

    /** Sken před začátkem veletrhu je zkušební. */
    public function isTest(\DateTimeImmutable $at): bool {
        return $this->liveFrom !== null && $at < $this->liveFrom;
    }

    /**
     * Útržek papírového lístku je vstupenkou jen v den veletrhu: ostrý sken platí od liveFrom do konce toho dne
     * (dřív = zkušební sken, který isTest() povolí). Bez liveFrom platí vždy.
     */
    public function isPaperValid(\DateTimeImmutable $at): bool {
        return $this->liveFrom === null || $at->format('Y-m-d') === $this->liveFrom->format('Y-m-d') || $this->isTest($at);
    }

    /** Po dni začátku veletrhu je převzetí výhry „na pracovišti“ (D1 claim office). */
    public function isAfterEventDay(\DateTimeImmutable $at): bool {
        return $this->liveFrom !== null && $at->format('Y-m-d') > $this->liveFrom->format('Y-m-d');
    }
}
