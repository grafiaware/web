<?php
declare(strict_types=1);

namespace Test\Unit\Events\Lottery;

use Events\Service\Lottery\LotteryService;
use PHPUnit\Framework\TestCase;
use Test\Unit\Events\Lottery\Support\SqliteLotteryHarnessTrait;

/**
 * T1: LotteryService bez DB – administrace, zapojení, kód, přítomnost, stav.
 */
final class LotteryServiceTest extends TestCase
{
    use SqliteLotteryHarnessTrait;

    protected function setUp(): void
    {
        $this->initLotteryHarness();
    }

    public function testSaveLotteryRoundPrizeQuestionAndCopyRound(): void
    {
        $s = $this->lotteryService();
        $id = $s->saveLottery(null, ['name' => '  ', 'status' => 'open', 'description' => 'popis', 'rules_url' => ' https://x.test ']);
        $row = $s->lottery($id);
        $this->assertSame('Losování', $row['name']);
        $this->assertSame('open', $row['status']);
        $this->assertSame('https://x.test', $row['rules_url']);

        $s->saveLottery($id, ['name' => 'Veletrh', 'status' => 'weird', 'join_from' => '2027-01-01T00:00', 'join_until' => '2027-01-31 23:59']);
        $row = $s->lottery($id);
        $this->assertSame('Veletrh', $row['name']);
        $this->assertSame('draft', $row['status'], 'neplatný status → draft');
        $this->assertSame('2027-01-01 00:00:00', $row['join_from']);

        $r = $s->saveRound($id, null, '2027-01-27T11:00', true);
        $this->assertNotNull($r);
        $this->assertNull($s->saveRound($id, null, 'nesmysl', false));
        $s->saveRound($id, $r, '2027-01-27 11:30', false);
        $this->assertSame('2027-01-27 11:30:00', $s->round($r)['draw_at']);
        $this->assertSame(0, (int) $s->round($r)['substitute']);

        $p = $s->savePrize($id, null, ['name' => '', 'quantity' => 0, 'round_id_fk' => $r]);
        $this->assertSame('Cena', $s->prize($p)['name']);
        $this->assertSame(1, (int) $s->prize($p)['quantity']);
        $s->savePrize($id, $p, ['name' => 'Batoh', 'quantity' => 2, 'priority' => 5, 'round_id_fk' => $r]);
        $this->assertSame('Batoh', $s->prize($p)['name']);

        $q = $s->saveQuestion($id, null, ['text' => '', 'type' => 'multi', 'options' => "A\nB", 'required' => 1]);
        $this->assertSame('Otázka', $s->questions($id)[0]['text']);
        $this->assertSame('multi', $s->questions($id)[0]['type']);

        $login = 'visitor_a';
        $this->ensureLogin($login);
        $s->saveLottery($id, ['name' => 'Veletrh', 'status' => 'open']);
        $this->assertSame([], $s->join($id, $login, true, [$q => ['A']]));
        $s->saveQuestion($id, $q, ['text' => 'Odkud', 'type' => 'single', 'options' => 'X', 'required' => 0, 'position' => 3]);
        $updated = $s->questions($id)[0];
        $this->assertSame('Odkud', $updated['text']);
        $this->assertSame('multi', $updated['type'], 'po odpovědích typ nejde změnit');
        $this->assertSame(3, (int) $updated['position']);
        $this->assertFalse($s->removeQuestion($q));

        $copy = $s->copyRound($id, $r, '2027-01-27 14:00');
        $this->assertNotNull($copy);
        $copied = array_values(array_filter($s->prizes($id), fn ($x) => (int) $x['round_id_fk'] === $copy));
        $this->assertCount(1, $copied);
        $this->assertSame('Batoh', $copied[0]['name']);
        $this->assertNull($s->copyRound($id, $r, ''));
        $other = $s->saveLottery(null, ['name' => 'Jiné', 'status' => 'open']);
        $this->assertNull($s->copyRound($other, $r, '2027-01-27 15:00'));
    }

