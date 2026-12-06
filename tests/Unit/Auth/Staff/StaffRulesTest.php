<?php
declare(strict_types=1);

namespace Test\Unit\Auth\Staff;

use Access\Enum\RoleEnum;
use Access\Staff\StaffContext;
use Access\Staff\StaffStationKind;
use Auth\Service\RoleGrantPolicy;
use Auth\Service\Staff\StaffRules;
use PHPUnit\Framework\TestCase;
use Status\Model\Entity\Security;

/**
 * B1 (#234): pravidla obsluhy bez DB – PIN, názvy, login stanoviště, zpomalení, kontext obsluhy v session, role staff.
 */
final class StaffRulesTest extends TestCase {

    public function testPin(): void {
        $this->assertTrue(StaffRules::isValidPin('0000'));
        $this->assertTrue(StaffRules::isValidPin('1234'));
        $this->assertFalse(StaffRules::isValidPin('123'));
        $this->assertFalse(StaffRules::isValidPin('12345'));
        $this->assertFalse(StaffRules::isValidPin('12a4'));
        $this->assertFalse(StaffRules::isValidPin(''));
    }

    public function testNames(): void {
        $this->assertSame('Vchod 1', StaffRules::normalizeName("  Vchod \t 1 "));
        $this->assertNull(StaffRules::normalizeName('   '));
        $this->assertNull(StaffRules::normalizeName(str_repeat('ž', 101)));
        $this->assertSame(str_repeat('ž', 100), StaffRules::normalizeName(str_repeat('ž', 100)));
    }

    public function testStationLoginName(): void {
        $login = StaffRules::stationLoginName('Výdej výher – stánek 1', 'A1b2');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_]{5,50}$/', $login);
        $this->assertStringStartsWith('st_', $login);
        $this->assertStringEndsWith('_a1b2', $login);
        $long = StaffRules::stationLoginName(str_repeat('Poradna ', 20), 'ffff');
        $this->assertLessThanOrEqual(50, strlen($long));
        $this->assertSame('st_ffff', StaffRules::stationLoginName('–––', 'ffff'));
    }

    public function testLockSeconds(): void {
        $this->assertSame(0, StaffRules::lockSeconds(4));
        $this->assertSame(30, StaffRules::lockSeconds(5));
        $this->assertSame(60, StaffRules::lockSeconds(6));
        $this->assertSame(900, StaffRules::lockSeconds(20));
    }

    public function testStaffContextInSession(): void {
        $security = new Security();
        $this->assertNull(StaffContext::station($security));
        $this->assertNull(StaffContext::station(null));
        StaffContext::setStation($security, ['login' => 'st_vchod_1', 'name' => 'Vchod 1', 'kind' => StaffStationKind::ENTRANCE, 'extra' => 'x']);
        $this->assertSame(['login' => 'st_vchod_1', 'name' => 'Vchod 1', 'kind' => 'vchod'], StaffContext::station($security));
        StaffContext::setPerson($security, '  ');
        $this->assertNull(StaffContext::person($security));
        StaffContext::setPerson($security, 'Jana');
        $this->assertSame('Jana', StaffContext::person($security));
        StaffContext::clear($security);
        $this->assertNull(StaffContext::station($security));
        $this->assertNull(StaffContext::person($security));
    }

    public function testKinds(): void {
        $this->assertTrue(StaffStationKind::isValid('vydej_vyher'));
        $this->assertFalse(StaffStationKind::isValid(StaffStationKind::STAND), 'stánek firmy se nezakládá');
        $this->assertSame('Stánek firmy', StaffStationKind::label(StaffStationKind::STAND));
    }

    public function testStaffRoleIsNeverGrantedInRoleAdministration(): void {
        $policy = new RoleGrantPolicy(true);
        $all = [RoleEnum::VISITOR, RoleEnum::STAFF, RoleEnum::REPRESENTATIVE];
        $this->assertNotContains(RoleEnum::STAFF, $policy->grantableRoles(RoleEnum::GLOBAL_ROLE_GRANTOR, $all));
    }
}
