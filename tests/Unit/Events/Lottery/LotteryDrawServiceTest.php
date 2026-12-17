<?php
declare(strict_types=1);

namespace Test\Unit\Events\Lottery;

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

    public function testStandTicketsIncreaseDrawWeight(): void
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
        $draw = $this->lotteryDraw($s);
        $round = $s->round($roundId);
        $this->assertSame(1, $draw->participants($round)[Participant::visitor($login)]);

        $this->assertSame(2, $s->grantStandTickets($id, $login, 2));
        $this->assertSame(3, $draw->participants($round)[Participant::visitor($login)]);
    }
}