    public function testJoinConsentSurveyCodeAndTickets(): void
    {
        $s = $this->lotteryService();
        $id = $s->saveLottery(null, ['name' => 'L', 'status' => 'open']);
        $q = $s->saveQuestion($id, null, ['text' => 'Odkud', 'type' => 'single', 'options' => "Brno\nPraha", 'required' => 1]);
        $login = 'jan';
        $this->ensureLogin($login);

        $this->assertNotEmpty($s->join($id, $login, false, []));
        $this->assertFalse($s->isJoined($id, $login));
        $this->assertSame(['lottery' => 'Do tohoto losování se teď zapojit nelze.'], $s->join(999, $login, true, []));

        $bad = $s->join($id, $login, true, [$q => 'Ostrava']);
        $this->assertArrayHasKey(1, $bad);
        $this->assertSame([], $s->join($id, $login, true, [$q => 'Praha']));
        $this->assertTrue($s->isJoined($id, $login));
        $this->assertSame(1, $s->ticketCount($id, $login));
        $this->assertSame([$q => 'Praha'], $s->answers($id, $login));
        $this->assertSame([], $s->join($id, $login, true, [$q => 'Brno']), 'opakované zapojení jen změní odpověď');
        $this->assertSame([$q => 'Brno'], $s->answers($id, $login));

        $code = $s->codeFor($login);
        $this->assertSame($code, $s->codeFor($login));
        $this->assertSame($login, $s->loginByCode($code));
        $this->assertNull($s->loginByCode('XXXXXXXXXXXX'));

        $this->assertTrue($s->canJoin($s->lottery($id)));
        $s->saveLottery($id, ['name' => 'L', 'status' => 'closed']);
        $this->assertFalse($s->canJoin($s->lottery($id)));
        $this->assertSame([], $s->joinableLotteries());
    }

    public function testPresenceIssueRefreshAndVisitorStatus(): void
    {
        $s = $this->lotteryService();
        $login = 'eva';
        $this->ensureLogin($login);
        $this->setProfile($login, 'Eva', 'Nová', '777');
        $id = $s->saveLottery(null, ['name' => 'L', 'status' => 'open']);
        $s->saveRound($id, null, '2027-01-27T11:00', false);
        $s->saveRound($id, null, '2027-01-27T12:00', false);
        $this->assertSame([], $s->join($id, $login, true, []));

        $this->at('10:20');
        $notJoined = $s->presenceAction($id, 'cizi', LotteryService::EVENT_ISSUE, $this->now(), 'obsluha', true);
        $this->assertSame(LotteryService::P_NOT_JOINED, $notJoined['result']);

        $issued = $s->presenceAction($id, $login, 'vchod', $this->now(), 'obsluha', true, 'vchod');
        $this->assertSame(LotteryService::P_ISSUED, $issued['result']);
        $this->assertNotNull($issued['validUntil']);

        $info = $s->presenceAction($id, $login, 'infostanek', $this->now(), 'obsluha', false, 'infostanek');
        $this->assertSame(LotteryService::P_REFRESHED, $info['result']);

        $other = 'petr';
        $this->ensureLogin($other);
        $this->assertSame([], $s->join($id, $other, true, []));
        $blocked = $s->presenceAction($id, $other, 'infostanek', $this->now(), 'obsluha', false);
        $this->assertSame(LotteryService::P_NOT_VALID, $blocked['result']);

        $logged = $s->presenceAction($id, $login, 'neznama-akce', $this->now(), 'obsluha', false);
        $this->assertSame(LotteryService::P_LOGGED, $logged['result']);

        $status = $s->visitorStatus($id, $login);
        $this->assertTrue($status['joined']);
        $this->assertTrue($status['valid']);
        $this->assertSame('Eva Nová', $s->displayName($login));
        $this->assertSame('777', $s->phoneOf($login));
        $this->assertSame('bez_profilu', $s->displayName('bez_profilu'));

        $found = $s->searchVisitors($id, 'Eva');
        $this->assertNotEmpty($found);
        $this->assertSame($login, $found[0]['login']);
        $this->assertSame([], $s->searchVisitors($id, 'x'));
    }

    public function testRemoveRoundAndPrizeGuards(): void
    {
        $s = $this->lotteryService();
        $id = $s->saveLottery(null, ['name' => 'L', 'status' => 'open']);
        $r = $s->saveRound($id, null, '2027-01-27T11:00', false);
        $p = $s->savePrize($id, null, ['name' => 'Hrnek', 'quantity' => 1, 'round_id_fk' => $r]);
        $this->assertTrue($s->removePrize($p));
        $this->assertTrue($s->removeRound($r));
        $this->assertNull($s->round($r));
    }

