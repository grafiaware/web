<?php
declare(strict_types=1);

namespace Test\Integration\Auth\Service;

use Access\Enum\RoleEnum;
use Auth\Model\Dao\Staff\StaffDao;
use Auth\Service\Staff\StaffAccessService;
use Auth\Service\Staff\StaffException;
use Test\AppRunner\AppRunner;
use Test\Support\AuthControllerContainerFactory;

/**
 * B1 (#234): stanoviště (účet s rolí staff bez registrace), kartičky (hash, opakované použití, nová ruší starou,
 * zneplatnění), jména obsluhy a PIN (zpomalení). Vyžaduje testovací DB auth s migrací 20261207000001_b1_staff.
 */
final class StaffAccessServiceTest extends AppRunner {

    private const PREFIX = 'B1TEST ';

    private StaffDao $dao;
    private StaffAccessService $staff;

    public static function setUpBeforeClass(): void {
        self::bootstrapBeforeClass();
    }

    protected function setUp(): void {
        [$container] = AuthControllerContainerFactory::createWithMailSpy();
        $this->dao = $container->get(StaffDao::class);
        $this->staff = $container->get(StaffAccessService::class);
        $this->cleanUp();
    }

    protected function tearDown(): void {
        $this->cleanUp();
    }

    private function cleanUp(): void {
        foreach ($this->dao->rows("SELECT login_name_fk FROM staff_station WHERE name LIKE :p", ['p' => self::PREFIX . '%']) as $r) {
            $this->dao->exec("DELETE FROM login_token WHERE login_name_fk = :l", ['l' => $r['login_name_fk']]);
            $this->dao->exec("DELETE FROM credentials WHERE login_name_fk = :l", ['l' => $r['login_name_fk']]);
            $this->dao->exec("DELETE FROM login WHERE login_name = :l", ['l' => $r['login_name_fk']]);   // staff_station kaskádou
        }
        $this->dao->exec("DELETE FROM staff_person WHERE name LIKE :p", ['p' => self::PREFIX . '%']);
    }

    public function testCreateStationMakesStaffAccountWithoutRegistration(): void {
        $login = $this->staff->createStation(self::PREFIX . 'Vchod 1', 'vchod');
        $this->assertSame(RoleEnum::STAFF, $this->dao->row("SELECT role_fk FROM credentials WHERE login_name_fk = :l", ['l' => $login])['role_fk']);
        $this->assertNull($this->dao->row("SELECT 1 AS x FROM registration WHERE login_name_fk = :l", ['l' => $login]));
        $this->expectException(StaffException::class);
        $this->staff->createStation(self::PREFIX . 'Vchod 1', 'vchod');
    }

    public function testCardReusableNewCardRevokesOldDeactivationRevokesAll(): void {
        $login = $this->staff->createStation(self::PREFIX . 'Výdej', 'vydej_vyher');
        $first = $this->staff->issueCard($login);
        $this->assertNull($this->dao->row("SELECT 1 AS x FROM login_token WHERE token_hash = :t", ['t' => $first]), 'token v DB jen jako hash');
        $this->assertSame($login, $this->staff->stationByCard($first)['login']);
        $this->assertSame($login, $this->staff->stationByCard($first)['login'], 'kartička platí opakovaně');

        $second = $this->staff->issueCard($login);
        $this->assertNull($this->staff->stationByCard($first), 'nová kartička ruší starou');
        $this->assertSame($login, $this->staff->stationByCard($second)['login']);

        $this->staff->deactivateStation($login);
        $this->assertNull($this->staff->stationByCard($second));
        $this->expectException(StaffException::class);
        $this->staff->issueCard($login);
    }

    public function testPinLoginAndLock(): void {
        $station = $this->staff->createStation(self::PREFIX . 'Poradna', 'poradna');
        $id = $this->staff->createPerson(self::PREFIX . 'Jana');
        $this->staff->setPin($id, '4321');
        [$person, $st] = $this->staff->verifyPin($id, '4321', $station);
        $this->assertSame(self::PREFIX . 'Jana', $person['name']);
        $this->assertSame($station, $st['login']);

        for ($i = 0; $i < 5; $i++) {
            try {
                $this->staff->verifyPin($id, '0000', $station);
                $this->fail('chybný PIN');
            } catch (StaffException $e) {
                $this->assertSame('Chybný PIN.', $e->getMessage());
            }
        }
        try {
            $this->staff->verifyPin($id, '4321', $station);
            $this->fail('po 5 chybách zpomalení');
        } catch (StaffException $e) {
            $this->assertStringContainsString('Příliš mnoho', $e->getMessage());
        }

        $this->staff->setPin($id, '4321');   // nastavení PINu zpomalení vynuluje
        $this->staff->deactivateStation($station);
        $this->expectException(StaffException::class);
        $this->staff->verifyPin($id, '4321', $station);
    }
}
