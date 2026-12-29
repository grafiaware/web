<?php
declare(strict_types=1);

namespace Test\Unit\Events\Lottery\Support;

use DateTimeImmutable;
use Events\Model\Dao\Lottery\LotteryAnswerDao;
use Events\Model\Dao\Lottery\LotteryDao;
use Events\Model\Dao\Lottery\LotteryPaperTicketDao;
use Events\Model\Dao\Lottery\LotteryPresenceDao;
use Events\Model\Dao\Lottery\LotteryPresenceEventDao;
use Events\Model\Dao\Lottery\LotteryPrizeDao;
use Events\Model\Dao\Lottery\LotteryQuestionDao;
use Events\Model\Dao\Lottery\LotteryRoundDao;
use Events\Model\Dao\Lottery\LotteryTicketDao;
use Events\Model\Dao\Lottery\LotteryWinnerDao;
use Events\Model\Dao\Lottery\VisitorCodeDao;
use Events\Service\Lottery\CryptoRandomSource;
use Events\Service\Lottery\LotteryConfig;
use Events\Service\Lottery\LotteryDrawService;
use Events\Service\Lottery\LotteryPaperService;
use Events\Service\Lottery\LotteryScanService;
use Events\Service\Lottery\LotteryService;
use Events\Service\Lottery\RandomSourceInterface;
use PDO;

/**
 * T1: SQLite :memory: jako náhrada Lottery* Dao (metody LotteryQueryTrait) pro unit testy bez MySQL.
 * Trait kvůli createStub() (protected na TestCase). FOR UPDATE se odřízne.
 */
trait SqliteLotteryHarnessTrait
{
    private PDO $lotteryPdo;
    private DateTimeImmutable $lotteryNow;
    private LotteryConfig $lotteryConfig;
    private RandomSourceInterface $lotteryRandom;

    private function initLotteryHarness(
        ?LotteryConfig $config = null,
        ?RandomSourceInterface $random = null,
        string $now = '2027-01-27 09:00:00',
    ): void {
        $this->lotteryConfig = $config ?? LotteryConfig::fromArray([]);
        $this->lotteryRandom = $random ?? new CryptoRandomSource();
        $this->lotteryNow = new DateTimeImmutable($now, new \DateTimeZone($this->lotteryConfig->timezone));
        $this->lotteryPdo = new PDO('sqlite::memory:');
        $this->lotteryPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->lotteryPdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->createLotterySchema();
    }

    private function at(string $hm): void
    {
        $this->lotteryNow = new DateTimeImmutable(
            "2027-01-27 {$hm}:00",
            new \DateTimeZone($this->lotteryConfig->timezone)
        );
    }

    private function now(): DateTimeImmutable
    {
        return $this->lotteryNow;
    }

    private function ensureLogin(string $login): void
    {
        $stmt = $this->lotteryPdo->prepare('INSERT OR IGNORE INTO login (login_name) VALUES (:n)');
        $stmt->execute(['n' => $login]);
    }

    private function setProfile(string $login, string $name, string $surname, string $phone = ''): void
    {
        $this->ensureLogin($login);
        $this->lotteryPdo->prepare(
            'INSERT INTO visitor_profile (login_login_name, name, surname, phone) VALUES (:n, :a, :b, :p)
             ON CONFLICT(login_login_name) DO UPDATE SET name = excluded.name, surname = excluded.surname, phone = excluded.phone'
        )->execute(['n' => $login, 'a' => $name, 'b' => $surname, 'p' => $phone]);
    }

