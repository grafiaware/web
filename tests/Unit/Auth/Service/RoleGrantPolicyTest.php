<?php
declare(strict_types=1);

namespace Test\Unit\Auth\Service;

use Access\Enum\RoleEnum;
use Auth\Service\RoleGrantPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A6/A9: kdo smí přidělit kterou roli, pravidla pro změnu role existujícího účtu (docs/vp/zadani/A9.md).
 */
final class RoleGrantPolicyTest extends TestCase
{
    private const A6_ROLES = ['editor', 'events_administrator', 'representative', 'supervisor', 'visitor'];
    private const A9_ROLES = ['auth_role_grantor', 'editor', 'events_administrator', 'events_role_grantor', 'red_administrator',
        'red_role_grantor', 'representative', 'supervisor', 'visitor'];

    // --- vypnutý přepínač: matice A6 ---

    public function testA6SupervisorAllEventsAdminVisitorRepresentative(): void
    {
        $p = new RoleGrantPolicy(false);
        $this->assertSame(self::A6_ROLES, $p->grantableRoles(RoleEnum::SUPERVISOR, self::A6_ROLES));
        $this->assertSame(['representative', 'visitor'], $p->grantableRoles(RoleEnum::EVENTS_ADMINISTRATOR, self::A6_ROLES));
        $this->assertFalse($p->canManageAccounts(RoleEnum::AUTH_ROLE_GRANTOR), 'grantor role bez přepínače nic nesmí');
        $this->assertFalse($p->canEditEmail(RoleEnum::SUPERVISOR));
    }

    /** Oprava bezpečnostní chyby: events_administrator si (ani jinému) nenastaví supervisor. */
    public function testA6EventsAdminCannotEscalate(): void
    {
        $p = new RoleGrantPolicy(false);
        $this->assertNotNull($p->roleChangeDenial('eadmin', RoleEnum::EVENTS_ADMINISTRATOR, 'jiny', RoleEnum::VISITOR, RoleEnum::SUPERVISOR, self::A6_ROLES));
        $this->assertNotNull($p->roleChangeDenial('eadmin', RoleEnum::EVENTS_ADMINISTRATOR, 'eadmin', RoleEnum::EVENTS_ADMINISTRATOR, RoleEnum::SUPERVISOR, self::A6_ROLES));
        $this->assertNotNull($p->roleChangeDenial('eadmin', RoleEnum::EVENTS_ADMINISTRATOR, 'red', RoleEnum::EDITOR, null, self::A6_ROLES),
            'roli editora neodebere');
        $this->assertNull($p->roleChangeDenial('eadmin', RoleEnum::EVENTS_ADMINISTRATOR, 'jiny', RoleEnum::VISITOR, RoleEnum::REPRESENTATIVE, self::A6_ROLES));
        $this->assertNull($p->roleChangeDenial('eadmin', RoleEnum::EVENTS_ADMINISTRATOR, 'jiny', null, null, self::A6_ROLES));
    }

    // --- zapnutý přepínač: role grantor ---

    public static function a9Matrix(): array
    {
        $all = array_values(array_diff(self::A9_ROLES, []));
        return [
            'global' => [RoleEnum::GLOBAL_ROLE_GRANTOR, $all],
            'auth' => [RoleEnum::AUTH_ROLE_GRANTOR, $all],
            'red' => [RoleEnum::RED_ROLE_GRANTOR, ['editor', 'red_role_grantor', 'supervisor']],
            'events' => [RoleEnum::EVENTS_ROLE_GRANTOR, ['events_role_grantor', 'representative', 'visitor']],
            'supervisor nespravuje účty' => [RoleEnum::SUPERVISOR, []],
            'events_administrator nespravuje účty' => [RoleEnum::EVENTS_ADMINISTRATOR, []],
            'red_administrator – role obsahu (27. 12. 2026)' => [RoleEnum::RED_ADMINISTRATOR, ['editor', 'supervisor']],
            'nepřihlášený' => [null, []],
        ];
    }

    #[DataProvider('a9Matrix')]
    public function testA9GrantableRoles(?string $actor, array $expected): void
    {
        $this->assertSame($expected, (new RoleGrantPolicy(true))->grantableRoles($actor, self::A9_ROLES));
    }

