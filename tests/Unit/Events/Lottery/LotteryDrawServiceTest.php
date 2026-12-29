<?php
declare(strict_types=1);

namespace Test\Unit\Events\Lottery;

use Events\Service\Lottery\LotteryService;
use Events\Service\Lottery\Participant;
use PHPUnit\Framework\TestCase;
use Test\Unit\Events\Lottery\Support\SqliteLotteryHarnessTrait;

/**
 * T1: LotteryDrawService – účastníci, ceny, losování, náhradník, převzetí.
 */
final class LotteryDrawServiceTest extends TestCase
{
    use SqliteLotteryHarnessTrait;

    protected function setUp(): void
    {
        $this->initLotteryHarness();
    }

    public function testAvailablePrizesPreferRoundThenUnassigned(): void
    {
        $s = $this->lotteryService();
        $id = $s->saveLottery(null, ['name' => 'L', 'status' => 'open']);
        $r1 = $s->saveRound($id, null, '2027-01-27T11:00', false);
        $r2 = $s->saveRound($id, null, '2027-01-27T12:00', false);
        $s->savePrize($id, null, ['name' => 'Volná', 'quantity' => 1, 'priority' => 1, 'round_id_fk' => 0]);
        $s->savePrize($id, null, ['name' => 'Kolo1', 'quantity' => 2, 'priority' => 0, 'round_id_fk' => $r1]);
        $s->savePrize($id, null, ['name' => 'Kolo2', 'quantity' => 1, 'round_id_fk' => $r2]);

        $draw = $this->lotteryDraw($s);
        $avail = $draw->availablePrizes($s->round($r1));
        $this->assertSame(['Kolo1', 'Volná'], array_column($avail, 'name'));
        $this->assertTrue($avail[0]['assigned']);
        $this->assertFalse($avail[1]['assigned']);
        $this->assertSame(2, $avail[0]['remaining']);
    }

    public function testDrawClaimSubstituteAndExcludeWinners(): void
    {
        $s = $this->lotteryService();
        $a = 'draw_a';
        $b = 'draw_b';
        $c = 'draw_c';
        foreach ([$a, $b, $c] as $login) {
            $this->ensureLogin($login);
            $this->setProfile($login, strtoupper($login), 'Test');
        }
        $id = $s->saveLottery(null, ['name' => 'L', 'status' => 'open']);
        $r11 = $s->saveRound($id, null, '2027-01-27T11:00', false);
        $r12 = $s->saveRound($id, null, '2027-01-27T12:00', true);
        $s->savePrize($id, null, ['name' => 'Batoh', 'quantity' => 1, 'round_id_fk' => $r11]);
        $special = $s->savePrize($id, null, ['name' => 'Zvláštní', 'quantity' => 1, 'round_id_fk' => $r12]);
        foreach ([$a, $b, $c] as $login) {
            $this->assertSame([], $s->join($id, $login, true, []));
        }

        $this->at('10:20');
        foreach ([$a, $b] as $login) {
            $s->presenceAction($id, $login, 'vchod', $this->now(), 'obsluha', true);
        }
        $this->at('10:50');
        $s->presenceAction($id, $c, 'vchod', $this->now(), 'obsluha', true);

        $this->at('11:00');
        $draw = $this->lotteryDraw($s);
        $round11 = $s->round($r11);
        $this->assertEqualsCanonicalizing(
            [Participant::visitor($a), Participant::visitor($b)],
            array_keys($draw->participants($round11))
        );
        $w = $draw->drawOne($r11, null, 'obsluha');
        $this->assertNotNull($w);
        $this->assertContains($w['login_login_name_fk'], [$a, $b]);
        $this->assertNull($draw->drawOne($r11, null, 'obsluha'));
        $this->assertFalse($draw->substitute((int) $w['id'], 'obsluha')['forfeited']);
        $this->assertTrue($draw->claim((int) $w['id'], false, 'obsluha'));
        $this->assertFalse($draw->claim((int) $w['id'], false, 'obsluha'), 'už převzato');
        $first = $w['login_login_name_fk'];

        $this->at('12:00');
        $round12 = $s->round($r12);
        $this->assertArrayNotHasKey(Participant::visitor($first), $draw->participants($round12));
        $w2 = $draw->drawOne($r12, $special, 'obsluha');
        $this->assertNotNull($w2);
        $sub = $draw->substitute((int) $w2['id'], 'obsluha');
        $this->assertTrue($sub['forfeited']);
        $this->assertNotNull($sub['winner']);
        $this->assertNotSame($w2['login_login_name_fk'], $sub['winner']['login_login_name_fk']);
        $this->assertSame((int) $w2['id'], (int) $sub['winner']['replaces_id_fk']);

        $decorated = $draw->winner((int) $sub['winner']['id']);
        $this->assertNotNull($decorated);
        $this->assertStringContainsString('Test', $decorated['display_name']);
        $this->assertCount(1, $draw->winnersOfLottery($id, true));
        $this->assertGreaterThanOrEqual(2, count($draw->winnersOfRound($r12)));
        $this->assertSame([], $draw->drawAll($r12, 'obsluha'));
    }