    private function lotteryService(): LotteryService
    {
        return (new LotteryService(
            $this->lotteryDao(LotteryDao::class),
            $this->lotteryDao(LotteryRoundDao::class),
            $this->lotteryDao(LotteryPrizeDao::class),
            $this->lotteryDao(LotteryQuestionDao::class),
            $this->lotteryDao(LotteryAnswerDao::class),
            $this->lotteryDao(LotteryTicketDao::class),
            $this->lotteryDao(VisitorCodeDao::class),
            $this->lotteryDao(LotteryPresenceDao::class),
            $this->lotteryDao(LotteryPresenceEventDao::class),
            $this->lotteryDao(LotteryWinnerDao::class),
            $this->lotteryConfig,
            $this->lotteryRandom,
            fn () => $this->lotteryNow,
        ))->setGameEnabled(false);   // D2: hra stánků v testech výslovně (setGameEnabled(true))
    }

    private function lotteryDraw(?LotteryService $service = null): LotteryDrawService
    {
        return new LotteryDrawService(
            $service ?? $this->lotteryService(),
            $this->lotteryDao(LotteryWinnerDao::class),
            $this->lotteryRandom
        );
    }

    private function lotteryPapers(?LotteryService $service = null): LotteryPaperService
    {
        return new LotteryPaperService(
            $service ?? $this->lotteryService(),
            $this->lotteryDao(LotteryPaperTicketDao::class),
            $this->lotteryRandom
        );
    }

