<?php

namespace Events\Service\Company;

use Events\Model\Dao\Company\CompanyYearDao;

/**
 * I0 (#181): firmy po ročnících – aktuální ročník, archivní ročníky, převzetí údajů o firmě a pozic do aktuálního ročníku.
 *
 * - Firma je napříč ročníky určená IČ (`company.registration_number`), ne názvem.
 * - (a) takeOverCompany(): údaje o firmě z posledního ročníku, kdy firma vystavovala – nová firma aktuálního ročníku
 *   s kopií info, kontaktů, adresy, parametrů, sítí a zástupců (bez pozic), nezveřejněná.
 * - (b) takeOverJobs(): vybrané pozice ze všech ročníků firmy – kopie se štítky, nezveřejněné.
 * - Zdrojová data se nemění. Všechno v jedné transakci.
 *
 * Deklarovaná odchylka ADR 001 (Dao + služba s poli). Zadání docs/vp/zadani/I0.md.
 */
class CompanyYearService {

    /** Tabulky stromu firmy kopírované při převzetí (a) – klíč company_id, bez vlastního autoincrementu kromě company_contact. */
    private const COMPANY_TABLES = ['company_address', 'company_contact', 'company_info', 'company_parameter', 'company_to_network'];

    private ?string $currentVersion = null;
    private array $archive = [];

    public function __construct(
        private CompanyYearDao $dao,
        private CompanyYearConfig $config,
    ) {
    }

    ### ročníky ###

    /** Aktuální ročník – z konfigurace, jinak nejvyšší číselný ročník, který není archivní. */
    public function currentVersion(): string {
        if ($this->currentVersion !== null) {
            return $this->currentVersion;
        }
        if ($this->config->current !== null) {
            return $this->currentVersion = $this->config->current;
        }
        $versions = array_map(fn($r) => (string) $r['version'],
            $this->dao->rows("SELECT version FROM company_version WHERE archive = 0"));
        $years = array_filter($versions, fn($v) => preg_match('/^\d{4}$/', $v));
        rsort($years);
        return $this->currentVersion = (string) ($years[0] ?? date('Y'));
    }

    /** Archivní ročník (`company_version.archive`, nebo stará verze `archive_<rok>`) – stránky ukazují jen část údajů. */
    public function isArchive(string $version): bool {
        if (str_starts_with($version, 'archive_')) {
            return true;
        }
        if (!array_key_exists($version, $this->archive)) {
            $row = $this->dao->row("SELECT archive FROM company_version WHERE version = :v", ['v' => $version]);
            $this->archive[$version] = (bool) ($row['archive'] ?? false);
        }
        return $this->archive[$version];
    }

    ### oprávnění ###

    public function isRepresentativeOf(string $loginName, int $companyId): bool {
        return null !== $this->dao->row("SELECT 1 AS x FROM representative WHERE login_login_name = :l AND company_id = :c",
            ['l' => $loginName, 'c' => $companyId]);
    }

    /** Zástupce některé firmy s tímto IČ (v kterémkoli ročníku). */
    public function isRepresentativeOfRegistration(string $loginName, string $registrationNumber): bool {
        return null !== $this->dao->row("SELECT 1 AS x FROM representative r JOIN company c ON c.id = r.company_id
                WHERE r.login_login_name = :l AND c.registration_number = :r LIMIT 1",
            ['l' => $loginName, 'r' => $registrationNumber]);
    }

    ### čtení ###

    public function company(int $companyId): ?array {
        return $this->dao->row("SELECT * FROM company WHERE id = :id", ['id' => $companyId]);
    }

    /** Firma s tímto IČ v aktuálním ročníku, nebo null. */
    public function currentCompanyByRegistration(string $registrationNumber): ?array {
        return $this->dao->row("SELECT * FROM company WHERE registration_number = :r AND version_fk = :v",
            ['r' => $registrationNumber, 'v' => $this->currentVersion()]);
    }

