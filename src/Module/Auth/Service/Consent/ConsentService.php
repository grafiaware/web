<?php

namespace Auth\Service\Consent;

use Access\Consent\ConsentConfig;
use Auth\Model\Dao\Consent\ConsentDao;

/**
 * C1 (#263, docs/vp/zadani/C1.md): souhlas návštěvníka se zpracováním údajů (krok 1), odvolání, lhůta před smazáním.
 *
 * - Platný souhlas = poslední `granted` / `revoked` účelu `visitor_data` je `granted` s aktuální verzí z konfigurace.
 * - Ztráta souhlasu (odvolání, nové podmínky, stávající údaje) → řádek consent_deletion s termínem; souhlas ve lhůtě
 *   smazání zruší. Smazání samo provádí ConsentDeletionService.
 * - Každý krok = řádek consent_event (čas, verze); `shown` nejvýše jednou denně na účet a verzi.
 */
class ConsentService {

    public const REASON_REVOKED = 'revoked';
    public const REASON_NO_CONSENT = 'no_consent';

    /** @var callable():\DateTimeImmutable */
    private $clock;

    public function __construct(private ConsentDao $dao, private ConsentConfig $config, ?callable $clock = null) {
        $this->clock = $clock ?? fn() => new \DateTimeImmutable();
    }

    public function config(): ConsentConfig {
        return $this->config;
    }

