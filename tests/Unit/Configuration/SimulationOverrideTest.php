<?php
namespace Test\Unit\Configuration;

use Configuration\SimulationOverride;
use PHPUnit\Framework\TestCase;

/** T4: přepis konfigurace sekcí 'simulace' z ConfigurationRoot.local.php. */
class SimulationOverrideTest extends TestCase {

    private array $scan = ['liveFrom' => '2027-01-27 07:00', 'repeatSeconds' => 120];
    private array $lottery = ['presence' => ['issueMinMinutes' => 30, 'issueRounds' => 2], 'game' => ['standsPerTicket' => 3, 'maxTickets' => 3]];

    public function testWithoutSectionConfigIsUnchanged(): void {
        $this->assertSame($this->scan, SimulationOverride::apply($this->scan, 'scan', null));
        $this->assertSame($this->scan, SimulationOverride::apply($this->scan, 'scan', ['lottery' => ['game' => []]]));
    }

    public function testNullOverridesValue(): void {
        $out = SimulationOverride::apply($this->scan, 'scan', ['scan' => ['liveFrom' => null]]);
        $this->assertArrayHasKey('liveFrom', $out);
        $this->assertNull($out['liveFrom']);
        $this->assertSame(120, $out['repeatSeconds']);
    }

    public function testNestedKeysAreMerged(): void {
        $out = SimulationOverride::apply($this->lottery, 'lottery', ['lottery' => ['game' => ['standsPerTicket' => 1]]]);
        $this->assertSame(['standsPerTicket' => 1, 'maxTickets' => 3], $out['game']);
        $this->assertSame($this->lottery['presence'], $out['presence']);
    }

    public function testMissingFileMeansNoOverride(): void {
        $this->assertSame($this->scan, SimulationOverride::applyFromFile($this->scan, 'scan', '/neexistuje/ConfigurationRoot.local.php'));
    }
}