    private function lotteryScan(?LotteryService $service = null, ?LotteryPaperService $papers = null): LotteryScanService
    {
        $s = $service ?? $this->lotteryService();
        return new LotteryScanService($s, $papers ?? $this->lotteryPapers($s));
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private function lotteryDao(string $class): object
    {
        $dao = $this->createStub($class);
        $dao->method('rows')->willReturnCallback(fn (string $sql, array $params = []) => $this->lotteryRows($sql, $params));
        $dao->method('row')->willReturnCallback(fn (string $sql, array $params = []) => $this->lotteryRow($sql, $params));
        $dao->method('exec')->willReturnCallback(fn (string $sql, array $params = []) => $this->lotteryExec($sql, $params));
        $dao->method('transaction')->willReturnCallback(fn (callable $work) => $this->lotteryTransaction($work));
        $dao->method('lastId')->willReturnCallback(fn () => (int) $this->lotteryPdo->lastInsertId());
        return $dao;
    }

    private function lotteryRows(string $sql, array $params): array
    {
        return $this->lotteryStatement($sql, $params)->fetchAll();
    }

    private function lotteryRow(string $sql, array $params): ?array
    {
        $row = $this->lotteryStatement($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    private function lotteryExec(string $sql, array $params): int
    {
        return $this->lotteryStatement($sql, $params)->rowCount();
    }

    private function lotteryTransaction(callable $work): mixed
    {
        if ($this->lotteryPdo->inTransaction()) {
            return $work();
        }
        $this->lotteryPdo->beginTransaction();
        try {
            $ret = $work();
            $this->lotteryPdo->commit();
            return $ret;
        } catch (\Throwable $e) {
            $this->lotteryPdo->rollBack();
            throw $e;
        }
    }

    private function lotteryStatement(string $sql, array $params): \PDOStatement
    {
        $sql = preg_replace('/\s+FOR UPDATE\b/i', '', $sql) ?? $sql;
        // B3/D2: produkční grantStandTickets používá INSERT IGNORE (MySQL/MariaDB); SQLite má INSERT OR IGNORE.
        $sql = preg_replace('/\bINSERT IGNORE\b/i', 'INSERT OR IGNORE', $sql) ?? $sql;
        // PDO SQLite: pojmenované parametry přes bindValue kolidují se jmény sloupců
        // (např. :name → chyba „no column named test“). Použij execute s polem :name => value.
        $bound = [];
        foreach ($params as $name => $value) {
            $bound[':' . ltrim((string) $name, ':')] = $value;
        }
        $stmt = $this->lotteryPdo->prepare($sql);
        $stmt->execute($bound);
        return $stmt;
    }

    private function createLotterySchema(): void
    {
        $this->lotteryPdo->exec(<<<'SQL'
CREATE TABLE login (
  login_name TEXT PRIMARY KEY
);
CREATE TABLE visitor_profile (
  login_login_name TEXT PRIMARY KEY,
  name TEXT NULL,
  surname TEXT NULL,
  phone TEXT NULL
);
CREATE TABLE lottery (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  description TEXT NULL,
  online INTEGER NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'draft',
  join_from TEXT NULL,
  join_until TEXT NULL,
  rules_url TEXT NULL,
  pickup_from TEXT NULL,
  pickup_until TEXT NULL,
  created TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  test INTEGER NOT NULL DEFAULT 0,
  display_key_hash TEXT NULL
);
CREATE TABLE lottery_round (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  lottery_id_fk INTEGER NOT NULL,
  draw_at TEXT NOT NULL,
  kind TEXT NOT NULL DEFAULT 'navstevnici',
  substitute INTEGER NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'planned',
  drawn TEXT NULL,
  drawn_by TEXT NULL
);
CREATE TABLE lottery_prize (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  lottery_id_fk INTEGER NOT NULL,
  round_id_fk INTEGER NULL,
  name TEXT NOT NULL,
  quantity INTEGER NOT NULL DEFAULT 1,
  company_id_fk INTEGER NULL,
  priority INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE lottery_question (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  lottery_id_fk INTEGER NOT NULL,
  position INTEGER NOT NULL DEFAULT 0,
  text TEXT NOT NULL,
  type TEXT NOT NULL DEFAULT 'single',
  options TEXT NULL,
  required INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE lottery_answer (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  question_id_fk INTEGER NOT NULL,
  login_login_name_fk TEXT NOT NULL,
  answer TEXT NULL,
  created TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (question_id_fk, login_login_name_fk)
);
CREATE TABLE lottery_ticket (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  lottery_id_fk INTEGER NOT NULL,
  login_login_name_fk TEXT NOT NULL,
  reason TEXT NOT NULL,
  created TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  removed TEXT NULL,
  removed_by TEXT NULL,
  UNIQUE (lottery_id_fk, login_login_name_fk, reason)
);
CREATE TABLE visitor_code (
  login_login_name_fk TEXT PRIMARY KEY,
  code TEXT NOT NULL UNIQUE,
  created TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE lottery_paper_ticket (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  lottery_id_fk INTEGER NOT NULL,
  number INTEGER NOT NULL,
  code TEXT NOT NULL UNIQUE,
  created TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  login_login_name_fk TEXT NULL,
  UNIQUE (lottery_id_fk, number)
);
CREATE TABLE lottery_presence (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  lottery_id_fk INTEGER NOT NULL,
  login_login_name_fk TEXT NULL,
  paper_ticket_id_fk INTEGER NULL,
  issued TEXT NOT NULL,
  issued_by TEXT NULL,
  eligible_from TEXT NOT NULL,
  valid_until TEXT NULL,
  UNIQUE (lottery_id_fk, login_login_name_fk),
  UNIQUE (paper_ticket_id_fk)
);
CREATE TABLE lottery_presence_event (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  presence_id_fk INTEGER NOT NULL,
  event TEXT NOT NULL,
  station TEXT NULL,
  scanned TEXT NULL,
  created TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by TEXT NULL,
  valid_until TEXT NULL
);
CREATE TABLE lottery_winner (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  lottery_id_fk INTEGER NOT NULL,
  round_id_fk INTEGER NULL,
  prize_id_fk INTEGER NOT NULL,
  login_login_name_fk TEXT NULL,
  paper_ticket_id_fk INTEGER NULL,
  replaces_id_fk INTEGER NULL,
  drawn TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  drawn_by TEXT NULL,
  status TEXT NOT NULL DEFAULT 'drawn',
  claimed TEXT NULL,
  claimed_by TEXT NULL,
  forfeited TEXT NULL,
  forfeited_by TEXT NULL,
  notified TEXT NULL,
  pickup_until TEXT NULL
);
SQL);
    }
}
