<?php

namespace Auth\Service\Staff;

use Access\Enum\RoleEnum;
use Access\Staff\StaffStationKind;
use Auth\Model\Dao\Staff\StaffDao;
use Auth\Service\LoginTokenService;

/**
 * B1 (#234): obsluha veletrhu – stanoviště, jména obsluhy, kartičky a PIN (docs/vp/zadani/B1.md, Rozsah 1).
 *
 * - Stanoviště = účet v `login` + `credentials` s rolí staff (bez registrace a e-mailu) + řádek `staff_station`.
 * - Kartička stanoviště = token v `login_token` (purpose staff_card, v DB jen hash); platí od vygenerování do zneplatnění,
 *   opakovaně (peek, ne consume). Nová kartička smaže tokeny stanoviště.
 * - Zneplatnění stanoviště (deactivateStation) smaže kartičky a zakáže přihlášení PINem na toto stanoviště.
 *
 * Už přihlášená obsluha po zneplatnění doběhne do konce session (rozhodl Petr 7. 12. 2026) – modul events nesahá do DB
 * auth, takže běžící session nekontroluje. Možné rozšíření: sloupec „generace“ ve staff_station, zvýšený při zneplatnění
 * nebo nové kartičce, uložený do StaffContext při přihlášení; ověření uživatele modulem auth (`POST auth/v1/validuser`,
 * Events\Service\ValidatingService, #68) by generaci porovnalo a při rozdílu session ukončilo.
 *
 * Deklarovaná odchylka ADR 001 (Dao + služba s poli, jako D1).
 */
class StaffAccessService {

    public const PURPOSE_CARD = 'staff_card';
    /** Kartička platí do zneplatnění – v login_token je povinné `expires`, proto 20 let. */
    private const CARD_TTL_MINUTES = 60 * 24 * 365 * 20;

    public function __construct(
        private StaffDao $dao,
        private LoginTokenService $tokens,
        private ?\Closure $clock = null,
    ) {
    }

    private function now(): \DateTimeImmutable {
        return $this->clock ? ($this->clock)() : new \DateTimeImmutable();
    }

    ### stanoviště ###

    /** @return list<array{login:string,name:string,kind:string,active:bool,card:bool,cardIssued:?string}> */
    public function stations(bool $onlyActive = false): array {
        $rows = $this->dao->rows("SELECT s.login_name_fk, s.name, s.kind, s.active,
                (SELECT COUNT(*) FROM login_token t WHERE t.login_name_fk = s.login_name_fk AND t.purpose = :p) AS cards,
                (SELECT MAX(t2.created) FROM login_token t2 WHERE t2.login_name_fk = s.login_name_fk AND t2.purpose = :p2) AS card_created
            FROM staff_station s" . ($onlyActive ? " WHERE s.active = 1" : "") . " ORDER BY s.kind, s.name",
            ['p' => self::PURPOSE_CARD, 'p2' => self::PURPOSE_CARD]);
        return array_map(fn($r) => $this->stationRow($r), $rows);
    }

