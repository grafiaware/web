<?php

namespace Events\Service\Lottery;

use Site\ConfigurationCache;

/**
 * D1: nastavení losování (konfigurace `lottery` site, viz docs/vp/zadani/D1.md). Chybějící hodnoty mají výchozí stav ze zadání.
 */
final class LotteryConfig {

    public const STATION_ISSUE = 'issue';

    /**
     * @param array<string, int> $refresh akce => minuty prodloužení (čas akce + minuty)
     * @param array<string, array{label: string, issue: bool, refresh: string}> $stations
     */
    public function __construct(
        public readonly int $issueMinMinutes = 30,
        public readonly int $issueRounds = 2,
        public readonly array $refresh = ['vchod' => 60, 'infostanek' => 60, 'rucne' => 60],
        public readonly array $stations = [
            'vchod' => ['label' => 'Vchod', 'issue' => true, 'refresh' => 'vchod'],
            'infostanek' => ['label' => 'Infostánek', 'issue' => false, 'refresh' => 'infostanek'],
        ],
        public readonly bool $oneWinAcrossLotteries = false,
        public readonly int $maxOfflineMinutes = 240,
        public readonly string $joinedMailSender = 'info',
        public readonly string $timezone = 'Europe/Prague',
        public readonly int $paperPerPage = 4,   // D1c: lístků na stránku A4 při tisku (4 nebo 2)
        public readonly int $standsPerTicket = 0,    // D2: hra stánků – za každých N různých stánků 1 los do hry (0 = vypnuto)
        public readonly int $maxStandTickets = 0,    // D2: nejvýše M losů do hry
    ) {
    }

    public static function fromArray(array $c): self {
        $d = new self();
        $perPage = (int) ($c['paper']['perPage'] ?? $d->paperPerPage);
        $game = $c['game'] ?? $c['standTickets'] ?? [];   // D2: 'game'; dříve 'standTickets'
        return new self(
            (int) ($c['presence']['issueMinMinutes'] ?? $d->issueMinMinutes),
            max(1, (int) ($c['presence']['issueRounds'] ?? $d->issueRounds)),
            array_map('intval', $c['presence']['refresh'] ?? $d->refresh),
            $c['stations'] ?? $d->stations,
            (bool) ($c['oneWinAcrossLotteries'] ?? $d->oneWinAcrossLotteries),
            (int) ($c['scan']['maxOfflineMinutes'] ?? $d->maxOfflineMinutes),
            (string) ($c['mail']['sender'] ?? $d->joinedMailSender),
            (string) ($c['timezone'] ?? $d->timezone),
            in_array($perPage, [2, 4], true) ? $perPage : $d->paperPerPage,
            max(0, (int) ($game['standsPerTicket'] ?? 0)),
            max(0, (int) ($game['maxTickets'] ?? 0)),
        );
    }

    public static function fromConfiguration(): self {
        return self::fromArray(ConfigurationCache::lottery());
    }

    /** D2: počet losů do hry stánků za $stands různých navštívených stánků. */
    public function standTickets(int $stands): int {
        if ($this->standsPerTicket <= 0 || $this->maxStandTickets <= 0) {
            return 0;
        }
        return min(intdiv(max(0, $stands), $this->standsPerTicket), $this->maxStandTickets);
    }

    /** Minuty prodloužení pro akci, nebo null (akce platnost neprodlužuje). */
    public function refreshMinutes(string $event): ?int {
        return isset($this->refresh[$event]) ? (int) $this->refresh[$event] : null;
    }

    public function station(string $key): ?array {
        $s = $this->stations[$key] ?? null;
        return is_array($s) ? $s + ['label' => $key, 'issue' => false, 'refresh' => $key] : null;
    }
}
