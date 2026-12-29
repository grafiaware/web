<?php
declare(strict_types=1);

namespace Test\Unit\Events\Lottery;

use DateTimeImmutable;
use Events\Service\Lottery\LotteryPaperService;
use Events\Service\Lottery\LotteryScanService;
use PHPUnit\Framework\TestCase;
use Test\Unit\Events\Lottery\Support\SqliteLotteryHarnessTrait;

/**
 * T1: LotteryScanService – stanoviště, QR návštěvníka, papírový lístek, offline fronta.
 */
final class LotteryScanServiceTest extends TestCase
{
    use SqliteLotteryHarnessTrait;

    protected function setUp(): void
    {
        $this->initLotteryHarness();
    }

    public function testScanVisitorHappyPathAndErrors(): void
    {
        $s = $this->lotteryService();
        $scan = $this->lotteryScan($s);
        $joined = 'scan_ok';
        $notJoined = 'scan_no';
        $this->ensureLogin($joined);
        $this->ensureLogin($notJoined);
        $this->setProfile($joined, 'Anna', 'Testová');

        $id = $s->saveLottery(null, ['name' => 'L', 'status' => 'open']);
        $s->saveRound($id, null, '2027-01-27T11:00', false);
        $this->assertSame([], $s->join($id, $joined, true, []));
        $code = $s->codeFor($joined);
        $s->codeFor($notJoined);

        $this->assertSame(LotteryScanService::R_UNKNOWN_STATION, $scan->scan($id, $code, 'neznam', null, 'obsluha')['result']);

        $s->saveLottery($id, ['name' => 'L', 'status' => 'closed']);
        $this->assertSame(LotteryScanService::R_LOTTERY_CLOSED, $scan->scan($id, $code, 'vchod', null, 'obsluha')['result']);
        $s->saveLottery($id, ['name' => 'L', 'status' => 'open']);

        $this->assertSame(LotteryScanService::R_INVALID_CODE, $scan->scan($id, 'nesmysl', 'vchod', null, 'obsluha')['result']);
        $this->assertSame(LotteryScanService::R_UNKNOWN_CODE, $scan->scan($id, str_repeat('2', 12), 'vchod', null, 'obsluha')['result']);
        $this->assertSame(LotteryScanService::R_NOT_JOINED, $scan->scan($id, $s->codeFor($notJoined), 'vchod', null, 'obsluha')['result']);
        $this->assertSame(LotteryScanService::R_NOT_VALID, $scan->scan($id, $code, 'infostanek', null, 'obsluha')['result']);

        $this->at('10:20');
        $res = $scan->scan($id, 'https://example.test/events/v1/scan/' . $code, 'vchod', null, 'obsluha');
        $this->assertTrue($res['ok']);
        $this->assertSame(LotteryScanService::R_ISSUED, $res['result']);
        $this->assertStringContainsString('11:00', $res['message']);
        $this->assertSame('Anna Testová', $res['name']);
        $this->assertSame(LotteryScanService::R_REFRESHED, $scan->scan($id, $code, 'infostanek', null, 'obsluha')['result']);

        $this->assertSame([], $s->join($id, $notJoined, true, []));
        $this->at('10:50');
        $offline = (new DateTimeImmutable('2027-01-27 10:25:00', new \DateTimeZone('Europe/Prague')))->format(DATE_ATOM);
        $offlineRes = $scan->scan($id, $s->codeFor($notJoined), 'vchod', $offline, 'obsluha');
        $this->assertSame(LotteryScanService::R_ISSUED, $offlineRes['result']);
        $this->assertSame('2027-01-27 10:25:00', $s->presence($id, $notJoined)['issued']);

        $tooOld = (new DateTimeImmutable('2027-01-27 01:00:00', new \DateTimeZone('Europe/Prague')))->format(DATE_ATOM);
        $this->assertSame(LotteryScanService::R_TOO_OLD, $scan->scan($id, $code, 'vchod', $tooOld, 'obsluha')['result']);
    }

    /** D2: infostánek ukáže losy do hry stánků jen se zapnutou hrou. */
    public function testRefreshMessageShowsGameTicketsOnlyWithGame(): void
    {
        $s = $this->lotteryService();
        $scan = $this->lotteryScan($s);
        $login = 'game_msg';
        $this->ensureLogin($login);
        $id = $s->saveLottery(null, ['name' => 'L', 'status' => 'open']);
        $s->saveRound($id, null, '2027-01-27T11:00', false);
        $this->assertSame([], $s->join($id, $login, true, []));
        $this->at('10:20');
        $scan->manual($id, $login, true, 'obsluha');
        $s->grantStandTickets($id, $login, 2);
        $this->assertStringNotContainsString('Hra stánků', $scan->manual($id, $login, false, 'obsluha')['message']);
        $s->setGameEnabled(true);
        $this->assertStringContainsString('Hra stánků – losy do hry: 2.', $scan->manual($id, $login, false, 'obsluha')['message']);
    }

    public function testManualAndPaperScan(): void
    {
        $s = $this->lotteryService();
        $papers = $this->lotteryPapers($s);
        $scan = $this->lotteryScan($s, $papers);
        $login = 'manual_u';
        $this->ensureLogin($login);
        $id = $s->saveLottery(null, ['name' => 'L', 'status' => 'open']);
        $other = $s->saveLottery(null, ['name' => 'Jiné', 'status' => 'open']);
        $s->saveRound($id, null, '2027-01-27T11:00', false);
        $this->assertSame([], $s->join($id, $login, true, []));

        $this->at('10:20');
        $this->assertSame(LotteryScanService::R_ISSUED, $scan->manual($id, $login, true, 'obsluha')['result']);
        $this->assertSame(LotteryScanService::R_REFRESHED, $scan->manual($id, $login, false, 'obsluha')['result']);

        $this->assertSame(['from' => 1, 'to' => 2], $papers->createSet($id, 2));
        $papers->createSet($other, 1);
        $tickets = $papers->tickets($id);
        $foreign = $papers->tickets($other)[0];

        $qr = 'https://example.test/events/v1/scan/' . LotteryPaperService::scanCode($tickets[0]['code']);
        $res = $scan->scan($id, $qr, 'vchod', null, 'obsluha');
        $this->assertSame(LotteryScanService::R_ISSUED, $res['result'], $res['message']);
        $this->assertSame('Lístek č. 0001', $res['name']);
        $this->assertSame(LotteryScanService::R_ISSUED, $scan->scan($id, '0002', 'vchod', null, 'obsluha')['result']);
        $this->assertSame(LotteryScanService::R_REFRESHED, $scan->scan($id, '2', 'vchod', null, 'obsluha')['result']);
        $this->assertSame(LotteryScanService::R_REFRESHED, $scan->scan($id, '2', 'infostanek', null, 'obsluha')['result']);
        $this->assertSame(LotteryScanService::R_UNKNOWN_CODE, $scan->scan($id, '0099', 'vchod', null, 'obsluha')['result']);
        $this->assertSame(LotteryScanService::R_UNKNOWN_CODE, $scan->scan($id, 'L' . str_repeat('2', 12), 'vchod', null, 'obsluha')['result']);
        $this->assertSame(
            LotteryScanService::R_OTHER_LOTTERY,
            $scan->scan($id, LotteryPaperService::scanCode($foreign['code']), 'vchod', null, 'obsluha')['result']
        );
    }
}
