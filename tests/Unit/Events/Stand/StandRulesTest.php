<?php
declare(strict_types=1);

namespace Test\Unit\Events\Stand;

use Events\Middleware\Events\Controler\Stand\StandControler;
use Events\Service\Lottery\LotteryConfig;
use Events\Service\Stand\StandContactService;
use PHPUnit\Framework\TestCase;

/** B3 (#259): hodnocení 0–1, losy za stánky (D2), CSV. */
final class StandRulesTest extends TestCase {

    public function testRating(): void {
        $this->assertSame(0.75, StandContactService::normalizeRating(0.73));
        $this->assertSame(0.0, StandContactService::normalizeRating(-1));
        $this->assertSame(1.0, StandContactService::normalizeRating(1.7));
        $this->assertSame(0.5, StandContactService::normalizeRating(0.51));
    }

    public function testStandTickets(): void {
        $c = LotteryConfig::fromArray(['standTickets' => ['standsPerTicket' => 3, 'maxTickets' => 2]]);
        $this->assertSame(0, $c->standTickets(2));
        $this->assertSame(1, $c->standTickets(3));
        $this->assertSame(1, $c->standTickets(5));
        $this->assertSame(2, $c->standTickets(6));
        $this->assertSame(2, $c->standTickets(20), 'nejvýše M');
        $this->assertSame(0, LotteryConfig::fromArray([])->standTickets(10), 'bez konfigurace vypnuto');
    }

    public function testCsv(): void {
        $csv = StandControler::csv([['čas', 'jméno'], ['1. 1. 10:00', 'Jana; "Nováková"']]);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("čas;jméno\n", $csv);
        $this->assertStringContainsString('"Jana; ""Nováková"""', $csv);
    }
}