    /**
     * @return array{granted: bool, version: ?string, deletionDue: ?string, deletionReason: ?string}
     *   granted = souhlas s aktuální verzí; version = verze posledního platného souhlasu (i starší).
     */
    public function state(string $loginName): array {
        $last = $this->dao->row("SELECT action, version FROM consent_event
            WHERE login_name_fk = :l AND purpose = :p AND action IN ('granted', 'revoked')
            ORDER BY created DESC, id DESC LIMIT 1", ['l' => $loginName, 'p' => ConsentConfig::VISITOR_DATA]);
        $granted = $last !== null && $last['action'] === 'granted';
        $deletion = $this->pendingDeletion($loginName);
        return [
            'granted' => $granted && (string) $last['version'] === $this->config->version(ConsentConfig::VISITOR_DATA),
            'version' => $granted ? (string) $last['version'] : null,
            'deletionDue' => $deletion['due'] ?? null,
            'deletionReason' => $deletion['reason'] ?? null,
        ];
    }

    /** @return array{due: string, reason: string, data_mailed: ?string}|null */
    public function pendingDeletion(string $loginName): ?array {
        $row = $this->dao->row("SELECT due, reason, data_mailed FROM consent_deletion
            WHERE login_name_fk = :l AND cancelled IS NULL AND done IS NULL", ['l' => $loginName]);
        return $row === null ? null : ['due' => (string) $row['due'], 'reason' => (string) $row['reason'],
            'data_mailed' => $row['data_mailed'] !== null ? (string) $row['data_mailed'] : null];
    }

    /** Zapíše `shown` – nejvýše jednou denně na účet a verzi. */
    public function markShown(string $loginName): void {
        $version = $this->config->version(ConsentConfig::VISITOR_DATA);
        $today = $this->now()->format('Y-m-d');
        $exists = $this->dao->row("SELECT 1 AS x FROM consent_event WHERE login_name_fk = :l AND purpose = :p
            AND action = 'shown' AND version = :v AND created >= :d LIMIT 1",
            ['l' => $loginName, 'p' => ConsentConfig::VISITOR_DATA, 'v' => $version, 'd' => $today . ' 00:00:00']);
        if ($exists === null) {
            $this->event($loginName, ConsentConfig::VISITOR_DATA, 'shown');
        }
    }

    /** Udělení souhlasu s aktuální verzí; zruší naplánované smazání. Vrací true, pokud bylo smazání zrušeno. */
    public function grant(string $loginName): bool {
        return (bool) $this->dao->transaction(function () use ($loginName) {
            $this->event($loginName, ConsentConfig::VISITOR_DATA, 'granted');
            $cancelled = $this->dao->exec("UPDATE consent_deletion SET cancelled = :n
                WHERE login_name_fk = :l AND cancelled IS NULL AND done IS NULL",
                ['n' => $this->stamp(), 'l' => $loginName]);
            if ($cancelled > 0) {
                $this->event($loginName, ConsentConfig::VISITOR_DATA, 'deletion_cancelled');
            }
            return $cancelled > 0;
        });
    }

    /**
     * Odvolání souhlasu: záznam `revoked` a smazání za `revokeDays` dní (nebo dřívější už naplánovaný termín).
     * Vrací termín smazání 'Y-m-d H:i:s'.
     */
    public function revoke(string $loginName): string {
        return (string) $this->dao->transaction(function () use ($loginName) {
            $this->event($loginName, ConsentConfig::VISITOR_DATA, 'revoked');
            $due = $this->now()->modify('+' . $this->config->revokeDays() . ' days');
            return $this->schedule($loginName, self::REASON_REVOKED, $due);
        });
    }

    /**
     * Naplánuje smazání (pokud už nějaké čeká, ponechá dřívější termín). Vrací platný termín.
     */
    public function schedule(string $loginName, string $reason, \DateTimeImmutable $due): string {
        $pending = $this->pendingDeletion($loginName);
        if ($pending !== null && $pending['due'] <= $due->format('Y-m-d H:i:s')) {
            return $pending['due'];
        }
        $this->dao->exec("DELETE FROM consent_deletion WHERE login_name_fk = :l", ['l' => $loginName]);
        $this->dao->exec("INSERT INTO consent_deletion (login_name_fk, reason, due, created) VALUES (:l, :r, :d, :c)",
            ['l' => $loginName, 'r' => $reason, 'd' => $due->format('Y-m-d H:i:s'), 'c' => $this->stamp()]);
        $this->event($loginName, ConsentConfig::VISITOR_DATA, 'deletion_scheduled', $reason . ' ' . $due->format('Y-m-d H:i'));
        return $due->format('Y-m-d H:i:s');
    }

    /** Záznam kroku (mail_sent, data_mailed, deleted …). */
    public function event(string $loginName, string $purpose, string $action, ?string $detail = null): void {
        $this->dao->exec("INSERT INTO consent_event (login_name_fk, purpose, version, action, detail, created)
            VALUES (:l, :p, :v, :a, :d, :c)", ['l' => $loginName, 'p' => $purpose,
            'v' => $this->config->version($purpose) !== '' ? $this->config->version($purpose) : $this->config->version(ConsentConfig::VISITOR_DATA),
            'a' => $action, 'd' => $detail === null ? null : mb_substr($detail, 0, 255), 'c' => $this->stamp()]);
    }

    /**
     * Přehled pro administraci: počty platných souhlasů podle verze, čekající smazání, odeslané e-maily.
     *
     * @return array{byVersion: array<string, int>, pendingDeletions: int, dueDeletions: int, toMailData: int}
     */
    public function overview(): array {
        $byVersion = [];
        foreach ($this->dao->rows("SELECT e.version, COUNT(*) AS n FROM consent_event e
                JOIN (SELECT login_name_fk, MAX(id) AS id FROM consent_event
                      WHERE purpose = :p AND action IN ('granted', 'revoked') GROUP BY login_name_fk) last ON last.id = e.id
                WHERE e.action = 'granted' GROUP BY e.version", ['p' => ConsentConfig::VISITOR_DATA]) as $r) {
            $byVersion[(string) $r['version']] = (int) $r['n'];
        }
        $now = $this->stamp();
        $tomorrow = $this->now()->modify('+1 day')->format('Y-m-d H:i:s');
        $count = fn(string $where, array $p) => (int) ($this->dao->row("SELECT COUNT(*) AS n FROM consent_deletion
            WHERE cancelled IS NULL AND done IS NULL AND $where", $p)['n'] ?? 0);
        return [
            'byVersion' => $byVersion,
            'pendingDeletions' => $count('1 = 1', []),
            'dueDeletions' => $count('due <= :n', ['n' => $now]),
            'toMailData' => $count('data_mailed IS NULL AND due <= :t', ['t' => $tomorrow]),
        ];
    }

    /** @return list<array{login: string, due: string, reason: string}> čekající smazání s termínem do $until */
    public function deletionsDueBy(\DateTimeImmutable $until, bool $onlyNotMailed = false, int $limit = 50): array {
        $rows = $this->dao->rows("SELECT login_name_fk AS login, due, reason FROM consent_deletion
            WHERE cancelled IS NULL AND done IS NULL AND due <= :u" . ($onlyNotMailed ? " AND data_mailed IS NULL" : "")
            . " ORDER BY due LIMIT " . max(1, $limit), ['u' => $until->format('Y-m-d H:i:s')]);
        return array_map(fn($r) => ['login' => (string) $r['login'], 'due' => (string) $r['due'], 'reason' => (string) $r['reason']], $rows);
    }

    public function markDataMailed(string $loginName, string $detail): void {
        $this->dao->exec("UPDATE consent_deletion SET data_mailed = :n WHERE login_name_fk = :l", ['n' => $this->stamp(), 'l' => $loginName]);
        $this->event($loginName, ConsentConfig::DELETION_MAIL, 'data_mailed', $detail);
    }

    public function markDone(string $loginName, string $detail): void {
        $this->dao->exec("UPDATE consent_deletion SET done = :n WHERE login_name_fk = :l AND done IS NULL", ['n' => $this->stamp(), 'l' => $loginName]);
        $this->event($loginName, ConsentConfig::VISITOR_DATA, 'deleted', $detail);
    }

    /** Návštěvníci se souhlasem starší verze nebo bez souhlasu, kteří ještě nedostali e-mail s aktuální verzí. */
    public function newTermsRecipients(array $candidateLogins): array {
        $version = $this->config->version(ConsentConfig::VISITOR_DATA);
        $ret = [];
        foreach ($candidateLogins as $login) {
            $login = (string) $login;
            if ($this->state($login)['granted']) {
                continue;
            }
            $mailed = $this->dao->row("SELECT 1 AS x FROM consent_event WHERE login_name_fk = :l AND purpose = :p
                AND action = 'mail_sent' AND version = :v LIMIT 1",
                ['l' => $login, 'p' => ConsentConfig::UPDATE_MAIL, 'v' => $this->config->version(ConsentConfig::UPDATE_MAIL) ?: $version]);
            if ($mailed === null) {
                $ret[] = $login;
            }
        }
        return $ret;
    }

    private function now(): \DateTimeImmutable {
        return ($this->clock)();
    }

    private function stamp(): string {
        return $this->now()->format('Y-m-d H:i:s');
    }
}
