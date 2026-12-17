<?php
declare(strict_types=1);

namespace Test\Integration\Event\Service;

use Container\EventsModelContainerConfigurator;
use Events\Model\Dao\Company\CompanyYearDao;
use Events\Service\Company\CompanyYearConfig;
use Events\Service\Company\CompanyYearException;
use Events\Service\Company\CompanyYearService;
use Pes\Container\Container;
use Test\AppRunner\AppRunner;
use Test\Integration\Event\Container\TestDbEventsContainerConfigurator;

/**
 * I0 (#181): převzetí údajů o firmě (a) a pozic (b) do aktuálního ročníku – kopie stromu, zdrojová data beze změny,
 * oprávnění, opakované převzetí. Vyžaduje testovací DB events s migrací 20261204000001_i0_company_year (ročník 2027).
 */
final class CompanyYearServiceTest extends AppRunner {

    private const REG = 'I0TEST01';
    private const NAME = 'CompanyYearServiceTest_isolated';
    private const FOREIGN_NAME = 'CompanyYearServiceTest_foreign';
    private const REP = 'i0_test_rep';

    private CompanyYearDao $dao;
    private CompanyYearService $service;

    public static function setUpBeforeClass(): void {
        self::bootstrapBeforeClass();
    }

    protected function setUp(): void {
        $container = (new EventsModelContainerConfigurator())->configure((new TestDbEventsContainerConfigurator())->configure(new Container()));
        $this->dao = $container->get(CompanyYearDao::class);
        $this->service = new CompanyYearService($this->dao, new CompanyYearConfig('2027'));
        $this->ensureYearSchema();
        $this->cleanUp();
        $this->dao->exec("INSERT IGNORE INTO login (login_name) VALUES (:l)", ['l' => self::REP]);
    }

    /** I0/I0b: seed vkládá presented_name a ročníky 2025–2027; bez migrace test přeskočí, neshodí sadu. */
    private function ensureYearSchema(): void {
        $companyCols = $this->dao->columns('company');
        foreach (['presented_name', 'registration_number', 'published', 'source_company_id'] as $col) {
            if (!in_array($col, $companyCols, true)) {
                $this->markTestSkipped("V DB events chybí sloupec company.{$col} (migrace I0/I0b).");
            }
        }
        foreach (['2025', '2026', '2027'] as $year) {
            $this->dao->exec("INSERT IGNORE INTO company_version (version) VALUES (:v)", ['v' => $year]);
        }
    }

    protected function tearDown(): void {
        $this->cleanUp();
    }

    private function cleanUp(): void {
        // potomci se smažou kaskádou (ON DELETE CASCADE); nejdřív novější ročník kvůli source_company_id (SET NULL)
        $this->dao->exec("DELETE FROM company WHERE registration_number = :r OR name = :n OR name = :f",
            ['r' => self::REG, 'n' => self::NAME, 'f' => self::FOREIGN_NAME]);
        $this->dao->exec("DELETE FROM login WHERE login_name = :l", ['l' => self::REP]);
    }

    /** Firma ročníku $version s info, kontaktem, adresou, zástupcem a jednou pozicí se štítkem. Vrací [companyId, jobId]. */
    private function seedCompany(string $version, string $jobName): array {
        $this->dao->exec("INSERT INTO company (name, presented_name, registration_number, version_fk) VALUES (:n, :pn, :r, :v)",
            ['n' => self::NAME, 'pn' => self::NAME . ' – prezentace', 'r' => self::REG, 'v' => $version]);
        $id = $this->dao->lastId();
        $this->dao->exec("INSERT INTO company_contact (company_id, name, emails) VALUES (:c, 'Kontakt', 'k@example.test')", ['c' => $id]);
        // company_address.lokace je NOT NULL bez defaultu (baseline events); psc a obec jsou volitelné
        $this->dao->exec("INSERT INTO company_address (company_id, name, lokace, psc, obec) VALUES (:c, 'Adresa', :l, :p, :o)",
            ['c' => $id, 'l' => 'Testovací 1', 'p' => '30100', 'o' => 'Plzeň']);
        $this->dao->exec("INSERT INTO company_info (company_id, introduction) VALUES (:c, 'Úvod')", ['c' => $id]);
        $this->dao->exec("INSERT INTO representative (company_id, login_login_name) VALUES (:c, :l)", ['c' => $id, 'l' => self::REP]);
        $stupen = (int) ($this->dao->row("SELECT MIN(stupen) AS s FROM pozadovane_vzdelani")['s'] ?? 1);
        $this->dao->exec("INSERT INTO job (company_id, published, pozadovane_vzdelani_stupen, nazev) VALUES (:c, 1, :s, :n)",
            ['c' => $id, 's' => $stupen, 'n' => $jobName]);
        $jobId = $this->dao->lastId();
        $tag = $this->dao->row("SELECT MIN(id) AS id FROM job_tag");
        if (isset($tag['id'])) {
            $this->dao->exec("INSERT INTO job_to_tag (job_id, job_tag_id) VALUES (:j, :t)", ['j' => $jobId, 't' => (int) $tag['id']]);
        }
        return [$id, $jobId];
    }

