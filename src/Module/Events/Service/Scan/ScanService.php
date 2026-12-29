<?php

namespace Events\Service\Scan;

use Access\Staff\StaffStationKind;
use Events\Model\Dao\Scan\VisitorScanDao;
use Events\Service\Lottery\AuthLookup;
use Events\Service\Lottery\LotteryDrawService;
use Events\Service\Lottery\LotteryPaperService;
use Events\Service\Lottery\LotteryScanService;
use Events\Service\Lottery\LotteryService;
use Events\Service\Lottery\ScanTime;
use Events\Service\Lottery\VisitorCodeGenerator;

/**
 * B1 (#234): sken vstupenky návštěvníka na stanovišti – evidence (visitor_scan) a akce podle druhu stanoviště
 * (docs/vp/zadani/B1.md, Rozsah 3):
 * - vchod – vydání losu, infostánek – prodloužení losu (stávající D1 přes LotteryScanService, klíče stanovišť D1),
 * - výdej výher – nepřevzaté výhry návštěvníka (převzetí claimPrize()),
 * - poradna, stánek firmy – jen evidence.
 * Opakovaný sken téhož návštěvníka na stejném stanovišti v krátké době se jen poznamená (bez akce losování).
 *
 * Vstupenkou je QR návštěvníka (mobil) a pro návštěvníka bez telefonu QR na útržku papírového anketního lístku (D1c).
 * Útržek platí jen v den veletrhu (ScanConfig::isPaperValid) a jen v losování, ke kterému byl lístek vytištěn; eviduje se
 * odkazem na lístek (login jen pokud už byl lístek přiřazen), obsluha vidí „Lístek č. …“.
 *
 * E-mail návštěvníka (pro obsluhu losování) dodává AuthLookup – do #233 čte DB auth přímo, pak volání modulu auth.
 * Deklarovaná odchylka ADR 001 (Dao + služba s poli, jako D1).
 */
class ScanService {

    public function __construct(
        private VisitorScanDao $dao,
        private ScanConfig $config,
        private LotteryService $lotteries,
        private LotteryScanService $lotteryScan,
        private LotteryDrawService $draws,
        private ?AuthLookup $authLookup = null,
        private ?LotteryPaperService $papers = null,
    ) {
    }

    public function config(): ScanConfig {
        return $this->config;
    }

    /**
     * @return array{ok: bool, result: string, message: string, name: string, login?: string, email?: string,
     *               prizes?: list<array>, repeated?: bool, test?: bool}
     */
    public function scan(string $scannedText, ?string $scannedAt, ScanActor $actor): array {
        $paperCode = LotteryPaperService::codeFromScannedText($scannedText);
        if ($paperCode !== null && $this->papers !== null) {
            return $this->scanPaper($paperCode, $scannedText, $scannedAt, $actor);
        }
        $number = LotteryPaperService::numberFromText($scannedText);
        if ($number !== null && $this->papers !== null) {
            // ručně opsané číslo lístku z útržku (poškozený QR): lístek otevřeného losování s tímto číslem
            $at = ScanTime::resolve($scannedAt, $this->lotteries->now(), $this->config->maxOfflineMinutes) ?? $this->lotteries->now();
            $found = array_values(array_filter(array_map(fn($l) => $this->papers->byNumber((int) $l['id'], $number),
                $this->lotteriesFor($this->config->isTest($at)))));
            if (count($found) !== 1) {
                return ['ok' => false, 'result' => 'unknown_code', 'name' => '', 'message' => $found
                    ? 'Číslo lístku je ve více losováních – naskenujte QR kód útržku.'
                    : LotteryPaperService::label($number) . ' v otevřeném losování není.'];
            }
            return $this->scanPaper((string) $found[0]['code'], LotteryPaperService::scanCode((string) $found[0]['code']), $scannedAt, $actor);
        }
        $code = VisitorCodeGenerator::fromScannedText($scannedText);
        if ($code === null) {
            return ['ok' => false, 'result' => 'invalid_code', 'message' => 'Neplatný kód – to není vstupenka veletrhu.', 'name' => ''];
        }
        $login = $this->lotteries->loginByCode($code);
        if ($login === null) {
            return ['ok' => false, 'result' => 'unknown_code', 'message' => 'Neznámá vstupenka.', 'name' => ''];
        }
        $at = ScanTime::resolve($scannedAt, $this->lotteries->now(), $this->config->maxOfflineMinutes);
        if ($at === null) {
            return ['ok' => false, 'result' => 'too_old', 'message' => 'Sken je příliš starý, naskenujte vstupenku znovu.', 'name' => ''];
        }
        return $this->record($login, null, $at, $actor, $scannedText, self::hasClientTime($scannedAt));
    }

