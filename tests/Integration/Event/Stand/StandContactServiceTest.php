<?php
declare(strict_types=1);

namespace Test\Integration\Event\Stand;

use Container\EventsModelContainerConfigurator;
use Events\Model\Dao\Stand\StandContactDao;
use Events\Service\Stand\StandContactService;
use Pes\Container\Container;
use Test\AppRunner\AppRunner;
use Test\Integration\Event\Container\TestDbEventsContainerConfigurator;

/**
 * B3 (#259): karta kontaktu – opakovaný sken, číslování, hodnocení, pozice jen firmy karty, značky, navštívené stánky.
 * Vyžaduje testovací DB events s migrací 20261211000002_b3_stand_contact.
 */
final class StandContactServiceTest extends AppRunner {

    private const PREFIX = 'b3-test-';

    private static Container $c;
    private static StandContactDao $dao;
    private static int $companyA;
    private static int $companyB;
    private static int $jobA;
    private static int $jobB;
    private static string $visitor;

    public static function setUpBeforeClass(): void {
        self::bootstrapBeforeClass();
        self::$c = (new EventsModelContainerConfigurator())->configure((new TestDbEventsContainerConfigurator())->configure(new Container()));
        self::$dao = self::$c->get(StandContactDao::class);
        self::cleanup();
        $version = self::$dao->row("SELECT version FROM company_version ORDER BY version DESC LIMIT 1")['version'];
        foreach (['A', 'B'] as $k) {
            self::$dao->exec("INSERT INTO company (name, version_fk) VALUES (:n, :v)", ['n' => self::PREFIX . $k, 'v' => $version]);
            $id = self::$dao->lastId();
            self::$dao->exec("INSERT INTO job (company_id, published, pozadovane_vzdelani_stupen, nazev) VALUES (:c, 1, 1, :n)",
                ['c' => $id, 'n' => self::PREFIX . 'pozice ' . $k]);
            if ($k === 'A') { self::$companyA = $id; self::$jobA = self::$dao->lastId(); }
            else { self::$companyB = $id; self::$jobB = self::$dao->lastId(); }
        }
        self::$visitor = self::PREFIX . uniqid();
        self::$dao->exec("INSERT INTO login (login_name) VALUES (:n)", ['n' => self::$visitor]);
    }

    public static function tearDownAfterClass(): void {
        self::cleanup();
    }

    private static function cleanup(): void {
        self::$dao->exec("DELETE FROM company WHERE name LIKE :n", ['n' => self::PREFIX . '%']);   // kaskáda: job, stand_contact
        self::$dao->exec("DELETE FROM login WHERE login_name LIKE :n", ['n' => self::PREFIX . '%']);
    }

    public function testContactFlow(): void {
        $s = new StandContactService(self::$dao);
        $first = $s->onScan(self::$companyA, self::$visitor, null, 'zastupce1', false);
        $this->assertTrue($first['new']);
        $this->assertSame(1, $first['number']);
        $again = $s->onScan(self::$companyA, self::$visitor, null, 'zastupce2', false);
        $this->assertFalse($again['new'], 'opakovaný sken = stejná karta');
        $this->assertSame($first['id'], $again['id']);
        $this->assertSame(2, (int) $s->contact($first['id'])['scans']);
        $this->assertSame($first['id'], $s->findId(self::$companyA, self::$visitor, null));

        // pozice jiné firmy se neuloží, hodnocení se zaokrouhlí na krok 0,05
        $s->update($first['id'], 'Ukázal portfolio', 0.73, [self::$jobA, self::$jobB], 'zastupce1');
        $contact = $s->contact($first['id']);
        $this->assertSame([self::$jobA], $contact['jobIds']);
        $this->assertSame('0.75', (string) $contact['rating']);
        $this->assertSame('Ukázal portfolio', $contact['note']);

        $jobs = $s->companyJobs(self::$companyA, self::$visitor);
        $this->assertSame(1, $jobs[0]['talked']);
        $this->assertTrue($jobs[0]['myTalked']);
        $this->assertFalse($jobs[0]['myInterest']);

        $s->onScan(self::$companyB, self::$visitor, null, 'zastupceB', false);
        $stands = $s->visitorStands(self::$visitor);
        $this->assertCount(2, $stands);
        $this->assertCount(1, $s->listForCompany(self::$companyA, false), 'kontakty jen firmy A');
        $this->assertCount(0, $s->listForCompany(self::$companyA, true), 'zkušební zvlášť');

        $this->assertSame(1, $s->anonymize(self::$visitor) > 0 ? 1 : 0);
        $this->assertNull($s->contact($first['id'])['visitor_login']);
        $this->assertNull($s->contact($first['id'])['note']);
    }
}