    public function testGlobalRoleGrantorIsNeverGrantable(): void
    {
        $p = new RoleGrantPolicy(true);
        $withGlobal = array_merge(self::A9_ROLES, [RoleEnum::GLOBAL_ROLE_GRANTOR]);
        $this->assertNotContains(RoleEnum::GLOBAL_ROLE_GRANTOR, $p->grantableRoles(RoleEnum::GLOBAL_ROLE_GRANTOR, $withGlobal));
        $this->assertNotNull($p->roleChangeDenial('g', RoleEnum::GLOBAL_ROLE_GRANTOR, 'x', null, RoleEnum::GLOBAL_ROLE_GRANTOR, $withGlobal));
    }

    /** ADR 003: build_operator přidělí jen grantoři A9, supervisor (A6) ne; global_build_operator je jen účet z konfigurace, role je build_operator. */
    public function testBuildOperatorRole(): void
    {
        $withBuild = array_merge(self::A9_ROLES, [RoleEnum::BUILD_OPERATOR]);
        $a9 = new RoleGrantPolicy(true);
        $this->assertContains(RoleEnum::BUILD_OPERATOR, $a9->grantableRoles(RoleEnum::GLOBAL_ROLE_GRANTOR, $withBuild));
        $this->assertContains(RoleEnum::BUILD_OPERATOR, $a9->grantableRoles(RoleEnum::AUTH_ROLE_GRANTOR, $withBuild));
        $this->assertNotContains(RoleEnum::BUILD_OPERATOR, $a9->grantableRoles(RoleEnum::RED_ROLE_GRANTOR, $withBuild));
        $a6 = new RoleGrantPolicy(false);
        $this->assertNotContains(RoleEnum::BUILD_OPERATOR, $a6->grantableRoles(RoleEnum::SUPERVISOR, $withBuild), 'supervisor ne');
        $this->assertNotNull($a6->roleChangeDenial('sup', RoleEnum::SUPERVISOR, 'x', null, RoleEnum::BUILD_OPERATOR, $withBuild));
    }

    public function testNobodyChangesOwnRoleCaseInsensitive(): void
    {
        $p = new RoleGrantPolicy(true);
        $this->assertSame('Vlastní roli měnit nemůžete.',
            $p->roleChangeDenial('Spravce', RoleEnum::AUTH_ROLE_GRANTOR, 'spravce', RoleEnum::AUTH_ROLE_GRANTOR, null, self::A9_ROLES));
    }

    /** Varianta B: auth_role_grantor jmenuje dalšího a ten smí odebrat roli původnímu. */
    public function testAuthGrantorAppointsAndRemovesAnother(): void
    {
        $p = new RoleGrantPolicy(true);
        $this->assertNull($p->roleChangeDenial('prvni', RoleEnum::AUTH_ROLE_GRANTOR, 'druhy', null, RoleEnum::AUTH_ROLE_GRANTOR, self::A9_ROLES));
        $this->assertNull($p->roleChangeDenial('druhy', RoleEnum::AUTH_ROLE_GRANTOR, 'prvni', RoleEnum::AUTH_ROLE_GRANTOR, null, self::A9_ROLES));
        $this->assertNull($p->roleChangeDenial('prvni', RoleEnum::AUTH_ROLE_GRANTOR, 'red', null, RoleEnum::SUPERVISOR, self::A9_ROLES));
    }

