<?php

namespace Events\Service\Stand;

use Events\Model\Dao\Stand\StandContactDao;
use Events\Service\Lottery\LotteryService;

/**
 * B3 (#259, docs/vp/zadani/B3.md): karta kontaktu na stánku po skenu QR návštěvníka zástupcem firmy, kontakty ze stánku,
 * navštívené stánky návštěvníka, značky u pozic, losy za stánky (D2).
 *
 * Osobní údaje návštěvníka na kartě rozhoduje volající podle souhlasu (C1) – služba je jen načte.
 */
class StandContactService {

    public const RATING_STEP = 0.05;

    public function __construct(
            private StandContactDao $dao,
            private ?LotteryService $lotteries = null) {
    }

    /**
     * Sken zástupcem: založí kartu (firma + návštěvník / útržek), nebo u opakovaného skenu zvýší počet skenů.
     *
     * @return array{id: int, number: int, new: bool}
     */
    public function onScan(int $companyId, ?string $visitorLogin, ?int $paperId, string $by, bool $test): array {
        return $this->dao->transaction(function () use ($companyId, $visitorLogin, $paperId, $by, $test) {
            [$who, $param] = $paperId !== null ? ['paper_ticket_id_fk = :v', $paperId] : ['visitor_login = :v', (string) $visitorLogin];
            $row = $this->dao->row("SELECT id, number FROM stand_contact WHERE company_id_fk = :c AND $who FOR UPDATE",
                ['c' => $companyId, 'v' => $param]);
            if ($row !== null) {
                $this->dao->exec("UPDATE stand_contact SET scans = scans + 1 WHERE id = :id", ['id' => (int) $row['id']]);
                return ['id' => (int) $row['id'], 'number' => (int) $row['number'], 'new' => false];
            }
            $number = 1 + (int) ($this->dao->row("SELECT MAX(number) AS m FROM stand_contact WHERE company_id_fk = :c",
                ['c' => $companyId])['m'] ?? 0);
            $this->dao->exec("INSERT INTO stand_contact (company_id_fk, visitor_login, paper_ticket_id_fk, number, created_by, test)
                VALUES (:c, :v, :p, :n, :b, :t)", ['c' => $companyId, 'v' => $paperId !== null ? null : $visitorLogin,
                'p' => $paperId, 'n' => $number, 'b' => $by, 't' => $test ? 1 : 0]);
            return ['id' => $this->dao->lastId(), 'number' => $number, 'new' => true];
        });
    }

    /** Id karty bez změny (opakovaně odeslaný sken z fronty), nebo null. */
    public function findId(int $companyId, ?string $visitorLogin, ?int $paperId): ?int {
        [$who, $param] = $paperId !== null ? ['paper_ticket_id_fk = :v', $paperId] : ['visitor_login = :v', (string) $visitorLogin];
        $row = $this->dao->row("SELECT id FROM stand_contact WHERE company_id_fk = :c AND $who", ['c' => $companyId, 'v' => $param]);
        return $row === null ? null : (int) $row['id'];
    }

    /** @return array<string, mixed>|null karta s pozicemi (jobIds) */
    public function contact(int $id): ?array {
        $row = $this->dao->row("SELECT sc.*, COALESCE(NULLIF(c.presented_name, ''), c.name) AS company_name,
                p.number AS paper_number
            FROM stand_contact sc JOIN company c ON c.id = sc.company_id_fk
            LEFT JOIN lottery_paper_ticket p ON p.id = sc.paper_ticket_id_fk
            WHERE sc.id = :id", ['id' => $id]);
        if ($row === null) {
            return null;
        }
        $row['jobIds'] = array_map(fn($r) => (int) $r['job_id_fk'],
            $this->dao->rows("SELECT job_id_fk FROM stand_contact_job WHERE stand_contact_id_fk = :id", ['id' => $id]));
        return $row;
    }

    /** Je přihlášený zástupce zástupcem firmy karty? */
    public function isRepresentativeOf(string $repLogin, int $companyId): bool {
        return $this->dao->row("SELECT 1 AS x FROM representative WHERE login_login_name = :l AND company_id = :c",
            ['l' => $repLogin, 'c' => $companyId]) !== null;
    }

    /** Uloží poznámku, hodnocení (0–1, zaokrouhleno na krok) a pozice (jen pozice firmy karty). */
    public function update(int $id, ?string $note, ?float $rating, array $jobIds, string $by): void {
        $contact = $this->contact($id);
        if ($contact === null) {
            return;
        }
        $rating = $rating === null ? null : self::normalizeRating($rating);
        $valid = array_map(fn($r) => (int) $r['id'], $this->dao->rows("SELECT id FROM job WHERE company_id = :c",
            ['c' => (int) $contact['company_id_fk']]));
        $jobIds = array_values(array_intersect(array_unique(array_map('intval', $jobIds)), $valid));
        $this->dao->transaction(function () use ($id, $note, $rating, $jobIds, $by) {
            $this->dao->exec("UPDATE stand_contact SET note = :n, rating = :r, updated_by = :b, updated = NOW() WHERE id = :id",
                ['n' => $note === null || trim($note) === '' ? null : mb_substr(trim($note), 0, 5000),
                 'r' => $rating === null ? null : number_format($rating, 2, '.', ''), 'b' => $by, 'id' => $id]);
            $this->dao->exec("DELETE FROM stand_contact_job WHERE stand_contact_id_fk = :id", ['id' => $id]);
            foreach ($jobIds as $jobId) {
                $this->dao->exec("INSERT INTO stand_contact_job (stand_contact_id_fk, job_id_fk) VALUES (:id, :j)", ['id' => $id, 'j' => $jobId]);
            }
        });
    }

    public static function normalizeRating(float $rating): float {
        $rating = max(0.0, min(1.0, $rating));
        return round(round($rating / self::RATING_STEP) * self::RATING_STEP, 2);
    }

    /**
     * Kontakty ze stánku firmy (všichni zástupci firmy).
     *
     * @return list<array<string, mixed>> s klíčem jobNames
     */
    public function listForCompany(int $companyId, bool $test, string $order = 'time'): array {
        $orderBy = $order === 'rating' ? 'sc.rating IS NULL, sc.rating DESC, sc.created DESC' : 'sc.created DESC';
        $rows = $this->dao->rows("SELECT sc.*, p.number AS paper_number FROM stand_contact sc
            LEFT JOIN lottery_paper_ticket p ON p.id = sc.paper_ticket_id_fk
            WHERE sc.company_id_fk = :c AND sc.test = :t ORDER BY $orderBy", ['c' => $companyId, 't' => $test ? 1 : 0]);
        $names = $this->contactJobNames(array_map(fn($r) => (int) $r['id'], $rows));
        foreach ($rows as &$r) {
            $r['jobNames'] = $names[(int) $r['id']] ?? [];
        }
        return $rows;
    }

    /**
     * Kontakty ze všech stánků (přehled pro administrátora veletrhu), volitelně jen jedné firmy.
     *
     * @return list<array<string, mixed>> řádky stand_contact + paper_number, company_name, jobNames
     */
    public function listAll(bool $test, string $order = 'time', ?int $companyId = null): array {
        $orderBy = match ($order) {
            'rating' => 'sc.rating IS NULL, sc.rating DESC, sc.created DESC',
            'company' => 'c.name, sc.created DESC',
            default => 'sc.created DESC',
        };
        $params = ['t' => $test ? 1 : 0];
        $where = 'sc.test = :t';
        if ($companyId !== null) {
            $where .= ' AND sc.company_id_fk = :c';
            $params['c'] = $companyId;
        }
        $rows = $this->dao->rows("SELECT sc.*, p.number AS paper_number, c.name AS company_name FROM stand_contact sc
            JOIN company c ON c.id = sc.company_id_fk
            LEFT JOIN lottery_paper_ticket p ON p.id = sc.paper_ticket_id_fk
            WHERE $where ORDER BY $orderBy", $params);
        $names = $this->contactJobNames(array_map(fn($r) => (int) $r['id'], $rows));
        foreach ($rows as &$r) {
            $r['jobNames'] = $names[(int) $r['id']] ?? [];
        }
        return $rows;
    }

    /** Firmy, u jejichž stánku je aspoň jeden kontakt. @return array<int, string> id => název */
    public function companiesWithContacts(bool $test): array {
        $ret = [];
        foreach ($this->dao->rows("SELECT c.id, c.name, COUNT(*) AS n FROM stand_contact sc JOIN company c ON c.id = sc.company_id_fk
                WHERE sc.test = :t GROUP BY c.id, c.name ORDER BY c.name", ['t' => $test ? 1 : 0]) as $r) {
            $ret[(int) $r['id']] = $r['name'] . ' (' . (int) $r['n'] . ')';
        }
        return $ret;
    }

    /** @return array<int, list<string>> id kontaktu => názvy pozic */
    private function contactJobNames(array $contactIds): array {
        if (!$contactIds) {
            return [];
        }
        $in = implode(',', array_map('intval', $contactIds));
        $ret = [];
        foreach ($this->dao->rows("SELECT scj.stand_contact_id_fk AS cid, j.nazev FROM stand_contact_job scj
                JOIN job j ON j.id = scj.job_id_fk WHERE scj.stand_contact_id_fk IN ($in) ORDER BY j.nazev") as $r) {
            $ret[(int) $r['cid']][] = (string) $r['nazev'];
        }
        return $ret;
    }

    /**
     * Pozice firmy se značkami: počet zájmů (P1) a „mluvilo se“ (karty). Pro návštěvníka ($visitorLogin) navíc jeho značky.
     *
     * @return list<array{id: int, name: string, published: bool, interests: int, talked: int, myInterest: bool, myTalked: bool}>
     */
    public function companyJobs(int $companyId, ?string $visitorLogin = null, bool $onlyPublished = false): array {
        $rows = $this->dao->rows("SELECT j.id, j.nazev, j.published,
                (SELECT COUNT(*) FROM visitor_job_request r WHERE r.job_id = j.id) AS interests,
                (SELECT COUNT(*) FROM stand_contact_job scj WHERE scj.job_id_fk = j.id) AS talked,
                (SELECT COUNT(*) FROM visitor_job_request r2 WHERE r2.job_id = j.id AND r2.login_login_name = :v1) AS my_interest,
                (SELECT COUNT(*) FROM stand_contact_job scj2 JOIN stand_contact sc ON sc.id = scj2.stand_contact_id_fk
                    WHERE scj2.job_id_fk = j.id AND sc.visitor_login = :v2) AS my_talked
            FROM job j WHERE j.company_id = :c" . ($onlyPublished ? " AND j.published = 1" : "") . " ORDER BY j.nazev",
            ['c' => $companyId, 'v1' => (string) $visitorLogin, 'v2' => (string) $visitorLogin]);
        return array_map(fn($r) => [
            'id' => (int) $r['id'], 'name' => (string) ($r['nazev'] ?? ''), 'published' => (bool) $r['published'],
            'interests' => (int) $r['interests'], 'talked' => (int) $r['talked'],
            'myInterest' => (int) $r['my_interest'] > 0, 'myTalked' => (int) $r['my_talked'] > 0,
        ], $rows);
    }

    /**
     * Navštívené stánky návštěvníka (karty kontaktů) – nejnovější první.
     *
     * @return list<array{companyId: int, company: string, created: string, test: bool}>
     */
    public function visitorStands(string $visitorLogin): array {
        return array_map(fn($r) => ['companyId' => (int) $r['company_id_fk'], 'company' => (string) $r['company_name'],
            'created' => (string) $r['created'], 'test' => (bool) $r['test']],
            $this->dao->rows("SELECT sc.company_id_fk, sc.created, sc.test, COALESCE(NULLIF(c.presented_name, ''), c.name) AS company_name
                FROM stand_contact sc JOIN company c ON c.id = sc.company_id_fk
                WHERE sc.visitor_login = :v ORDER BY sc.created DESC", ['v' => $visitorLogin]));
    }

    /**
     * Údaje návštěvníka z profilu (pro kartu a e-mail zástupci) – volat jen s platným souhlasem.
     *
     * @return array{profile: array<string, string>, documents: list<array{id: int, label: string, name: string}>}
     */
    public function visitorProfile(string $visitorLogin): array {
        $p = $this->dao->row("SELECT prefix, name, surname, postfix, phone, cv_education_text, cv_skills_text
            FROM visitor_profile WHERE login_login_name = :l", ['l' => $visitorLogin]);
        $profile = [];
        $documents = [];
        if ($p !== null) {
            $fullName = trim(implode(' ', array_filter([$p['prefix'] ?? '', $p['name'] ?? '', $p['surname'] ?? '', $p['postfix'] ?? ''])));
            foreach (['Jméno' => $fullName, 'Telefon' => (string) ($p['phone'] ?? ''), 'Vzdělání' => (string) ($p['cv_education_text'] ?? ''),
                    'Dovednosti' => (string) ($p['cv_skills_text'] ?? '')] as $label => $value) {
                if ($value !== '') {
                    $profile[$label] = $value;
                }
            }
            // H2e: jen dokumenty, které návštěvník označil „přikládat k zájmu o pozici“
            foreach ($this->dao->rows("SELECT d.id, d.document_filename, t.title, l.label FROM visitor_profile_document l
                    JOIN document d ON d.id = l.document_id JOIN document_type t ON t.code = l.document_type_code
                    WHERE l.visitor_profile_login_login_name = :l AND l.job_request = 1 ORDER BY t.sort, l.sort, l.id",
                    ['l' => $visitorLogin]) as $d) {
                $label = trim($d['title'] . ($d['label'] ? ' (' . $d['label'] . ')' : ''));
                $documents[] = ['id' => (int) $d['id'], 'label' => $label, 'name' => (string) ($d['document_filename'] ?: $label)];
            }
        }
        return ['profile' => $profile, 'documents' => $documents];
    }

    /** Sloupce profilu návštěvníka (předvyplnění zájmu o pozici z navštívených stánků). @return array<string, string> */
    public function visitorProfileRaw(string $visitorLogin): array {
        $p = $this->dao->row("SELECT prefix, name, surname, postfix, phone, cv_education_text, cv_skills_text
            FROM visitor_profile WHERE login_login_name = :l", ['l' => $visitorLogin]);
        return $p === null ? [] : array_map(fn($v) => (string) $v, $p);
    }

    /** Obsah dokumentu profilu (příloha e-mailu zástupci). @return array{name: string, mime: string, content: string}|null */
    public function document(int $id): ?array {
        $d = $this->dao->row("SELECT content, document_filename, document_mimetype FROM document WHERE id = :id", ['id' => $id]);
        return $d === null ? null : ['name' => (string) ($d['document_filename'] ?: 'dokument'),
            'mime' => (string) ($d['document_mimetype'] ?: 'application/octet-stream'), 'content' => (string) $d['content']];
    }

    /**
     * D2: losy do hry stánků za navštívené stánky – podle počtu různých firem (karty, ostré / zkušební zvlášť) v losováních,
     * do kterých je návštěvník zapojený (stejný druh – ostré / zkušební). Jen se zapnutou hrou stánků (vp.hra-stanku).
     * Vrací počet nově přidaných losů do hry.
     */
    public function grantStandTickets(string $visitorLogin, bool $test): int {
        if ($this->lotteries === null || !$this->lotteries->gameEnabled()) {
            return 0;
        }
        $stands = (int) ($this->dao->row("SELECT COUNT(DISTINCT company_id_fk) AS n FROM stand_contact
            WHERE visitor_login = :v AND test = :t", ['v' => $visitorLogin, 't' => $test ? 1 : 0])['n'] ?? 0);
        $count = $this->lotteries->config()->standTickets($stands);
        if ($count <= 0) {
            return 0;
        }
        $added = 0;
        foreach ($this->lotteries->openLotteries() as $lottery) {
            if ((bool) ($lottery['test'] ?? false) !== $test || !$this->lotteries->isJoined((int) $lottery['id'], $visitorLogin)) {
                continue;
            }
            $added += $this->lotteries->grantStandTickets((int) $lottery['id'], $visitorLogin, $count);
        }
        return $added;
    }

    /**
     * D2 pro návštěvníka: počet stánků, losy do hry stánků a kolik stánků zbývá do dalšího losu do hry.
     * S vypnutou hrou stánků 0 / null (stránka hru neukazuje).
     * @return array{stands: int, tickets: int, toNext: ?int}
     */
    public function standTicketProgress(string $visitorLogin, bool $test): array {
        $stands = (int) ($this->dao->row("SELECT COUNT(DISTINCT company_id_fk) AS n FROM stand_contact
            WHERE visitor_login = :v AND test = :t", ['v' => $visitorLogin, 't' => $test ? 1 : 0])['n'] ?? 0);
        $config = $this->lotteries?->config();
        if ($config === null || $config->standsPerTicket <= 0 || $config->maxStandTickets <= 0 || !$this->lotteries->gameEnabled()) {
            return ['stands' => $stands, 'tickets' => 0, 'toNext' => null];
        }
        $tickets = $config->standTickets($stands);
        $toNext = $tickets >= $config->maxStandTickets ? null : $config->standsPerTicket - ($stands % $config->standsPerTicket);
        return ['stands' => $stands, 'tickets' => $tickets, 'toNext' => $toNext];
    }

    /** Smaže zkušební kontakty (B1: zkušební skeny se mažou zvlášť). */
    public function deleteTestContacts(): int {
        return $this->dao->exec("DELETE FROM stand_contact WHERE test = 1");
    }

    /** C1: anonymizace kontaktů návštěvníka po smazání údajů (číslo, hodnocení, pozice zůstanou). */
    public function anonymize(string $visitorLogin): int {
        return $this->dao->exec("UPDATE stand_contact SET visitor_login = NULL, note = NULL WHERE visitor_login = :v", ['v' => $visitorLogin]);
    }
}
