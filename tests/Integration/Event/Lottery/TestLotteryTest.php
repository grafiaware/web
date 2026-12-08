<?php
declare(strict_types=1);

namespace Test\Integration\Event\Lottery;

use Container\EventsModelContainerConfigurator;
use DateTimeImmutable;
use Events\Model\Dao\Lottery\LotteryAnswerDao;
use Events\Model\Dao\Lottery\LotteryDao;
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
use Events\Model\Dao\Lottery\LotteryPaperTicketDao;
use Events\Model\Dao\Scan\VisitorScanDao;
use Events\Service\Scan\ScanActor;
use Events\Service\Scan\ScanConfig;
use Events\Service\Scan\ScanService;
use Access\Enum\RoleEnum;
use Access\Staff\StaffStationKind;
use Events\Service\Lottery\LotteryService;
use Pes\Container\Container;
use Test\AppRunner\AppRunner;
use Test\Integration\Event\Container\TestDbEventsContainerConfigurator;

/**
 * B1 (#234, krok 5): zkušební losování – testeři, zkušební skeny jen ve zkušebním losování, nelze se zapojit samostatně,
 * smazání po zkoušce.
 */
final class TestLotteryTest extends AppRunner {

    private const PREFIX = 'TestLotteryTest_';

    private static Container $c;
    private static DateTimeImmutable $now;
    private static array $logins = [];

    public static function setUpBeforeClass(): void {
        self::bootstrapBeforeClass();
        self::$c = (new EventsModelContainerConfigurator())->configure(
            (new TestDbEventsContainerConfigurator())->configure(new Container()));
        self::cleanup();
        foreach (['tester', 'visitor'] as $k) {
            self::$logins[$k] = self::PREFIX . $k . uniqid();
            self::$c->get(LotteryDao::class)->exec("INSERT INTO login (login_name) VALUES (:n)", ['n' => self::$logins[$k]]);
        }
        self::$now = new DateTimeImmutable('2027-01-20 10:00:00', new \DateTimeZone('Europe/Prague'));
    }

    public static function tearDownAfterClass(): void {
        self::cleanup();
    }

    private static function cleanup(): void {
        $dao = self::$c->get(LotteryDao::class);
        $dao->exec("DELETE FROM visitor_scan WHERE station_name LIKE :p", ['p' => self::PREFIX . '%']);
        $dao->exec("DELETE FROM lottery WHERE name LIKE :p", ['p' => self::PREFIX . '%']);
        $dao->exec("DELETE FROM login WHERE login_name LIKE :p", ['p' => self::PREFIX . '%']);
    }

    public function testTestLottery(): void {
        $c = self::$c;
        $s = new LotteryService($c->get(LotteryDao::class), $c->get(LotteryRoundDao::class), $c->get(LotteryPrizeDao::class),
            $c->get(LotteryQuestionDao::class), $c->get(LotteryAnswerDao::class), $c->get(LotteryTicketDao::class),
            $c->get(VisitorCodeDao::class), $c->get(LotteryPresenceDao::class), $c->get(LotteryPresenceEventDao::class),
            $c->get(LotteryWinnerDao::class), LotteryConfig::fromArray([]), new CryptoRandomSource(), fn() => self::$now);
        $draws = new LotteryDrawService($s, $c->get(LotteryWinnerDao::class), new CryptoRandomSource());
        $paper = new LotteryPaperService($s, $c->get(LotteryPaperTicketDao::class), new CryptoRandomSource());
        $scans = new ScanService($c->get(VisitorScanDao::class), ScanConfig::fromArray(['liveFrom' => '2027-01-27 07:00']),
            $s, new LotteryScanService($s, $paper), $draws, null, $paper);
        ['tester' => $tester, 'visitor' => $visitor] = self::$logins;

        $testId = $s->saveLottery(null, ['name' => self::PREFIX . 'zkouska', 'status' => 'open', 'test' => '1']);
        $liveId = $s->saveLottery(null, ['name' => self::PREFIX . 'ostre', 'status' => 'open']);
        $this->assertTrue(LotteryService::isTestLottery($s->lottery($testId)));
        $this->assertFalse(LotteryService::isTestLottery($s->lottery($liveId)));
        $s->saveLottery($testId, ['name' => self::PREFIX . 'zkouska', 'status' => 'open']);
        $this->assertTrue(LotteryService::isTestLottery($s->lottery($testId)), 'příznak se úpravou nezmění');

        // návštěvník se sám nezapojí, tester ano (zapojí ho administrátor), neznámé jméno se ohlásí
        $this->assertArrayHasKey('lottery', $s->join($testId, $visitor, true, []));
        $res = $s->addTesters($testId, [$tester, ' ', 'neexistuje_' . uniqid()]);
        $this->assertSame([$tester], $res['added']);
        $this->assertCount(1, $res['missing']);
        $this->assertTrue($s->isJoined($testId, $tester));
        $this->assertSame([], $s->join($testId, $tester, true, []), 'tester smí upravit anketu');
        $this->assertSame(['added' => [], 'missing' => []], $s->addTesters($liveId, [$visitor]), 'do ostrého ne');
        $this->assertSame([], $s->join($liveId, $tester, true, []));

        // zkušební sken (před 27. 1. 7:00) vydá los jen ve zkušebním losování
        $actor = new ScanActor(self::PREFIX . 'vchod', RoleEnum::STAFF, self::PREFIX . 'vchod', self::PREFIX . 'vchod', StaffStationKind::ENTRANCE);
        $res = $scans->scan($s->codeFor($tester), null, $actor);
        $this->assertTrue($res['test']);
        $this->assertNotNull($s->presence($testId, $tester));
        $this->assertNull($s->presence($liveId, $tester));

        // smazání: ostré nejde, zkušební se vším
        $this->assertFalse($s->deleteTestLottery($liveId));
        $this->assertTrue($s->deleteTestLottery($testId));
        $this->assertNull($s->lottery($testId));
        $this->assertNotNull($s->lottery($liveId));
    }
}