    public function station(string $login): ?array {
        $r = $this->dao->row("SELECT s.login_name_fk, s.name, s.kind, s.active,
                (SELECT COUNT(*) FROM login_token t WHERE t.login_name_fk = s.login_name_fk AND t.purpose = :p) AS cards,
                (SELECT MAX(t2.created) FROM login_token t2 WHERE t2.login_name_fk = s.login_name_fk AND t2.purpose = :p2) AS card_created
            FROM staff_station s WHERE s.login_name_fk = :l", ['l' => $login, 'p' => self::PURPOSE_CARD, 'p2' => self::PURPOSE_CARD]);
        return $r ? $this->stationRow($r) : null;
    }

    private function stationRow(array $r): array {
        return [
            'login' => (string) $r['login_name_fk'],
            'name' => (string) $r['name'],
            'kind' => (string) $r['kind'],
            'active' => (bool) $r['active'],
            'card' => (int) ($r['cards'] ?? 0) > 0,
            'cardIssued' => isset($r['card_created']) ? (string) $r['card_created'] : null,   // vydání = zobrazení k tisku
        ];
    }

    /**
     * Založí stanoviště: účet (login, credentials s rolí staff, bez hesla a registrace) + staff_station. Vrací login.
     *
     * @throws StaffException
     */
    public function createStation(string $name, string $kind): string {
        $name = StaffRules::normalizeName($name) ?? throw new StaffException('Zadejte název stanoviště (nejvýš 100 znaků).');
        if (!StaffStationKind::isValid($kind)) {
            throw new StaffException('Vyberte druh stanoviště.');
        }
        if ($this->dao->row("SELECT 1 AS x FROM staff_station WHERE name = :n", ['n' => $name]) !== null) {
            throw new StaffException("Stanoviště „{$name}“ už existuje.");
        }
        return $this->dao->transaction(function () use ($name, $kind) {
            $login = null;
            for ($i = 0; $i < 5 && $login === null; $i++) {
                $candidate = StaffRules::stationLoginName($name, bin2hex(random_bytes(2)));
                if ($this->dao->row("SELECT 1 AS x FROM login WHERE login_name = :l", ['l' => $candidate]) === null) {
                    $login = $candidate;
                }
            }
            if ($login === null) {
                throw new StaffException('Účet stanoviště se nepodařilo založit, zkuste to znovu.');
            }
            $this->dao->exec("INSERT INTO login (login_name) VALUES (:l)", ['l' => $login]);
            $this->dao->exec("INSERT INTO credentials (login_name_fk, password_hash, role_fk) VALUES (:l, '', :r)",
                ['l' => $login, 'r' => RoleEnum::STAFF]);
            $this->dao->exec("INSERT INTO staff_station (login_name_fk, name, kind) VALUES (:l, :n, :k)",
                ['l' => $login, 'n' => $name, 'k' => $kind]);
            return $login;
        });
    }

    /** @throws StaffException */
    public function renameStation(string $login, string $name): void {
        $name = StaffRules::normalizeName($name) ?? throw new StaffException('Zadejte název stanoviště (nejvýš 100 znaků).');
        $this->requireStation($login);
        if ($this->dao->row("SELECT 1 AS x FROM staff_station WHERE name = :n AND login_name_fk <> :l", ['n' => $name, 'l' => $login]) !== null) {
            throw new StaffException("Stanoviště „{$name}“ už existuje.");
        }
        $this->dao->exec("UPDATE staff_station SET name = :n WHERE login_name_fk = :l", ['n' => $name, 'l' => $login]);
    }

    /** Aktivuje stanoviště (kartičku je pak potřeba vygenerovat znovu). */
    public function activateStation(string $login): void {
        $this->requireStation($login);
        $this->dao->exec("UPDATE staff_station SET active = 1 WHERE login_name_fk = :l", ['l' => $login]);
    }

    /**
     * Zneplatní stanoviště: smaže jeho kartičky a zakáže přihlášení kartičkou i PINem. Běžící session doběhne (viz doc třídy).
     */
    public function deactivateStation(string $login): void {
        $this->requireStation($login);
        $this->dao->transaction(function () use ($login) {
            $this->deleteCards($login);
            $this->dao->exec("UPDATE staff_station SET active = 0 WHERE login_name_fk = :l", ['l' => $login]);
        });
    }

    private function requireStation(string $login): array {
        return $this->station($login) ?? throw new StaffException('Stanoviště nebylo nalezeno.');
    }

    ### kartičky ###

    /**
     * Nová kartička stanoviště – smaže dosavadní kartičky (ztráta) a vrátí token v čitelné podobě (jen pro tisk QR).
     *
     * @throws StaffException
     */
    public function issueCard(string $login): string {
        $station = $this->requireStation($login);
        if (!$station['active']) {
            throw new StaffException("Stanoviště „{$station['name']}“ je zneplatněné – nejdřív ho aktivujte.");
        }
        // Smazání starých kartiček a vydání nové v jedné transakci (LoginTokenDao se od pes-model 8.29 připojí k otevřené transakci).
        return $this->dao->transaction(function () use ($login) {
            $this->deleteCards($login);
            return $this->tokens->issue($login, self::PURPOSE_CARD, self::CARD_TTL_MINUTES);
        });
    }

    /**
     * Nové kartičky všech aktivních stanovišť (sada pro tisk). Vrací [login => token].
     *
     * @return array<string, string>
     */
    public function issueCardSet(): array {
        $tokens = [];
        foreach ($this->stations(true) as $station) {
            $tokens[$station['login']] = $this->issueCard($station['login']);
        }
        return $tokens;
    }

    /** Stanoviště platné kartičky (aktivní), jinak null. Kartičku nespotřebuje. */
    public function stationByCard(string $token): ?array {
        $login = $this->tokens->peek($token, self::PURPOSE_CARD);
        if ($login === null) {
            return null;
        }
        $station = $this->station($login);
        return ($station !== null && $station['active']) ? $station : null;
    }

    private function deleteCards(string $login): void {
        $this->dao->exec("DELETE FROM login_token WHERE login_name_fk = :l AND purpose = :p", ['l' => $login, 'p' => self::PURPOSE_CARD]);
    }

    ### jména obsluhy a PIN ###

    /** @return list<array{id:int,name:string,active:bool,pin:bool}> */
    public function persons(bool $onlyActive = false): array {
        $rows = $this->dao->rows("SELECT id, name, active, pin_hash FROM staff_person"
            . ($onlyActive ? " WHERE active = 1" : "") . " ORDER BY name");
        return array_map(fn($r) => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'active' => (bool) $r['active'],
            'pin' => ($r['pin_hash'] ?? '') !== '',
        ], $rows);
    }

