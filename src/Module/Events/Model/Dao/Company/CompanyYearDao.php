<?php

namespace Events\Model\Dao\Company;

use Events\Model\Dao\Lottery\LotteryQueryTrait;
use Pes\Model\Dao\DaoAutoincrementTrait;
use Pes\Model\Dao\DaoEditAbstract;
use Pes\Model\Dao\DaoEditAutoincrementKeyInterface;

/**
 * I0 (#181): dotazy pro převzetí firmy a pozic do nového ročníku (kopie stromu dat firmy v jedné transakci).
 * Tabulka company; ostatní tabulky stromu (company_*, job, job_to_tag, representative) přes rows()/exec().
 * Deklarovaná odchylka ADR 001 (Dao + služba s poli, jako D1, R1) – entity Company se používají jinde beze změny.
 * Zadání docs/vp/zadani/I0.md.
 */
class CompanyYearDao extends DaoEditAbstract implements DaoEditAutoincrementKeyInterface {

    use DaoAutoincrementTrait;
    use LotteryQueryTrait;

    public function getAutoincrementFieldName() {
        return 'id';
    }

    public function getPrimaryKeyAttributes(): array {
        return ['id'];
    }

    public function getAttributes(): array {
        return ['id', 'name', 'registration_number', 'version_fk', 'published', 'source_company_id'];
    }

    public function getTableName(): string {
        return 'company';
    }

    /**
     * Sloupce tabulky (SHOW COLUMNS) – kopie řádků přenese i sloupce přidané později migracemi.
     *
     * @return list<string>
     */
    public function columns(string $table): array {
        if (!preg_match('/^[a-z_]+$/', $table)) {
            throw new \InvalidArgumentException("Neplatný název tabulky '$table'.");
        }
        return array_map(fn(array $r) => (string) ($r['Field'] ?? $r['field'] ?? reset($r)), $this->rows("SHOW COLUMNS FROM `$table`"));
    }
}