    /**
     * Petr, 17. 12.: events/red_role_grantor přidělí a odeberou svou roli grantora jinému, ne sobě; cizí role grantorů ne.
     * Roli grantora odebere jiný grantor téže role, auth_role_grantor nebo global_role_grantor.
     */
    public function testDomainGrantorsManageTheirOwnGrantorRole(): void
    {
        $p = new RoleGrantPolicy(true);
        foreach ([RoleEnum::EVENTS_ROLE_GRANTOR, RoleEnum::RED_ROLE_GRANTOR] as $grantor) {
            $this->assertNull($p->roleChangeDenial('a', $grantor, 'b', null, $grantor, self::A9_ROLES), "$grantor jmenuje dalšího");
            $this->assertNull($p->roleChangeDenial('a', $grantor, 'b', $grantor, null, self::A9_ROLES), "$grantor odebere jinému");
            $this->assertNotNull($p->roleChangeDenial('a', $grantor, 'a', $grantor, null, self::A9_ROLES), "$grantor neodebere sobě");
            $this->assertNotNull($p->roleChangeDenial('a', $grantor, 'b', null, RoleEnum::AUTH_ROLE_GRANTOR, self::A9_ROLES));
            $this->assertNotNull($p->roleChangeDenial('a', $grantor, 'b', RoleEnum::AUTH_ROLE_GRANTOR, null, self::A9_ROLES));
            $this->assertNull($p->roleChangeDenial('x', RoleEnum::AUTH_ROLE_GRANTOR, 'b', $grantor, null, self::A9_ROLES), 'auth odebere');
            $this->assertNull($p->roleChangeDenial('g', RoleEnum::GLOBAL_ROLE_GRANTOR, 'b', $grantor, null, self::A9_ROLES), 'global odebere');
        }
        $this->assertNotNull($p->roleChangeDenial('e', RoleEnum::EVENTS_ROLE_GRANTOR, 'b', RoleEnum::RED_ROLE_GRANTOR, null, self::A9_ROLES));
        $this->assertNotNull($p->roleChangeDenial('r', RoleEnum::RED_ROLE_GRANTOR, 'b', null, RoleEnum::EVENTS_ROLE_GRANTOR, self::A9_ROLES));
    }

    /** red_role_grantor přidělí supervisor (úpravy celého stromu menu, první nasazení), events data ne. */
    public function testRedGrantorSupervisor(): void
    {
        $p = new RoleGrantPolicy(true);
        $this->assertNull($p->roleChangeDenial('r', RoleEnum::RED_ROLE_GRANTOR, 'b', RoleEnum::EDITOR, RoleEnum::SUPERVISOR, self::A9_ROLES));
        $this->assertNull($p->roleChangeDenial('r', RoleEnum::RED_ROLE_GRANTOR, 'b', RoleEnum::SUPERVISOR, null, self::A9_ROLES));
        $this->assertNotNull($p->roleChangeDenial('r', RoleEnum::RED_ROLE_GRANTOR, 'b', null, RoleEnum::RED_ADMINISTRATOR, self::A9_ROLES));
        $this->assertNotNull($p->roleChangeDenial('r', RoleEnum::RED_ROLE_GRANTOR, 'b', null, RoleEnum::VISITOR, self::A9_ROLES));
    }

    /** red_administrator (Petr, 27. 12. 2026): přidělí a odebere editor a supervisor, jiné role ne, tabulku rolí ne. */
    public function testRedAdministratorContentRoles(): void
    {
        $p = new RoleGrantPolicy(true);
        $this->assertNull($p->roleChangeDenial('ra', RoleEnum::RED_ADMINISTRATOR, 'b', null, RoleEnum::EDITOR, self::A9_ROLES));
        $this->assertNull($p->roleChangeDenial('ra', RoleEnum::RED_ADMINISTRATOR, 'b', RoleEnum::EDITOR, RoleEnum::SUPERVISOR, self::A9_ROLES));
        $this->assertNull($p->roleChangeDenial('ra', RoleEnum::RED_ADMINISTRATOR, 'b', RoleEnum::SUPERVISOR, null, self::A9_ROLES));
        $this->assertNotNull($p->roleChangeDenial('ra', RoleEnum::RED_ADMINISTRATOR, 'b', RoleEnum::VISITOR, RoleEnum::EDITOR, self::A9_ROLES),
            'účet s rolí visitor nemění');
        $this->assertNotNull($p->roleChangeDenial('ra', RoleEnum::RED_ADMINISTRATOR, 'b', null, RoleEnum::RED_ADMINISTRATOR, self::A9_ROLES));
        $this->assertFalse($p->canManageRoleTable(RoleEnum::RED_ADMINISTRATOR));
        $this->assertFalse((new RoleGrantPolicy(false))->canManageAccounts(RoleEnum::RED_ADMINISTRATOR), 'bez přepínače nic');
    }