    public function testDrawOneReturnsNullForMissingRound(): void
    {
        $draw = $this->lotteryDraw();
        $this->assertNull($draw->drawOne(999999, null, 'obsluha'));
        $this->assertSame(
            ['forfeited' => false, 'winner' => null],
            $draw->substitute(999999, 'obsluha')
        );
    }

    /** D2: losování návštěvníků = vstupenka s váhou 1, losy do hry stánků šanci nezvyšují (hra vypnutá i zapnutá). */
    public function testVisitorRoundHasWeightOneDespiteGameTickets(): void
    {
        $s = $this->lotteryService();
        $login = 'weight_v';
        $this->ensureLogin($login);
        $id = $s->saveLottery(null, ['name' => 'L', 'status' => 'open']);
        $roundId = $s->saveRound($id, null, '2027-01-27T11:00', false);
        $s->savePrize($id, null, ['name' => 'Cena', 'quantity' => 1, 'round_id_fk' => $roundId]);
        $this->assertSame([], $s->join($id, $login, true, []));
        $this->at('10:20');
        $s->presenceAction($id, $login, 'vchod', $this->now(), 'obsluha', true);
        $this->assertSame(2, $s->grantStandTickets($id, $login, 2));
        $draw = $this->lotteryDraw($s);
        $round = $s->round($roundId);
        $this->assertSame(1, $draw->participants($round)[Participant::visitor($login)], 'hra vypnutá');
        $s->setGameEnabled(true);
        $this->assertSame(1, $draw->participants($round)[Participant::visitor($login)], 'hra zapnutá');
    }

    /** D2: kolo hry stánků – jen návštěvníci s platnou vstupenkou a losy do hry, váha = losy do hry, bez lístků, jen ceny kola. */
    public function testGameRoundParticipantsAndPrizes(): void
    {
        $s = $this->lotteryService()->setGameEnabled(true);
        [$a, $b] = ['game_a', 'game_b'];
        foreach ([$a, $b] as $login) {
            $this->ensureLogin($login);
        }
        $id = $s->saveLottery(null, ['name' => 'L', 'status' => 'open']);
        $visitorRound = $s->saveRound($id, null, '2027-01-27T11:00', false);
        $gameRound = $s->saveRound($id, null, '2027-01-27T11:30', false, LotteryService::KIND_GAME);
        $this->assertSame(LotteryService::KIND_GAME, LotteryService::kindOf($s->round($gameRound)));
        $s->savePrize($id, null, ['name' => 'Volná', 'quantity' => 3, 'round_id_fk' => 0]);
        $s->savePrize($id, null, ['name' => 'Hra', 'quantity' => 1, 'round_id_fk' => $gameRound]);
        foreach ([$a, $b] as $login) {
            $this->assertSame([], $s->join($id, $login, true, []));
        }
        $papers = $this->lotteryPapers($s);
        $papers->createSet($id, 1);
        $paperId = (int) $papers->tickets($id)[0]['id'];
        $this->at('10:20');
        foreach ([$a, $b] as $login) {
            $s->presenceAction($id, $login, 'vchod', $this->now(), 'obsluha', true);
        }
        $s->presenceActionPaper($id, $paperId, 'vchod', $this->now(), 'obsluha', true);
        $s->grantStandTickets($id, $a, 2);

        $draw = $this->lotteryDraw($s);
        $this->assertSame([Participant::visitor($a) => 2], $draw->participants($s->round($gameRound)));
        $this->assertSame([Participant::visitor($a) => 1, Participant::visitor($b) => 1, Participant::paper($paperId) => 1],
            $draw->participants($s->round($visitorRound)));
        $this->assertSame(['Hra'], array_column($draw->availablePrizes($s->round($gameRound)), 'name'));
        $this->assertSame(['Volná'], array_column($draw->availablePrizes($s->round($visitorRound)), 'name'));
        // platnost losu ze vstupenky se počítá jen z kol losování návštěvníků
        $this->assertSame([$visitorRound], array_map(fn($r) => (int) $r['id'], $s->visitorStatus($id, $a)['plays']));
        $this->assertSame(2, $s->visitorStatus($id, $a)['gameTickets']);
    }

