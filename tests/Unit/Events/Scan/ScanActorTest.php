<?php
declare(strict_types=1);

namespace Test\Unit\Events\Scan;

use Access\Enum\RoleEnum;
use Access\Staff\StaffStationKind;
use Events\Service\Scan\ScanActor;
use PHPUnit\Framework\TestCase;

/** B1 (#234): kdo skenuje a co vidí. */
final class ScanActorTest extends TestCase {

    private function actor(string $role, string $kind): ScanActor {
        return new ScanActor('u', $role, 'u', 'Stanoviště', $kind);
    }

    public function testStaffAtLotteryStationsSeesDetail(): void {
        foreach ([StaffStationKind::ENTRANCE, StaffStationKind::INFO_DESK, StaffStationKind::PRIZE_DESK] as $kind) {
            $this->assertTrue($this->actor(RoleEnum::STAFF, $kind)->seesVisitorDetail(), $kind);
            $this->assertTrue($this->actor(RoleEnum::EVENTS_ADMINISTRATOR, $kind)->seesVisitorDetail(), $kind);
        }
    }

    public function testAdviceAndStandDoNotSeeDetail(): void {
        $this->assertFalse($this->actor(RoleEnum::STAFF, StaffStationKind::ADVICE)->seesVisitorDetail());
        $this->assertFalse($this->actor(RoleEnum::STAFF, StaffStationKind::STAND)->seesVisitorDetail());
    }

    public function testRepresentative(): void {
        $r = new ScanActor('z', RoleEnum::REPRESENTATIVE, 'z', 'Stánek – Firma', StaffStationKind::STAND, null, 5);
        $this->assertTrue($r->isRepresentative());
        $this->assertFalse($r->isOrganizer());
        $this->assertFalse($r->seesVisitorDetail());
        $this->assertSame(5, $r->companyId);
    }

    public function testVisitorIsNobody(): void {
        $v = $this->actor(RoleEnum::VISITOR, StaffStationKind::ENTRANCE);
        $this->assertFalse($v->isOrganizer());
        $this->assertFalse($v->isRepresentative());
        $this->assertFalse($v->seesVisitorDetail());
    }
}
