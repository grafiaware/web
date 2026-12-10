<?php
declare(strict_types=1);

namespace Test\Unit\Events\Lottery;

use Events\Service\Lottery\LotteryPaperService;
use Events\Service\Lottery\Participant;
use Events\Service\Lottery\VisitorCodeGenerator;
use PHPUnit\Framework\TestCase;
use Test\Unit\Events\Lottery\Support\SqliteLotteryHarnessTrait;

/**
 * T1: LotteryPaperService – statické parsery, sady, PDF data, stats, status + losování s lístky.
 */
final class LotteryPaperServiceTest extends TestCase
{
    use SqliteLotteryHarnessTrait;

    protected function setUp(): void
    {
        $this->initLotteryHarness();
    }

    public function testStaticParsersAndLabels(): void
    {
        $this->assertSame('0427', LotteryPaperService::formatNumber(427));
        $this->assertSame('Lístek č. 0007', LotteryPaperService::label(7));
        $this->assertSame('LABC', LotteryPaperService::scanCode('ABC'));

        $code = str_repeat('2', VisitorCodeGenerator::LENGTH);
        $this->assertSame($code, LotteryPaperService::codeFromScannedText('https://x.test/events/v1/scan/L' . $code));
        $this->assertSame($code, LotteryPaperService::codeFromScannedText('l' . $code));
        $this->assertNull(LotteryPaperService::codeFromScannedText($code));
        $this->assertNull(LotteryPaperService::codeFromScannedText('L' . str_repeat('0', 12)));

        $this->assertSame(427, LotteryPaperService::numberFromText('0427'));
        $this->assertSame(7, LotteryPaperService::numberFromText('7'));
        $this->assertNull(LotteryPaperService::numberFromText('0'));
        $this->assertNull(LotteryPaperService::numberFromText('abc'));
    }

    public function testCreateSetRejectsOutOfRange(): void
    {
        $papers = $this->lotteryPapers();
        $id = $this->lotteryService()->saveLottery(null, ['name' => 'L', 'status' => 'open']);
        $this->expectException(\InvalidArgumentException::class);
        $papers->createSet($id, 0);
    }

    public function testCreateSetRejectsAboveMax(): void
    {
        $papers = $this->lotteryPapers();
        $id = $this->lotteryService()->saveLottery(null, ['name' => 'L', 'status' => 'open']);
        $this->expectException(\InvalidArgumentException::class);
        $papers->createSet($id, LotteryPaperService::MAX_SET + 1);
    }

    public function testPdfDataAndMissingLottery(): void
    {
        $s = $this->lotteryService();
        $papers = $this->lotteryPapers($s);
        $id = $s->saveLottery(null, ['name' => 'Lístky', 'status' => 'open', 'rules_url' => 'https://rules.test']);
        $papers->createSet($id, 5);
        $s->saveQuestion($id, null, ['text' => 'Co hledáte?', 'type' => 'multi', 'options' => "práci\n\n brigádu ", 'required' => 0, 'position' => 2]);
        $s->saveQuestion($id, null, ['text' => 'Vzkaz', 'type' => 'text', 'options' => 'x', 'required' => 0, 'position' => 3]);

        $pdf = $papers->pdfData($id, 2, 4);
        $this->assertSame('Lístky', $pdf['lottery']['name']);
        $this->assertSame('https://rules.test', $pdf['lottery']['rulesUrl']);
        $this->assertSame([2, 3, 4], array_column($pdf['tickets'], 'number'));
        $this->assertSame('0002', $pdf['tickets'][0]['label']);
        $this->assertMatchesRegularExpression('/^L[23456789A-HJ-NP-Z]{12}$/', $pdf['tickets'][0]['code']);
        $this->assertSame([
            ['text' => 'Co hledáte?', 'type' => 'multi', 'required' => false, 'options' => ['práci', 'brigádu']],
            ['text' => 'Vzkaz', 'type' => 'text', 'required' => false, 'options' => []],
        ], $pdf['questions']);
        $this->assertCount(5, $papers->pdfData($id)['tickets']);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Losování neexistuje.');
        $papers->pdfData(999999999);
    }

    public function testPaperScanStatsStatusAndSharedDraw(): void
    {
        $s = $this->lotteryService();
        $papers = $this->lotteryPapers($s);
        $scan = $this->lotteryScan($s, $papers);
        $draw = $this->lotteryDraw($s);
        $visitor = 'paper_v3';
        $this->ensureLogin($visitor);

        $id = $s->saveLottery(null, ['name' => 'Lístky', 'status' => 'open']);
        $r11 = $s->saveRound($id, null, '2027-01-27T11:00', true);
        $s->savePrize($id, null, ['name' => 'Hrnek', 'quantity' => 3, 'round_id_fk' => $r11]);
        $this->assertSame([], $s->join($id, $visitor, true, []));
        $this->assertSame(['from' => 1, 'to' => 5], $papers->createSet($id, 5));
        $tickets = $papers->tickets($id);
        $this->assertSame($tickets[0]['code'], $papers->byCode($tickets[0]['code'])['code']);
        $this->assertNotNull($papers->ticket((int) $tickets[0]['id']));

        $this->at('10:20');
        $this->assertSame('issued', $scan->scan($id, LotteryPaperService::scanCode($tickets[0]['code']), 'vchod', null, 'obsluha')['result']);
        $this->assertSame('issued', $scan->scan($id, '0002', 'vchod', null, 'obsluha')['result']);
        $this->assertSame('issued', $scan->scan($id, $s->codeFor($visitor), 'vchod', null, 'obsluha')['result']);

        $stats = $papers->stats($id);
        $this->assertSame(5, $stats['printed']);
        $this->assertSame(2, $stats['issued']);
        $this->assertSame(5, $stats['last']);
        $this->assertGreaterThanOrEqual(2, $stats['valid']);

        $this->at('11:00');
        $participants = $draw->participants($s->round($r11));
        $p1 = Participant::paper((int) $tickets[0]['id']);
        $p2 = Participant::paper((int) $tickets[1]['id']);
        $this->assertEqualsCanonicalizing([$p1, $p2, Participant::visitor($visitor)], array_keys($participants));
        $this->assertSame(1, $participants[$p1]);

        $w = $draw->drawOne($r11, null, 'obsluha');
        $this->assertNotNull($w);
        $sub = $draw->substitute((int) $w['id'], 'obsluha');
        $this->assertTrue($sub['forfeited']);
        $this->assertNotNull($sub['winner']);
        $this->assertNotSame(Participant::ofRow($w), Participant::ofRow($sub['winner']));
        $last = $draw->drawOne($r11, null, 'obsluha');
        $this->assertNotNull($last);
        $this->assertNull($draw->drawOne($r11, null, 'obsluha'));

        $all = $draw->winnersOfLottery($id);
        $this->assertCount(3, $all);
        $paperWins = array_values(array_filter($all, fn ($x) => $x['paper_ticket_id_fk'] !== null));
        $this->assertNotEmpty($paperWins);
        foreach ($paperWins as $x) {
            $this->assertNull($x['login_login_name_fk']);
            $this->assertSame('Lístek č. ' . LotteryPaperService::formatNumber((int) $x['paper_number']), $x['display_name']);
        }
        $status = $papers->status($papers->byNumber($id, (int) $paperWins[0]['paper_number']));
        $this->assertCount(1, $status['wins']);
        $this->assertTrue($status['valid']);
    }
}