    /** Pozice jiné firmy (bez IČ testu) – test odmítnutí převzetí nesmí záviset na datech v dumpu. */
    private function seedForeignJob(): int {
        $this->dao->exec("INSERT INTO company (name, version_fk) VALUES (:n, :v)",
            ['n' => self::FOREIGN_NAME, 'v' => '2026']);
        $companyId = $this->dao->lastId();
        $stupen = (int) ($this->dao->row("SELECT MIN(stupen) AS s FROM pozadovane_vzdelani")['s'] ?? 1);
        $this->dao->exec("INSERT INTO job (company_id, published, pozadovane_vzdelani_stupen, nazev) VALUES (:c, 1, :s, :n)",
            ['c' => $companyId, 's' => $stupen, 'n' => 'Cizí pozice']);
        return $this->dao->lastId();
    }

    private function countCompanyRows(string $table, int $companyId): int {
        return (int) $this->dao->row("SELECT COUNT(*) AS n FROM `$table` WHERE company_id = :c", ['c' => $companyId])['n'];
    }

    public function testTakeOverCompanyCopiesTreeWithoutJobs(): void {
        [$old2025] = $this->seedCompany('2025', 'Pozice 2025');
        [$old2026] = $this->seedCompany('2026', 'Pozice 2026');

        $this->assertSame($old2026, (int) $this->service->lastExhibitedCompany(self::REG)['id']);
        $newId = $this->service->takeOverCompany($old2026, self::REP, false);

        $new = $this->service->company($newId);
        $this->assertSame('2027', $new['version_fk']);
        $this->assertSame(self::REG, $new['registration_number']);
        $this->assertSame(self::NAME . ' – prezentace', $new['presented_name'], 'I0b: převezme i název pro prezentaci');
        $this->assertSame('0', (string) $new['published']);
        $this->assertSame($old2026, (int) $new['source_company_id']);
        foreach (['company_contact', 'company_address', 'company_info', 'representative'] as $t) {
            $this->assertSame($this->countCompanyRows($t, $old2026), $this->countCompanyRows($t, $newId), $t);
        }
        $this->assertSame(0, $this->countCompanyRows('job', $newId), 'převzetí (a) bez pozic');
        $this->assertSame(1, $this->countCompanyRows('job', $old2026), 'zdrojová data beze změny');
    }

    public function testTakeOverCompanyOnlyFromLastYearAndOnlyOnce(): void {
        [$old2025] = $this->seedCompany('2025', 'Pozice 2025');
        [$old2026] = $this->seedCompany('2026', 'Pozice 2026');
        try {
            $this->service->takeOverCompany($old2025, self::REP, false);
            $this->fail('převzetí ze staršího ročníku');
        } catch (CompanyYearException $e) {
            $this->assertStringContainsString('posledního ročníku', $e->getMessage());
        }
        $this->service->takeOverCompany($old2026, self::REP, false);
        $this->expectException(CompanyYearException::class);
        $this->service->takeOverCompany($old2026, self::REP, false);
    }

    public function testTakeOverCompanyRequiresRepresentativeOrAdmin(): void {
        $this->seedCompany('2025', 'X');
        [$old2026] = $this->seedCompany('2026', 'Y');
        try {
            $this->service->takeOverCompany($old2026, 'nekdo_cizi', false);
            $this->fail('cizí uživatel');
        } catch (CompanyYearException $e) {
            $this->assertStringContainsString('oprávnění', $e->getMessage());
        }
        $this->assertGreaterThan(0, $this->service->takeOverCompany($old2026, 'admin', true));
    }

    public function testTakeOverJobsFromAllYears(): void {
        [, $job2025] = $this->seedCompany('2025', 'Pozice 2025');
        [$old2026, $job2026] = $this->seedCompany('2026', 'Pozice 2026');
        $newId = $this->service->takeOverCompany($old2026, self::REP, false);

        $past = $this->service->pastJobs(self::REG);
        $this->assertSame([$job2026, $job2025], array_map('intval', array_column($past, 'id')), 'od nejnovějšího ročníku');

        $this->assertSame(2, $this->service->takeOverJobs($newId, [$job2025, $job2026], self::REP, false));
        $jobs = $this->dao->rows("SELECT * FROM job WHERE company_id = :c ORDER BY nazev", ['c' => $newId]);
        $this->assertCount(2, $jobs);
        foreach ($jobs as $job) {
            $this->assertSame('0', (string) $job['published'], 'převzaté pozice nezveřejněné');
            $this->assertNotNull($job['source_job_id']);
            $tags = (int) $this->dao->row("SELECT COUNT(*) AS n FROM job_to_tag WHERE job_id = :j", ['j' => $job['id']])['n'];
            $srcTags = (int) $this->dao->row("SELECT COUNT(*) AS n FROM job_to_tag WHERE job_id = :j", ['j' => $job['source_job_id']])['n'];
            $this->assertSame($srcTags, $tags);
        }
        $this->assertSame(0, $this->service->takeOverJobs($newId, [$job2025], self::REP, false), 'podruhé se nepřevezme');
        $this->assertSame('1', (string) $this->dao->row("SELECT published FROM job WHERE id = :j", ['j' => $job2025])['published'], 'zdroj beze změny');
    }

    public function testTakeOverJobsRejectsForeignJob(): void {
        [$old2026] = $this->seedCompany('2026', 'Pozice 2026');
        $newId = $this->service->takeOverCompany($old2026, self::REP, false);
        $foreignJobId = $this->seedForeignJob();
        $this->expectException(CompanyYearException::class);
        $this->service->takeOverJobs($newId, [$foreignJobId], self::REP, false);
    }
}