    /** D2: jedna výhra na druh losování. */
    public function testOneWinPerKind(): void
    {
        $s = $this->lotteryService()->setGameEnabled(true);
        $a = 'kind_a';
        $this->ensureLogin($a);
        $id = $s->saveLottery(null, ['name' => 'L', 'status' => 'open']);
        $visitorRound = $s->saveRound($id, null, '2027-01-27T11:00', false);
        $game1 = $s->saveRound($id, null, '2027-01-27T11:15', false, LotteryService::KIND_GAME);
        $game2 = $s->saveRound($id, null, '2027-01-27T11:30', false, LotteryService::KIND_GAME);
        $s->savePrize($id, null, ['name' => 'V', 'quantity' => 1, 'round_id_fk' => $visitorRound]);
        $s->savePrize($id, null, ['name' => 'H1', 'quantity' => 1, 'round_id_fk' => $game1]);
        $s->savePrize($id, null, ['name' => 'H2', 'quantity' => 1, 'round_id_fk' => $game2]);
        $this->assertSame([], $s->join($id, $a, true, []));
        $this->at('10:20');
        $s->presenceAction($id, $a, 'vchod', $this->now(), 'obsluha', true);
        $s->grantStandTickets($id, $a, 1);
        $draw = $this->lotteryDraw($s);

        $this->assertNotNull($draw->drawOne($visitorRound, null, 'm'));
        $this->assertSame([Participant::visitor($a) => 1], $draw->participants($s->round($game1)), 'výhra v losování návštěvníků nebrání hře');
        $this->assertNotNull($draw->drawOne($game1, null, 'm'));
        $this->assertSame([], $draw->participants($s->round($game2)), 've hře stánků jen jednou');
        $wins = $s->winsOf($id, $a);
        $this->assertSame([LotteryService::KIND_VISITORS, LotteryService::KIND_GAME], array_column($wins, 'round_kind'));
    }

    /** D2: s vypnutou hrou kolo hry stánků nevznikne, existující se nelosuje a není v usableRounds; losy do hry nevznikají. */
    public function testGameDisabled(): void
    {
        $s = $this->lotteryService();
        $id = $s->saveLottery(null, ['name' => 'L', 'status' => 'open']);
        $r = $s->saveRound($id, null, '2027-01-27T11:00', false, LotteryService::KIND_GAME);
        $this->assertSame(LotteryService::KIND_VISITORS, LotteryService::kindOf($s->round($r)), 'bez hry jen losování návštěvníků');
        $s->setGameEnabled(true);
        $game = $s->saveRound($id, null, '2027-01-27T12:00', false, LotteryService::KIND_GAME);
        $s->savePrize($id, null, ['name' => 'H', 'quantity' => 1, 'round_id_fk' => $game]);
        $copy = $s->copyRound($id, $game, '2027-01-27T13:00');
        $this->assertSame(LotteryService::KIND_GAME, LotteryService::kindOf($s->round($copy)), 'duplikát kola hry');
        $this->assertCount(3, $s->usableRounds($id));
        $s->setGameEnabled(false);
        $this->assertSame([$r], array_map(fn($x) => (int) $x['id'], $s->usableRounds($id)));
        $this->assertFalse($s->isUsableRound($s->round($game)));
        $draw = $this->lotteryDraw($s);
        $this->assertSame([], $draw->participants($s->round($game)));
        $this->assertNull($draw->drawOne($game, null, 'm'));
        $this->assertNull($s->visitorStatus($id, 'nikdo')['gameTickets']);
    }
}