    /**
     * Poslední ročník (před aktuálním), kdy firma s tímto IČ vystavovala – zdroj převzetí (a).
     */
    public function lastExhibitedCompany(string $registrationNumber): ?array {
        $rows = $this->dao->rows("SELECT * FROM company WHERE registration_number = :r AND version_fk <> :v",
            ['r' => $registrationNumber, 'v' => $this->currentVersion()]);
        $currentYear = CompanyYearRules::yearOf($this->currentVersion());
        $rows = array_values(array_filter(CompanyYearRules::sortNewestFirst($rows),
            fn($r) => $currentYear === null || CompanyYearRules::yearOf((string) $r['version_fk']) < $currentYear));
        return $rows[0] ?? null;
    }

    /**
     * Firmy minulých ročníků, které zástupce zastupuje a které ještě nemají firmu v aktuálním ročníku – nabídka převzetí (a).
     * Za každé IČ jen poslední ročník; firmy bez IČ s příznakem `missing_registration`.
     *
     * @return list<array<string, mixed>>
     */
    public function takeOverOffers(string $loginName): array {
        $rows = $this->dao->rows("SELECT c.* FROM representative r JOIN company c ON c.id = r.company_id
                WHERE r.login_login_name = :l AND c.version_fk <> :v",
            ['l' => $loginName, 'v' => $this->currentVersion()]);
        $offers = [];
        $seen = [];
        foreach (CompanyYearRules::sortNewestFirst($rows) as $row) {
            $reg = CompanyYearRules::normalizeRegistrationNumber($row['registration_number'] ?? null);
            if ($reg === null) {
                $key = 'name:' . $row['name'];
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $offers[] = $row + ['missing_registration' => true];
                }
                continue;
            }
            if (isset($seen[$reg])) {
                continue;
            }
            $seen[$reg] = true;
            if ($this->currentCompanyByRegistration($reg) !== null) {
                continue;
            }
            $last = $this->lastExhibitedCompany($reg);
            if ($last !== null) {
                $offers[] = $last + ['missing_registration' => false];
            }
        }
        return $offers;
    }

    /**
     * Pozice firmy (podle IČ) ze všech minulých ročníků – nabídka převzetí (b). `taken` = už převzatá do aktuálního ročníku.
     *
     * @return list<array<string, mixed>>
     */
    public function pastJobs(string $registrationNumber): array {
        $rows = $this->dao->rows("SELECT j.id, j.nazev, j.misto_vykonu, j.published, c.version_fk, c.name AS company_name,
                (SELECT COUNT(*) FROM job j2 JOIN company c2 ON c2.id = j2.company_id
                    WHERE j2.source_job_id = j.id AND c2.version_fk = :v1) AS taken
            FROM job j JOIN company c ON c.id = j.company_id
            WHERE c.registration_number = :r AND c.version_fk <> :v2",
            ['r' => $registrationNumber, 'v1' => $this->currentVersion(), 'v2' => $this->currentVersion()]);
        $rows = array_values(array_filter($rows, fn($r) => CompanyYearRules::isYearVersion((string) $r['version_fk'])));
        usort($rows, fn($a, $b) => [CompanyYearRules::yearOf($b['version_fk']), (string) $a['nazev']]
            <=> [CompanyYearRules::yearOf($a['version_fk']), (string) $b['nazev']]);
        foreach ($rows as &$r) {
            $r['taken'] = (int) $r['taken'] > 0;
            $r['year'] = CompanyYearRules::yearOf((string) $r['version_fk']);
        }
        return $rows;
    }

    ### převzetí ###

    /**
     * (a) Převezme údaje o firmě z posledního ročníku, kdy vystavovala, do aktuálního ročníku. Vrací id nové firmy.
     *
     * @throws CompanyYearException
     */
    public function takeOverCompany(int $sourceCompanyId, string $loginName, bool $isAdmin): int {
        $source = $this->company($sourceCompanyId);
        if ($source === null) {
            throw new CompanyYearException('Firma nebyla nalezena.');
        }
        $reg = CompanyYearRules::normalizeRegistrationNumber($source['registration_number'] ?? null);
        if ($reg === null) {
            throw new CompanyYearException('Firma nemá vyplněné IČ – převzetí není možné. Obraťte se na organizátora veletrhu.');
        }
        if (!$isAdmin && !$this->isRepresentativeOfRegistration($loginName, $reg)) {
            throw new CompanyYearException('Nemáte oprávnění převzít údaje této firmy.');
        }
        $current = $this->currentVersion();
        if ($this->currentCompanyByRegistration($reg) !== null) {
            throw new CompanyYearException("Firma už v ročníku $current je – údaje byly převzaty dříve.");
        }
        $last = $this->lastExhibitedCompany($reg);
        if ($last === null || (int) $last['id'] !== $sourceCompanyId) {
            throw new CompanyYearException('Údaje lze převzít jen z posledního ročníku, kdy firma vystavovala.');
        }
        if (null !== $this->dao->row("SELECT 1 AS x FROM company WHERE name = :n AND version_fk = :v", ['n' => $source['name'], 'v' => $current])) {
            throw new CompanyYearException("V ročníku $current už je firma se stejným názvem. Obraťte se na organizátora veletrhu.");
        }

        return $this->dao->transaction(function () use ($source, $sourceCompanyId, $reg, $current, $loginName, $isAdmin) {
            $this->dao->exec("INSERT INTO company (name, presented_name, registration_number, version_fk, published, source_company_id)
                    VALUES (:n, :pn, :r, :v, 0, :s)",
                ['n' => $source['name'], 'pn' => $source['presented_name'] ?? null, 'r' => $reg, 'v' => $current, 's' => $sourceCompanyId]);   // I0b (#247)
            $newId = $this->dao->lastId();
            foreach (self::COMPANY_TABLES as $table) {
                $this->copyRows($table, 'company_id', $sourceCompanyId, $newId, ['id']);
            }
            $this->dao->exec("INSERT INTO representative (company_id, login_login_name)
                    SELECT :n, login_login_name FROM representative WHERE company_id = :s",
                ['n' => $newId, 's' => $sourceCompanyId]);
            if (!$isAdmin && !$this->isRepresentativeOf($loginName, $newId)) {
                // zástupce jiného ročníku téže firmy (podle IČ), který u zdrojové firmy není
                $this->dao->exec("INSERT INTO representative (company_id, login_login_name) VALUES (:c, :l)",
                    ['c' => $newId, 'l' => $loginName]);
            }
            return $newId;
        });
    }

    /**
     * (b) Převezme vybrané pozice firmy (podle IČ) z minulých ročníků do firmy aktuálního ročníku. Vrací počet převzatých.
     * Pozice už převzatá do aktuálního ročníku se přeskočí.
     *
     * @param list<int> $jobIds
     * @throws CompanyYearException
     */
    public function takeOverJobs(int $targetCompanyId, array $jobIds, string $loginName, bool $isAdmin): int {
        $target = $this->company($targetCompanyId);
        $current = $this->currentVersion();
        if ($target === null || (string) $target['version_fk'] !== $current) {
            throw new CompanyYearException("Pozice lze převzít jen do firmy ročníku $current.");
        }
        $reg = CompanyYearRules::normalizeRegistrationNumber($target['registration_number'] ?? null);
        if ($reg === null) {
            throw new CompanyYearException('Firma nemá vyplněné IČ – převzetí pozic není možné. Obraťte se na organizátora veletrhu.');
        }
        if (!$isAdmin && !$this->isRepresentativeOf($loginName, $targetCompanyId)) {
            throw new CompanyYearException('Nemáte oprávnění převzít pozice této firmy.');
        }
        $offered = [];
        foreach ($this->pastJobs($reg) as $job) {
            $offered[(int) $job['id']] = $job;
        }
        $ids = array_values(array_unique(array_map('intval', $jobIds)));
        if (!$ids) {
            throw new CompanyYearException('Vyberte alespoň jednu pozici.');
        }
        foreach ($ids as $id) {
            if (!isset($offered[$id])) {
                throw new CompanyYearException('Vybraná pozice nepatří k této firmě.');
            }
        }

        return $this->dao->transaction(function () use ($ids, $offered, $targetCompanyId) {
            $count = 0;
            foreach ($ids as $id) {
                if ($offered[$id]['taken']) {
                    continue;
                }
                $newJobId = $this->copyJob($id, $targetCompanyId);
                $this->dao->exec("INSERT INTO job_to_tag (job_id, job_tag_id) SELECT :n, job_tag_id FROM job_to_tag WHERE job_id = :s",
                    ['n' => $newJobId, 's' => $id]);
                $count++;
            }
            return $count;
        });
    }

    /**
     * Zveřejní nebo skryje firmu (zástupce firmy nebo administrátor).
     *
     * @throws CompanyYearException
     */
    public function setCompanyPublished(int $companyId, bool $published, string $loginName, bool $isAdmin): void {
        if ($this->company($companyId) === null) {
            throw new CompanyYearException('Firma nebyla nalezena.');
        }
        if (!$isAdmin && !$this->isRepresentativeOf($loginName, $companyId)) {
            throw new CompanyYearException('Nemáte oprávnění měnit zveřejnění této firmy.');
        }
        $this->dao->exec("UPDATE company SET published = :p WHERE id = :id", ['p' => $published ? 1 : 0, 'id' => $companyId]);
    }

    /**
     * IČ firmy (administrátor). $sameNameToo: stejné IČ dostanou i firmy téhož názvu v jiných ročnících, které IČ nemají.
     * Vrací počet upravených firem.
     *
     * @throws CompanyYearException
     */
    public function setRegistrationNumber(int $companyId, ?string $registrationNumber, bool $sameNameToo): int {
        $company = $this->company($companyId);
        if ($company === null) {
            throw new CompanyYearException('Firma nebyla nalezena.');
        }
        try {
            return $this->dao->transaction(function () use ($company, $companyId, $registrationNumber, $sameNameToo) {
                $count = $this->dao->exec("UPDATE company SET registration_number = :r WHERE id = :id",
                    ['r' => $registrationNumber, 'id' => $companyId]);
                if ($sameNameToo && $registrationNumber !== null) {
                    $count += $this->dao->exec("UPDATE company SET registration_number = :r
                            WHERE name = :n AND id <> :id AND registration_number IS NULL",
                        ['r' => $registrationNumber, 'n' => $company['name'], 'id' => $companyId]);
                }
                return max(1, $count);
            });
        } catch (\PDOException $e) {
            if (($e->errorInfo[1] ?? null) === 1062 || str_contains($e->getMessage(), 'Duplicate')) {
                throw new CompanyYearException('Firma s tímto IČ už ve stejném ročníku je.');
            }
            throw $e;
        }
    }

    ### kopie ###

    /** Zkopíruje řádky tabulky z jedné firmy do druhé – všechny sloupce kromě klíče a vyloučených (autoincrement). */
    private function copyRows(string $table, string $keyColumn, int $sourceId, int $targetId, array $exclude): void {
        $columns = array_values(array_diff($this->dao->columns($table), array_merge([$keyColumn], $exclude)));
        $list = $columns ? ', `' . implode('`, `', $columns) . '`' : '';
        $this->dao->exec("INSERT INTO `$table` (`$keyColumn`$list) SELECT :t$list FROM `$table` WHERE `$keyColumn` = :s",
            ['t' => $targetId, 's' => $sourceId]);
    }

    /** Kopie pozice do firmy aktuálního ročníku – nezveřejněná, se zdrojem převzetí. Vrací id nové pozice. */
    private function copyJob(int $sourceJobId, int $targetCompanyId): int {
        $columns = array_values(array_diff($this->dao->columns('job'), ['id', 'company_id', 'published', 'source_job_id']));
        $list = $columns ? ', `' . implode('`, `', $columns) . '`' : '';
        $this->dao->exec("INSERT INTO job (company_id, published, source_job_id$list) SELECT :c, 0, id$list FROM job WHERE id = :s",
            ['c' => $targetCompanyId, 's' => $sourceJobId]);
        return $this->dao->lastId();
    }
}
