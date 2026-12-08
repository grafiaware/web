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
use Events\Service\Lottery\LotteryDisplayService;
use Events\Service\Lottery\LotteryDrawService;
use Events\Service\Lottery\LotteryService;
use Pes\Container\Container;
use Test\AppRunner\AppRunner;
use Test\Integration\Event\Container\TestDbEventsContainerConfigurator;

/**
 * B1 (#234, krok 4): promítání losování – klíč (v DB jen hash), zneplatnění starého odkazu, stav pro obnovu.
 */
final class LotteryDisplayServiceTest extends AppRunner {

    private const PREFIX = 'LotteryDisplayServiceTest_';

    private static Container $c;
    private static DateTimeImmutable $now;
    private static string $login;

    public static function setUpBeforeClass(): void {
        self::bootstrapBeforeClass();
        self::$c = (new EventsModelContainerConfigurator())->configure(
            (new TestDbEventsContainerConfigurator())->configure(new Container()));
        self::cleanup();
        self::$login = self::PREFIX . uniqid();
        self::$c->get(LotteryDao::class)->exec("INSERT INTO login (login_name) VALUES (:n)", ['n' => self::$login]);
        self::$now = new DateTimeImmutable('2027-01-27 10:00:00', new \DateTimeZone('Europe/Prague'));
    }

    public static function tearDownAfterClass(): void {
        self::cleanup();
    }

    private static function cleanup(): void {
        $dao = self::$c->get(LotteryDao::class);
        $dao->exec("DELETE FROM lottery WHERE name LIKE :p", ['p' => self::PREFIX . '%']);
        $dao->exec("DELETE FROM login WHERE login_name LIKE :p", ['p' => self::PREFIX . '%']);
    }

    public function testKeyAndState(): void {
        $c = self::$c;
        $s = new LotteryService($c->get(LotteryDao::class), $c->get(LotteryRoundDao::class), $c->get(LotteryPrizeDao::class),
            $c->get(LotteryQuestionDao::class), $c->get(LotteryAnswerDao::class), $c->get(LotteryTicketDao::class),
            $c->get(VisitorCodeDao::class), $c->get(LotteryPresenceDao::class), $c->get(LotteryPresenceEventDao::class),
            $c->get(LotteryWinnerDao::class), LotteryConfig::fromArray([]), new CryptoRandomSource(), fn() => self::$now);
        $draws = new LotteryDrawService($s, $c->get(LotteryWinnerDao::class), new CryptoRandomSource());
        $display = new LotteryDisplayService($c->get(LotteryDao::class), $draws);

        $id = $s->saveLottery(null, ['name' => self::PREFIX . 'veletrh', 'status' => 'open']);
        $r11 = $s->saveRound($id, null, '2027-01-27T11:00', true);
        $s->savePrize($id, null, ['name' => 'Batoh', 'quantity' => 1, 'round_id_fk' => $r11]);
        $this->assertSame([], $s->join($id, self::$login, true, []));
        $this->assertNotNull($s->presenceAction($id, self::$login, LotteryService::EVENT_ISSUE, self::$now, 'test', true)['validUntil']);

        $this->assertNull($display->issueKey(999999999));
        $key = $display->issueKey($id);
        $this->assertMatchesRegularExpression('~^[A-Za-z0-9_-]{43}$~', $key);
        $row = $s->lottery($id);
        $this->assertSame(hash('sha256', $key), $row['display_key_hash'], 'v DB je jen hash');
        $this->assertSame($id, (int) $display->lotteryByKey($key)['id']);
        $this->assertNull($display->lotteryByKey('neplatny'));

        $empty = $display->state($row);
        $this->assertNull($empty['winner']);
        $this->assertSame(0, $empty['count']);

        self::$now = new DateTimeImmutable('2027-01-27 11:00:00', new \DateTimeZone('Europe/Prague'));
        $w = $draws->drawOne($r11, null, 'moderator');
        $this->assertNotNull($w, 'účastník s platným losem');
        $after = $display->state($row);
        $this->assertNotSame($empty['v'], $after['v']);
        $this->assertSame('Batoh', $after['winner']['prize']);
        $this->assertSame('11:00', $after['winner']['round']);
        $this->assertSame(1, $after['count']);

        // nedostavil se → propadne; náhradník není (jediný účastník) → stav se změní, výherce není
        $res = $draws->substitute((int) $w['id'], 'moderator');
        $this->assertTrue($res['forfeited']);
        $forfeited = $display->state($row);
        $this->assertNotSame($after['v'], $forfeited['v']);
        $this->assertNull($forfeited['winner']);

        // nový klíč zneplatní starý, zrušení zneplatní nový
        $key2 = $display->issueKey($id);
        $this->assertNull($display->lotteryByKey($key));
        $this->assertNotNull($display->lotteryByKey($key2));
        $this->assertTrue($display->hasKey($id));
        $display->revokeKey($id);
        $this->assertNull($display->lotteryByKey($key2));
        $this->assertFalse($display->hasKey($id));
    }
}
