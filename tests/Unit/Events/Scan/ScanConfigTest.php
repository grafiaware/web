<?php
declare(strict_types=1);

namespace Test\Unit\Events\Scan;

use Events\Service\Scan\ScanConfig;
use PHPUnit\Framework\TestCase;

/** B1 (#234): zkušební skeny před začátkem veletrhu a převzetí výhry po dni veletrhu. */
final class ScanConfigTest extends TestCase {

    private function at(string $s): \DateTimeImmutable {
        return new \DateTimeImmutable($s, new \DateTimeZone('Europe/Prague'));
    }

    public function testBeforeLiveFromIsTest(): void {
        $c = ScanConfig::fromArray(['liveFrom' => '2027-01-27 07:00', 'repeatSeconds' => 60]);
        $this->assertTrue($c->isTest($this->at('2027-01-27 06:59:59')));
        $this->assertFalse($c->isTest($this->at('2027-01-27 07:00:00')));
        $this->assertSame(60, $c->repeatSeconds);
    }

    public function testWithoutLiveFromNothingIsTest(): void {
        $c = ScanConfig::fromArray([]);
        $this->assertNull($c->liveFrom);
        $this->assertFalse($c->isTest($this->at('2020-01-01 00:00')));
        $this->assertFalse($c->isAfterEventDay($this->at('2030-01-01 00:00')));
        $this->assertSame(120, $c->repeatSeconds);
        $this->assertSame(240, $c->maxOfflineMinutes);
    }

    public function testAfterEventDay(): void {
        $c = ScanConfig::fromArray(['liveFrom' => '2027-01-27 07:00']);
        $this->assertFalse($c->isAfterEventDay($this->at('2027-01-27 23:59')));
        $this->assertTrue($c->isAfterEventDay($this->at('2027-01-28 08:00')));
    }

    public function testInvalidValuesAreClamped(): void {
        $c = ScanConfig::fromArray(['liveFrom' => 'nesmysl', 'repeatSeconds' => -5, 'maxOfflineMinutes' => 0]);
        $this->assertNull($c->liveFrom);
        $this->assertSame(0, $c->repeatSeconds);
        $this->assertSame(1, $c->maxOfflineMinutes);
    }

    public function testPaperValidOnlyOnEventDayOrAsTest(): void {
        $c = ScanConfig::fromArray(['liveFrom' => '2027-01-27 07:00', 'ticketTitle' => 'Vstupenka VPV 2027']);
        $this->assertTrue($c->isPaperValid($this->at('2027-01-20 10:00')), 'zkušební sken');
        $this->assertTrue($c->isPaperValid($this->at('2027-01-27 15:00')));
        $this->assertFalse($c->isPaperValid($this->at('2027-01-28 09:00')));
        $this->assertSame('Vstupenka VPV 2027', $c->ticketTitle);
        $this->assertTrue(ScanConfig::fromArray([])->isPaperValid($this->at('2030-01-01 00:00')));
    }
}