    /** Útržek papírového lístku = vstupenka návštěvníka bez telefonu (jen v den veletrhu). */
    private function scanPaper(string $paperCode, string $scannedText, ?string $scannedAt, ScanActor $actor): array {
        $ticket = $this->papers->byCode($paperCode);
        if ($ticket === null) {
            return ['ok' => false, 'result' => 'unknown_code', 'message' => 'Neznámý útržek – to není vstupenka veletrhu.', 'name' => ''];
        }
        $at = ScanTime::resolve($scannedAt, $this->lotteries->now(), $this->config->maxOfflineMinutes);
        if ($at === null) {
            return ['ok' => false, 'result' => 'too_old', 'message' => 'Sken je příliš starý, naskenujte útržek znovu.', 'name' => ''];
        }
        if (!$this->config->isPaperValid($at)) {
            return ['ok' => false, 'result' => 'paper_expired', 'message' => 'Útržek platí jako vstupenka jen v den veletrhu.',
                'name' => LotteryPaperService::label((int) $ticket['number'])];
        }
        $login = $ticket['login_login_name_fk'] !== null ? (string) $ticket['login_login_name_fk'] : null;
        return $this->record($login, $ticket, $at, $actor, $scannedText, self::hasClientTime($scannedAt));
    }

    /** Ruční záznam podle loginu (vyhledání návštěvníka bez telefonu). */
    public function manual(string $login, ScanActor $actor): array {
        if ($login === '') {
            return ['ok' => false, 'result' => 'unknown_login', 'message' => 'Návštěvník nenalezen.', 'name' => ''];
        }
        return $this->record($login, null, $this->lotteries->now(), $actor, null);
    }

