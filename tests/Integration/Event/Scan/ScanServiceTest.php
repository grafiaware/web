<?php
declare(strict_types=1);

namespace Test\Integration\Event\Scan;

use Access\Enum\RoleEnum;
use Access\Staff\StaffStationKind;
use Container\EventsModelContainerConfigurator;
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
use Events\Model\Dao\Scan\VisitorScanDao;
use Events\Service\Lottery\CryptoRandomSource;
use Events\Service\Lottery\LotteryConfig;
use Events\Service\Lottery\LotteryDrawService;
use Events\Service\Lottery\LotteryPaperService;
use Events\Service\Lottery\LotteryScanService;
use Events\Service\Lottery\LotteryService;
use Events\Service\Scan\ScanActor;
use Events\Service\Scan\ScanConfig;
use Events\Service\Scan\ScanService;
use Pes\Container\Container;
use Test\AppRunner\AppRunner;
use Test\Integration\Event\Container\TestDbEventsContainerConfigurator;

/**
 * B1 (#234): evidence skenů – vchod (los D1), opakovaný a zkušební sken, zástupce firmy, výdej výher, přehled.
 * Data testu mají prefix a po testu se smažou.
 */
final class ScanServiceTest extends AppRunner {

    private const PREFIX = 'ScanServiceTest_';

    private static Container $c;
    private static DateTimeImmutable $now;
    private static array $logins = [];

    public static function setUpBeforeClass(): void {
        self::bootstrapBeforeClass();
        self::$c = (new EventsModelContainerConfigurator())->configure(
            (new TestDbEventsContainerConfigurator())->configure(new Container()));
        self::cleanup();
        foreach (['a', 'b'] as $k) {
            $login = self::PREFIX . $k . uniqid();
            self::$logins[$k] = $login;
            self::$c->get(LotteryDao::class)->exec("INSERT INTO login (login_name) VALUES (:n)", ['n' => $login]);
        }
        self::at('09:00');
    }

    public static function tearDownAfterClass(): void {
        self::cleanup();
    }

    private static function cleanup(): void {
        $dao = self::$c->get(LotteryDao::class);
        $dao->exec("DELETE FROM visitor_scan WHERE station_name LIKE :p", ['p' => self::PREFIX . '%']);   // před lístky (FK)
        $dao->exec("DELETE FROM lottery WHERE name LIKE :p", ['p' => self::PREFIX . '%']);
        $dao->exec("DELETE FROM login WHERE login_name LIKE :p", ['p' => self::PREFIX . '%']);
    }

    private static function at(string $hm): void {
        self::$now = new DateTimeImmutable("2027-01-27 {$hm}:00", new \DateTimeZone('Europe/Prague'));
    }

    private function lotteries(): LotteryService {
        $c = self::$c;
        return new LotteryService($c->get(LotteryDao::class), $c->get(LotteryRoundDao::class), $c->get(LotteryPrizeDao::class),
            $c->get(LotteryQuestionDao::class), $c->get(LotteryAnswerDao::class), $c->get(LotteryTicketDao::class),
            $c->get(VisitorCodeDao::class), $c->get(LotteryPresenceDao::class), $c->get(LotteryPresenceEventDao::class),
            $c->get(LotteryWinnerDao::class), LotteryConfig::fromArray([]), new CryptoRandomSource(), fn() => self::$now);
    }

    private function actor(string $kind, string $role = RoleEnum::STAFF, ?int $companyId = null): ScanActor {
        $station = self::PREFIX . $kind;
        return new ScanActor($station, $role, $station, $station, $kind, $role === RoleEnum::STAFF ? 'Jana' : null, $companyId);
    }