    public function testJoinableAndOpenRespectWindow(): void
    {
        $s = $this->lotteryService();
        $open = $s->saveLottery(null, [
            'name' => 'Otevřené',
            'status' => 'open',
            'join_from' => '2027-01-27 08:00',
            'join_until' => '2027-01-27 18:00',
        ]);
        $s->saveLottery(null, ['name' => 'Draft', 'status' => 'draft']);
        $this->at('09:00');
        $this->assertCount(1, $s->joinableLotteries());
        $this->assertCount(1, $s->openLotteries());
        $this->assertTrue($s->canJoin($s->lottery($open)));

        $this->at('19:00');
        $this->assertSame([], $s->joinableLotteries());
        $this->assertFalse($s->canJoin($s->lottery($open)));
    }

    public function testRefreshAcrossOpenLotteries(): void
    {
        $s = $this->lotteryService();
        $login = 'multi';
        $this->ensureLogin($login);
        $a = $s->saveLottery(null, ['name' => 'A', 'status' => 'open']);
        $b = $s->saveLottery(null, ['name' => 'B', 'status' => 'open']);
        // jedno kolo → vydání v 10:00 platí do 11:00; refresh +60 min posune na 11:30
        $s->saveRound($a, null, '2027-01-27T11:00', false);
        $s->saveRound($b, null, '2027-01-27T11:00', false);
        $this->assertSame([], $s->join($a, $login, true, []));
        $this->assertSame([], $s->join($b, $login, true, []));
        $this->at('10:00');
        $s->presenceAction($a, $login, 'vchod', $this->now(), 'obsluha', true);
        $s->presenceAction($b, $login, 'vchod', $this->now(), 'obsluha', true);
        $this->assertSame('2027-01-27 11:00:00', $s->presence($a, $login)['valid_until']);
        $this->at('10:30');
        $s->refresh($login, 'infostanek', 'obsluha');
        $this->assertSame('2027-01-27 11:30:00', $s->presence($a, $login)['valid_until']);
        $this->assertSame('2027-01-27 11:30:00', $s->presence($b, $login)['valid_until']);
    }

    public function testGrantStandTicketsAddsOnceAndIgnoresRemoved(): void
    {
        $s = $this->lotteryService();
        $login = 'stand_v';
        $this->ensureLogin($login);
        $id = $s->saveLottery(null, ['name' => 'L', 'status' => 'open']);
        $this->assertSame([], $s->join($id, $login, true, []));
        $this->assertSame(1, $s->ticketCount($id, $login));
        $this->assertSame(0, $s->standTicketCount($id, $login));

        $this->assertSame(0, $s->grantStandTickets($id, $login, 0));
        $this->assertSame(2, $s->grantStandTickets($id, $login, 2));
        $this->assertSame(2, $s->standTicketCount($id, $login));
        $this->assertSame(3, $s->ticketCount($id, $login));
        $this->assertSame(0, $s->grantStandTickets($id, $login, 2), 'opakované přidání nic nepřidá');
        $this->assertSame(1, $s->grantStandTickets($id, $login, 3));
        $this->assertSame(3, $s->standTicketCount($id, $login));
        $this->assertSame(4, $s->ticketCount($id, $login));

        $this->lotteryPdo->prepare(
            'UPDATE lottery_ticket SET removed = :t WHERE lottery_id_fk = :l AND login_login_name_fk = :n AND reason = :r'
        )->execute(['t' => '2027-01-27 10:00:00', 'l' => $id, 'n' => $login, 'r' => LotteryService::REASON_STAND_PREFIX . '1']);
        $this->assertSame(2, $s->standTicketCount($id, $login), 'odebraný los se nepočítá');
        $this->assertSame(3, $s->ticketCount($id, $login));
        $this->assertSame(0, $s->grantStandTickets($id, $login, 3), 'odebraný los obsluha neobnoví');
        $this->assertSame(2, $s->standTicketCount($id, $login));
    }
}