    /**
     * @param string|null $login návštěvník (u útržku jen pokud byl lístek přiřazen)
     * @param array|null $paper řádek lottery_paper_ticket u skenu útržku
     */
    private function record(?string $login, ?array $paper, \DateTimeImmutable $at, ScanActor $actor, ?string $scannedText,
            bool $clientTime = false): array {
        $test = $this->config->isTest($at);
        $paperId = $paper !== null ? (int) $paper['id'] : null;
        if ($clientTime && $this->isResent($login, $paperId, $actor->stationLogin, $at)) {
            // fronta skeneru odeslala tentýž sken znovu (odpověď se předtím ztratila) – nic nového nezapisovat
            $contactId = ($actor->isRepresentative() && $actor->companyId !== null && $this->standsEnabled())
                ? $this->stands->findId($actor->companyId, $login, $paperId) : null;
            return ['ok' => true, 'result' => 'recorded', 'repeated' => true, 'resent' => true, 'test' => $test,
                'contactId' => $contactId,
                'name' => $actor->isRepresentative() ? '' : ($paper !== null ? LotteryPaperService::label((int) $paper['number'])
                    : $this->lotteries->displayName((string) $login)),
                'message' => $actor->isRepresentative() ? 'Návštěvník zaznamenán.' : 'Už zaznamenáno (sken odeslán znovu).'];
        }
        $repeated = $this->isRepeated($login, $paperId, $actor->stationLogin, $at);
        $this->dao->exec("INSERT INTO visitor_scan (visitor_login, paper_ticket_id_fk, station_login, station_name, station_kind,
                staff_person, company_id_fk, scanned, repeated, test) VALUES (:v, :pt, :sl, :sn, :sk, :p, :c, :t, :r, :x)", [
            'v' => $paper !== null ? null : $login, 'pt' => $paperId,
            'sl' => $actor->stationLogin, 'sn' => $actor->stationName, 'sk' => $actor->stationKind,
            'p' => $actor->person, 'c' => $actor->companyId, 't' => $at->format('Y-m-d H:i:s'),
            'r' => $repeated ? 1 : 0, 'x' => $test ? 1 : 0,
        ]);

        if ($actor->isRepresentative()) {
            $out = ['ok' => true, 'result' => 'recorded', 'message' => 'Návštěvník zaznamenán.', 'name' => ''];
            if ($actor->companyId !== null && $this->standsEnabled()) {
                $out = $this->standScan($actor, $login, $paperId, $test) + $out;   // D2: zpráva o losu do hry má přednost
            }
            return $out;
        }
        $label = $paper !== null ? LotteryPaperService::label((int) $paper['number']) : null;
        $out = [
            'ok' => true,
            'result' => 'recorded',
            'name' => $label ?? $this->lotteries->displayName((string) $login),
            'repeated' => $repeated,
            'test' => $test,
        ];
        if ($actor->seesVisitorDetail() && $login !== null) {
            $out['login'] = $login;
            $out['email'] = (string) ($this->authLookup?->emailOf($login) ?? '');
        }
        $messages = [$repeated ? 'Už zaznamenáno před chvílí.' : 'Zaznamenáno.'];
        if ($test) {
            $messages[] = '(zkušební sken)';
        }
        $kind = $actor->stationKind;
        if (!$repeated && in_array($kind, [StaffStationKind::ENTRANCE, StaffStationKind::INFO_DESK], true)) {
            foreach ($this->lotteriesFor($test) as $lottery) {
                if ($paper !== null && (int) $paper['lottery_id_fk'] !== (int) $lottery['id']) {
                    continue;   // útržek hraje jen v losování, ke kterému byl lístek vytištěn
                }
                // klíče stanovišť D1 (ConfigurationEvents::lottery()['stations']) = druhy vchod / infostanek
                $res = $scannedText !== null
                    ? $this->lotteryScan->scan((int) $lottery['id'], $scannedText, $kind, $at->format(DATE_ATOM), $actor->login)
                    : $this->lotteryScan->manual((int) $lottery['id'], (string) $login, $kind === StaffStationKind::ENTRANCE, $actor->login);
                if (($res['result'] ?? '') !== LotteryScanService::R_NOT_JOINED) {
                    $messages[] = $lottery['name'] . ': ' . $res['message'];
                }
            }
        }
        if ($kind === StaffStationKind::PRIZE_DESK) {
            $wins = $paper !== null ? $this->draws->unclaimedOfPaper((int) $paper['id']) : $this->draws->unclaimedOfLogin((string) $login);
            $out['prizes'] = array_map(fn($w) => [
                'winnerId' => (int) $w['id'],
                'prize' => (string) $w['prize_name'],
                'lottery' => (string) $w['lottery_name'],
                'drawn' => (string) ($w['drawn'] ?? ''),
            ], $wins);
            $messages[] = $out['prizes'] ? 'Nepřevzaté výhry: ' . count($out['prizes']) . '.' : 'Žádná nepřevzatá výhra.';
        }
        $out['message'] = implode(' ', $messages);
        return $out;
    }

    /** B3 (#259): karty kontaktů na stánku – služba nastavená a přepínač vp.stanek. */
    public function setStands(\Events\Service\Stand\StandContactService $stands, ?\Events\Service\Consent\VisitorConsentService $consents = null): static {
        $this->stands = $stands;
        $this->consents = $consents;
        return $this;
    }

    private ?\Events\Service\Stand\StandContactService $stands = null;
    private ?\Events\Service\Consent\VisitorConsentService $consents = null;

    private function standsEnabled(): bool {
        return $this->stands !== null && \Application\Feature\FeatureFlags::fromConfiguration()->isEnabled('vp.stanek');
    }

    /**
     * B3: sken zástupcem – karta kontaktu, krok 2 souhlasu (C1: sken = odeslání údajů firmě, jen s platným souhlasem),
     * losy do hry stánků (D2). Chyba karty nesmí shodit evidenci skenu.
     *
     * @return array{contactId?: int, contactNumber?: int, standTickets?: int}
     */
    private function standScan(ScanActor $actor, ?string $login, ?int $paperId, bool $test): array {
        try {
            $contact = $this->stands->onScan((int) $actor->companyId, $login, $paperId, $actor->login, $test);
            $out = ['contactId' => $contact['id'], 'contactNumber' => $contact['number']];
            if ($login !== null && $contact['new']) {
                $features = \Application\Feature\FeatureFlags::fromConfiguration();
                if ($this->consents !== null && $features->isEnabled(\Access\Consent\ConsentConfig::FEATURE)
                        && $this->consents->dataVisibleToOthers($login)) {
                    $this->consents->recordSent($login, \Access\Consent\ConsentConfig::STAND_SCAN, null, (int) $actor->companyId);
                }
                $out['standTickets'] = $this->stands->grantStandTickets($login, $test);
                if ($out['standTickets'] > 0) {   // D2: hra stánků
                    $n = (int) $out['standTickets'];
                    $out['message'] = 'Návštěvník zaznamenán. Získal ' . $n . ' ' . ($n === 1 ? 'los' : ($n < 5 ? 'losy' : 'losů'))
                        . ' do hry stánků.';
                }
            }
            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Otevřená losování na místě; zkušební sken jen zkušební losování, ostrý jen ostrá. */
    private function lotteriesFor(bool $test): array {
        return array_values(array_filter($this->lotteries->openLotteries(),
            fn($l) => (bool) ($l['test'] ?? false) === $test));
    }

    /** Čas skenu poslal telefon (fronta skeneru) – jen pak se hledá stejný sken odeslaný znovu. */
    private static function hasClientTime(?string $scannedAt): bool {
        return $scannedAt !== null && trim($scannedAt) !== '';
    }

    /** Stejný návštěvník / útržek, stejné stanoviště, stejná sekunda skenu = opakované odeslání téhož skenu z fronty. */
    private function isResent(?string $login, ?int $paperId, string $stationLogin, \DateTimeImmutable $at): bool {
        [$who, $param] = $paperId !== null ? ['paper_ticket_id_fk = :v', $paperId] : ['visitor_login = :v', (string) $login];
        return $this->dao->row("SELECT 1 AS x FROM visitor_scan WHERE $who AND station_login = :s AND scanned = :t LIMIT 1",
            ['v' => $param, 's' => $stationLogin, 't' => $at->format('Y-m-d H:i:s')]) !== null;
    }

    private function isRepeated(?string $login, ?int $paperId, string $stationLogin, \DateTimeImmutable $at): bool {
        if ($this->config->repeatSeconds <= 0) {
            return false;
        }
        [$who, $param] = $paperId !== null ? ['paper_ticket_id_fk = :v', $paperId] : ['visitor_login = :v', (string) $login];
        $from = $at->modify('-' . $this->config->repeatSeconds . ' seconds')->format('Y-m-d H:i:s');
        return $this->dao->row("SELECT 1 AS x FROM visitor_scan WHERE $who AND station_login = :s
                AND scanned >= :f AND scanned <= :t LIMIT 1",
            ['v' => $param, 's' => $stationLogin, 'f' => $from, 't' => $at->format('Y-m-d H:i:s')]) !== null;
    }

    /** Převzetí výhry na výdeji (po dni začátku veletrhu „na pracovišti“). */
    public function claimPrize(int $winnerId, ScanActor $actor): bool {
        if ($actor->stationKind !== StaffStationKind::PRIZE_DESK || !$actor->isOrganizer()) {
            return false;
        }
        $by = $actor->person !== null ? $actor->login . ' (' . $actor->person . ')' : $actor->login;
        return $this->draws->claim($winnerId, $this->config->isAfterEventDay($this->lotteries->now()), mb_substr($by, 0, 100));
    }

    /**
     * Vyhledání návštěvníka (bez telefonu): login, jméno, e-mail.
     *
     * @return list<array{login:string,name:string,email:string}>
     */
    public function search(string $q): array {
        $q = trim($q);
        $byEmail = (str_contains($q, '@') && $this->authLookup) ? $this->authLookup->loginsByEmail($q) : [];
        $found = $this->lotteries->searchVisitors(0, $q, $byEmail);
        return array_map(fn($v) => [
            'login' => (string) $v['login'],
            'name' => (string) $v['name'],
            'email' => (string) ($this->authLookup?->emailOf((string) $v['login']) ?? ''),
        ], $found);
    }

    ### přehled pro organizátora ###

    /** Počty skenů podle stanoviště a hodiny; $test: zkušební zvlášť. */
    public function overview(bool $test): array {
        $byStation = $this->dao->rows("SELECT station_kind, station_name, COUNT(*) AS scans,
                COUNT(DISTINCT visitor_login) + COUNT(DISTINCT paper_ticket_id_fk) AS visitors,
                COUNT(DISTINCT paper_ticket_id_fk) AS papers, SUM(repeated) AS repeats
            FROM visitor_scan WHERE test = :t GROUP BY station_kind, station_name ORDER BY station_kind, station_name", ['t' => $test ? 1 : 0]);
        $byPerson = $this->dao->rows("SELECT station_name, COALESCE(staff_person, '') AS person, COUNT(*) AS scans
            FROM visitor_scan WHERE test = :t GROUP BY station_name, staff_person ORDER BY station_name, person", ['t' => $test ? 1 : 0]);
        $byHour = $this->dao->rows("SELECT DATE_FORMAT(scanned, '%Y-%m-%d %H:00') AS hour, station_kind, COUNT(*) AS scans
            FROM visitor_scan WHERE test = :t GROUP BY hour, station_kind ORDER BY hour, station_kind", ['t' => $test ? 1 : 0]);
        $entrance = (int) ($this->dao->row("SELECT COUNT(DISTINCT visitor_login) + COUNT(DISTINCT paper_ticket_id_fk) AS n FROM visitor_scan
            WHERE test = :t AND station_kind = :k", ['t' => $test ? 1 : 0, 'k' => StaffStationKind::ENTRANCE])['n'] ?? 0);
        return ['byStation' => $byStation, 'byPerson' => $byPerson, 'byHour' => $byHour, 'entranceVisitors' => $entrance];
    }

    /** Řádky pro export CSV (bez e-mailů). */
    public function exportRows(bool $test): array {
        $rows = $this->dao->rows("SELECT s.scanned, s.station_kind, s.station_name, s.staff_person, s.visitor_login,
                pt.number AS paper_number, c.name AS company, s.repeated FROM visitor_scan s
            LEFT JOIN company c ON c.id = s.company_id_fk LEFT JOIN lottery_paper_ticket pt ON pt.id = s.paper_ticket_id_fk
            WHERE s.test = :t ORDER BY s.scanned, s.id", ['t' => $test ? 1 : 0]);
        foreach ($rows as &$r) {
            $r['visitor_name'] = $r['paper_number'] !== null ? LotteryPaperService::label((int) $r['paper_number'])
                : $this->lotteries->displayName((string) $r['visitor_login']);
        }
        return $rows;
    }

    /** Smaže zkušební skeny (administrátor po zkouškách). */
    public function deleteTestScans(): int {
        return $this->dao->exec("DELETE FROM visitor_scan WHERE test = 1");
    }
}