    /** Příklad ze zadání: events_role_grantor neupraví editora; účtu bez role / visitor / representative ano. */
    public function testEventsGrantorExample(): void
    {
        $p = new RoleGrantPolicy(true);
        $this->assertFalse($p->canEditRoleOf('eg', RoleEnum::EVENTS_ROLE_GRANTOR, 'ed', RoleEnum::EDITOR, self::A9_ROLES));
        foreach ([null, RoleEnum::VISITOR, RoleEnum::REPRESENTATIVE] as $current) {
            $this->assertTrue($p->canEditRoleOf('eg', RoleEnum::EVENTS_ROLE_GRANTOR, 'u', $current, self::A9_ROLES));
        }
        $this->assertNotNull($p->roleChangeDenial('eg', RoleEnum::EVENTS_ROLE_GRANTOR, 'u', RoleEnum::VISITOR, RoleEnum::EDITOR, self::A9_ROLES));
        $this->assertNull($p->roleChangeDenial('eg', RoleEnum::EVENTS_ROLE_GRANTOR, 'u', RoleEnum::VISITOR, null, self::A9_ROLES));
    }

    public function testEmailAndRoleTableEditors(): void
    {
        $p = new RoleGrantPolicy(true);
        $this->assertTrue($p->canEditEmail(RoleEnum::AUTH_ROLE_GRANTOR));
        $this->assertTrue($p->canEditEmail(RoleEnum::GLOBAL_ROLE_GRANTOR));
        $this->assertFalse($p->canEditEmail(RoleEnum::EVENTS_ROLE_GRANTOR));
        $this->assertTrue($p->canManageRoleTable(RoleEnum::AUTH_ROLE_GRANTOR));
        $this->assertFalse($p->canManageRoleTable(RoleEnum::EVENTS_ADMINISTRATOR));
        $this->assertTrue((new RoleGrantPolicy(false))->canManageRoleTable(RoleEnum::EVENTS_ADMINISTRATOR));
    }

    /** A3: výpis nepotvrzených registrací a úklid – bez A9 supervisor (úklid) a events_administrator (výpis). */
    public function testUnconfirmedA6(): void
    {
        $p = new RoleGrantPolicy(false);
        $this->assertTrue($p->canViewUnconfirmed(RoleEnum::SUPERVISOR));
        $this->assertTrue($p->canViewUnconfirmed(RoleEnum::EVENTS_ADMINISTRATOR));
        $this->assertFalse($p->canViewUnconfirmed(RoleEnum::AUTH_ROLE_GRANTOR));
        $this->assertTrue($p->canCleanUnconfirmed(RoleEnum::SUPERVISOR));
        $this->assertFalse($p->canCleanUnconfirmed(RoleEnum::EVENTS_ADMINISTRATOR));
        $this->assertFalse($p->canCleanUnconfirmed(null));
    }

    /** A3 + A9: výpis global, auth a events_role_grantor; úklid jen global a auth_role_grantor. */
    public function testUnconfirmedA9(): void
    {
        $p = new RoleGrantPolicy(true);
        foreach ([RoleEnum::GLOBAL_ROLE_GRANTOR, RoleEnum::AUTH_ROLE_GRANTOR, RoleEnum::EVENTS_ROLE_GRANTOR] as $r) {
            $this->assertTrue($p->canViewUnconfirmed($r), $r);
        }
        foreach ([RoleEnum::SUPERVISOR, RoleEnum::EVENTS_ADMINISTRATOR, RoleEnum::RED_ROLE_GRANTOR, null] as $r) {
            $this->assertFalse($p->canViewUnconfirmed($r), (string) $r);
            $this->assertFalse($p->canCleanUnconfirmed($r), (string) $r);
        }
        $this->assertTrue($p->canCleanUnconfirmed(RoleEnum::AUTH_ROLE_GRANTOR));
        $this->assertTrue($p->canCleanUnconfirmed(RoleEnum::GLOBAL_ROLE_GRANTOR));
        $this->assertFalse($p->canCleanUnconfirmed(RoleEnum::EVENTS_ROLE_GRANTOR));
    }
}