    public function person(int $id): ?array {
        foreach ($this->persons() as $p) {
            if ($p['id'] === $id) {
                return $p;
            }
        }
        return null;
    }

    /** @throws StaffException */
    public function createPerson(string $name): int {
        $name = StaffRules::normalizeName($name) ?? throw new StaffException('Zadejte jméno (nejvýš 100 znaků).');
        if ($this->dao->row("SELECT 1 AS x FROM staff_person WHERE name = :n", ['n' => $name]) !== null) {
            throw new StaffException("Jméno „{$name}“ už v seznamu je.");
        }
        $this->dao->exec("INSERT INTO staff_person (name) VALUES (:n)", ['n' => $name]);
        return $this->dao->lastId();
    }

    /** @throws StaffException */
    public function renamePerson(int $id, string $name): void {
        $name = StaffRules::normalizeName($name) ?? throw new StaffException('Zadejte jméno (nejvýš 100 znaků).');
        if ($this->dao->row("SELECT 1 AS x FROM staff_person WHERE name = :n AND id <> :id", ['n' => $name, 'id' => $id]) !== null) {
            throw new StaffException("Jméno „{$name}“ už v seznamu je.");
        }
        $this->dao->exec("UPDATE staff_person SET name = :n WHERE id = :id", ['n' => $name, 'id' => $id]);
    }

    /** PIN 4 číslice; prázdný PIN = smazat (přihlášení PINem nepůjde). @throws StaffException */
    public function setPin(int $id, string $pin): void {
        if ($pin !== '' && !StaffRules::isValidPin($pin)) {
            throw new StaffException('PIN musí mít přesně 4 číslice.');
        }
        $this->dao->exec("UPDATE staff_person SET pin_hash = :h, pin_failures = 0, pin_locked_until = NULL WHERE id = :id",
            ['h' => $pin === '' ? null : password_hash($pin, PASSWORD_DEFAULT), 'id' => $id]);
    }

    public function setPersonActive(int $id, bool $active): void {
        $this->dao->exec("UPDATE staff_person SET active = :a WHERE id = :id", ['a' => $active ? 1 : 0, 'id' => $id]);
    }

    /**
     * Přihlášení PINem: ověří jméno + PIN a aktivní stanoviště. Vrací [person, station].
     *
     * @throws StaffException
     */
    public function verifyPin(int $personId, string $pin, string $stationLogin): array {
        $row = $this->dao->row("SELECT id, name, pin_hash, pin_failures, pin_locked_until, active FROM staff_person WHERE id = :id", ['id' => $personId]);
        $station = $this->station($stationLogin);
        if ($row === null || !(bool) $row['active'] || ($row['pin_hash'] ?? '') === '') {
            throw new StaffException('Pro toto jméno není nastavený PIN. Přihlaste se kartičkou stanoviště.');
        }
        if ($row['pin_locked_until'] !== null && new \DateTimeImmutable($row['pin_locked_until']) > $this->now()) {
            $seconds = (new \DateTimeImmutable($row['pin_locked_until']))->getTimestamp() - $this->now()->getTimestamp();
            throw new StaffException("Příliš mnoho chybných PINů. Zkuste to znovu za {$seconds} s.");
        }
        if (!password_verify($pin, (string) $row['pin_hash'])) {
            $failures = (int) $row['pin_failures'] + 1;
            $lock = StaffRules::lockSeconds($failures);
            $this->dao->exec("UPDATE staff_person SET pin_failures = :f, pin_locked_until = :u WHERE id = :id", [
                'f' => $failures,
                'u' => $lock > 0 ? $this->now()->modify("+{$lock} seconds")->format('Y-m-d H:i:s') : null,
                'id' => $personId,
            ]);
            throw new StaffException('Chybný PIN.');
        }
        if ($station === null || !$station['active']) {
            throw new StaffException('Vyberte platné stanoviště.');
        }
        $this->dao->exec("UPDATE staff_person SET pin_failures = 0, pin_locked_until = NULL WHERE id = :id", ['id' => $personId]);
        return [['id' => (int) $row['id'], 'name' => (string) $row['name']], $station];
    }
}