    public function testScanFlow(): void {
        $s = $this->lotteries();
        $draws = new LotteryDrawService($s, self::$c->get(LotteryWinnerDao::class), new CryptoRandomSource());
        $paper = new LotteryPaperService($s, self::$c->get(LotteryPaperTicketDao::class), new CryptoRandomSource());
        $scans = new ScanService(self::$c->get(VisitorScanDao::class),
            ScanConfig::fromArray(['liveFrom' => '2027-01-27 07:00', 'repeatSeconds' => 120]),
            $s, new LotteryScanService($s, $paper), $draws, null, $paper);
        ['a' => $a, 'b' => $b] = self::$logins;

        $id = $s->saveLottery(null, ['name' => self::PREFIX . 'veletrh', 'status' => 'open']);
        $r11 = $s->saveRound($id, null, '2027-01-27T11:00', false);
        $s->savePrize($id, null, ['name' => 'Batoh', 'quantity' => 1, 'round_id_fk' => $r11]);
        $this->assertSame([], $s->join($id, $a, true, []));
        $codeA = $s->codeFor($a);
        $entrance = $this->actor(StaffStationKind::ENTRANCE);

        // zkouška obsluhy před veletrhem: zkušební sken, ostré losování se nedotkne
        self::at('06:30');
        $res = $scans->scan($codeA, null, $entrance);
        $this->assertTrue($res['ok']);
        $this->assertTrue($res['test']);
        $this->assertNull($s->presence($id, $a), 'zkušební sken nevydá los v ostrém losování');

        // ostrý sken u vchodu: záznam + los D1, obsluha vidí login
        self::at('10:00');
        $res = $scans->scan('https://example.test/events/v1/scan/' . $codeA, null, $entrance);
        $this->assertTrue($res['ok'], $res['message']);
        $this->assertFalse($res['test']);
        $this->assertFalse($res['repeated']);
        $this->assertSame($a, $res['login']);
        $this->assertStringContainsString(self::PREFIX . 'veletrh', $res['message']);
        $this->assertNotNull($s->presence($id, $a));

        // opakovaný sken do 2 minut – jen poznamenat
        self::at('10:01');
        $this->assertTrue($scans->scan($codeA, null, $entrance)['repeated']);

        // fronta skeneru pošle tentýž sken (stejný čas z telefonu) dvakrát – druhý se nezapíše
        $dao = self::$c->get(VisitorScanDao::class);
        $count = fn() => (int) $dao->row("SELECT COUNT(*) AS n FROM visitor_scan WHERE visitor_login = :v", ['v' => $a])['n'];
        $sentAt = (string) ((new DateTimeImmutable('2027-01-27 10:00:30', new \DateTimeZone('Europe/Prague')))->getTimestamp() * 1000);
        $before = $count();
        $first = $scans->scan($codeA, $sentAt, $entrance);
        $this->assertArrayNotHasKey('resent', $first);
        $again = $scans->scan($codeA, $sentAt, $entrance);
        $this->assertTrue($again['resent']);
        $this->assertSame($before + 1, $count(), 'opakované odeslání téhož skenu nezapíše nový řádek');

        // nepřipojený návštěvník: záznam bez zprávy o losování; neznámý a neplatný kód
        $res = $scans->scan($s->codeFor($b), null, $entrance);
        $this->assertTrue($res['ok']);
        $this->assertStringNotContainsString(self::PREFIX . 'veletrh', $res['message']);
        $this->assertSame('invalid_code', $scans->scan('nesmysl', null, $entrance)['result']);

        // zástupce firmy vidí jen „Návštěvník zaznamenán.“
        $res = $scans->scan($codeA, null, $this->actor(StaffStationKind::STAND, RoleEnum::REPRESENTATIVE));
        $this->assertSame('Návštěvník zaznamenán.', $res['message']);
        $this->assertSame('', $res['name']);
        $this->assertArrayNotHasKey('login', $res);

        // poradna: jen evidence, bez detailu
        $res = $scans->scan($codeA, null, $this->actor(StaffStationKind::ADVICE));
        $this->assertArrayNotHasKey('login', $res);

        // losování 11:00 – vyhrává a; výdej výher ukáže nepřevzatou výhru a zapíše převzetí
        self::at('11:00');
        $w = $draws->drawOne($r11, null, 'moderator');
        $this->assertNotNull($w);
        $this->assertSame($a, $w['login_login_name_fk']);
        $desk = $this->actor(StaffStationKind::PRIZE_DESK);
        self::at('11:10');
        $res = $scans->scan($codeA, null, $desk);
        $this->assertCount(1, $res['prizes']);
        $this->assertSame('Batoh', $res['prizes'][0]['prize']);
        $this->assertFalse($scans->claimPrize((int) $w['id'], $entrance), 'předat jde jen na výdeji');
        $this->assertTrue($scans->claimPrize((int) $w['id'], $desk));
        self::at('11:20');
        $this->assertSame([], $scans->scan($codeA, null, $desk)['prizes']);

        // útržek papírového lístku = vstupenka návštěvníka bez telefonu (jen v den veletrhu, jen ve svém losování)
        $set = $paper->createSet($id, 1);
        $ticket = $paper->tickets($id, $set['from'], $set['to'])[0];
        $label = LotteryPaperService::label((int) $ticket['number']);
        self::at('11:30');
        $res = $scans->scan('https://example.test/events/v1/scan/' . LotteryPaperService::scanCode($ticket['code']), null, $entrance);
        $this->assertTrue($res['ok'], $res['message']);
        $this->assertSame($label, $res['name']);
        $this->assertArrayNotHasKey('login', $res, 'nepřiřazený lístek nemá login');
        $this->assertStringContainsString(self::PREFIX . 'veletrh', $res['message']);
        $this->assertNotNull($s->paperPresence($id, (int) $ticket['id']), 'útržek u vchodu vydá los');
        self::at('11:31');
        $this->assertTrue($scans->scan(LotteryPaperService::scanCode($ticket['code']), null, $entrance)['repeated']);
        $res = $scans->scan((string) (int) $ticket['number'], null, $this->actor(StaffStationKind::INFO_DESK));
        if ($res['ok']) {   // stejné číslo může mít lístek jiného otevřeného losování v testovací DB
            $this->assertSame($label, $res['name']);
        } else {
            $this->assertStringContainsString('více losováních', $res['message']);
        }
        $res = $scans->scan(LotteryPaperService::scanCode($ticket['code']), null, $desk);
        $this->assertSame([], $res['prizes']);
        self::$now = new DateTimeImmutable('2027-01-28 09:00:00', new \DateTimeZone('Europe/Prague'));
        $this->assertSame('paper_expired', $scans->scan(LotteryPaperService::scanCode($ticket['code']), null, $entrance)['result']);
        self::at('11:40');

        // ruční záznam podle loginu (bez telefonu)
        $this->assertTrue($scans->manual($b, $this->actor(StaffStationKind::INFO_DESK))['ok']);
        $this->assertFalse($scans->manual('', $entrance)['ok']);

        // přehled: ostré a zkušební odděleně
        $mine = fn(array $rows) => array_values(array_filter($rows, fn($r) => str_starts_with((string) $r['station_name'], self::PREFIX)));
        $live = $mine($scans->overview(false)['byStation']);
        $entranceRow = array_values(array_filter($live, fn($r) => $r['station_kind'] === StaffStationKind::ENTRANCE))[0];
        // ostré skeny u vchodu: a 10:00, a 10:01, a 10:00:30 (první odeslání z fronty), b, útržek, útržek znovu
        $this->assertSame(6, (int) $entranceRow['scans']);
        $this->assertSame(3, (int) $entranceRow['visitors'], 'a, b a útržek');
        $this->assertSame(1, (int) $entranceRow['papers']);
        // 10:01, první odeslání z fronty v 10:00:30 (do 120 s) a opakovaný útržek
        $this->assertSame(3, (int) $entranceRow['repeats']);
        $this->assertCount(1, $mine($scans->overview(true)['byStation']));
        $this->assertNotEmpty($mine($scans->exportRows(false)));
        $this->assertGreaterThanOrEqual(1, $scans->deleteTestScans());
        $this->assertCount(0, $mine($scans->overview(true)['byStation']));
    }
}
