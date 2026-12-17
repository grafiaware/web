<?php
declare(strict_types=1);

namespace Test\Integration\Auth\Service;

use Access\Consent\ConsentConfig;
use Auth\Model\Dao\Consent\ConsentDao;
use Auth\Service\Consent\ConsentService;
use Test\AppRunner\AppRunner;
use Test\Support\AuthControllerContainerFactory;

/**
 * C1 (#263): souhlas – udělení, nové podmínky (změna verze), odvolání s lhůtou, zrušení smazání souhlasem, shown 1× denně.
 * Vyžaduje testovací DB auth s migrací 20261211000001_c1_consent.
 */
final class ConsentServiceTest extends AppRunner {

    private const LOGIN = 'c1test_navstevnik';

    private ConsentDao $dao;
    private \DateTimeImmutable $now;

    public static function setUpBeforeClass(): void {
        self::bootstrapBeforeClass();
    }

    protected function setUp(): void {
        [$container] = AuthControllerContainerFactory::createWithMailSpy();
        $this->dao = $container->get(ConsentDao::class);
        $this->now = new \DateTimeImmutable('2027-01-10 10:00:00');
        $this->cleanUp();
        $this->dao->exec("INSERT INTO login (login_name) VALUES (:l)", ['l' => self::LOGIN]);
    }

    protected function tearDown(): void {
        $this->cleanUp();
    }

    private function cleanUp(): void {
        $this->dao->exec("DELETE FROM login WHERE login_name = :l", ['l' => self::LOGIN]);   // consent_* kaskádou
    }

    private function service(string $version = '2027-01-v1'): ConsentService {
        $config = new ConsentConfig(['revokeDays' => 7, 'purposes' => [
            ConsentConfig::VISITOR_DATA => ['version' => $version, 'text' => 'Souhlasím'],
        ]]);
        return new ConsentService($this->dao, $config, fn() => $this->now);
    }

    private function countConsentEvents(string $action): int {
        return (int) $this->dao->row("SELECT COUNT(*) AS n FROM consent_event WHERE login_name_fk = :l AND action = :a",
            ['l' => self::LOGIN, 'a' => $action])['n'];
    }

    public function testGrantAndNewTerms(): void {
        $s = $this->service();
        $this->assertFalse($s->state(self::LOGIN)['granted']);
        $s->grant(self::LOGIN);
        $this->assertTrue($s->state(self::LOGIN)['granted']);
        $v2 = $this->service('2027-01-v2');
        $state = $v2->state(self::LOGIN);
        $this->assertFalse($state['granted'], 'nová verze podmínek = bez platného souhlasu');
        $this->assertSame('2027-01-v1', $state['version']);
        $v2->grant(self::LOGIN);
        $this->assertTrue($v2->state(self::LOGIN)['granted']);
    }

    public function testRevokeSchedulesDeletionAndGrantCancelsIt(): void {
        $s = $this->service();
        $s->grant(self::LOGIN);
        $due = $s->revoke(self::LOGIN);
        $this->assertSame('2027-01-17 10:00:00', $due);
        $state = $s->state(self::LOGIN);
        $this->assertFalse($state['granted']);
        $this->assertSame('2027-01-17 10:00:00', $state['deletionDue']);
        $this->assertSame(1, $this->countConsentEvents('deletion_scheduled'));

        $this->now = $this->now->modify('+3 days');
        $this->assertTrue($s->grant(self::LOGIN), 'souhlas ve lhůtě zruší smazání');
        $this->assertNull($s->state(self::LOGIN)['deletionDue']);
        $this->assertSame(1, $this->countConsentEvents('deletion_cancelled'));
    }

    public function testScheduleKeepsEarlierDue(): void {
        $s = $this->service();
        $s->revoke(self::LOGIN);   // 17. 1.
        $kept = $s->schedule(self::LOGIN, ConsentService::REASON_NO_CONSENT, new \DateTimeImmutable('2027-02-28 23:59:59'));
        $this->assertSame('2027-01-17 10:00:00', $kept);
        $this->assertCount(0, $s->deletionsDueBy($this->now));
        $this->now = new \DateTimeImmutable('2027-01-17 10:00:01');
        $this->assertSame(self::LOGIN, $s->deletionsDueBy($this->now)[0]['login']);
        $s->markDone(self::LOGIN, 'profil 1');
        $this->assertNull($s->pendingDeletion(self::LOGIN));
        $this->assertSame(1, $this->countConsentEvents('deleted'));
    }

    public function testShownOncePerDay(): void {
        $s = $this->service();
        $s->markShown(self::LOGIN);
        $s->markShown(self::LOGIN);
        $this->assertSame(1, $this->countConsentEvents('shown'));
        $this->now = $this->now->modify('+1 day');
        $s->markShown(self::LOGIN);
        $this->assertSame(2, $this->countConsentEvents('shown'));
    }
}
