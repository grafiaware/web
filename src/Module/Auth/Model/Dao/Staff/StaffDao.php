<?php

namespace Auth\Model\Dao\Staff;

use Pes\Model\Dao\DaoEditAbstract;
use Pes\Model\Dao\DaoEditKeyDbVerifiedInterface;

/**
 * B1 (#234): obsluha veletrhu – stanoviště (staff_station), jména obsluhy (staff_person), kartičky (login_token, purpose
 * staff_card) a účty stanovišť (login, credentials). Tabulka Dao je staff_station; ostatní přes rows()/exec().
 * Deklarovaná odchylka ADR 001 (Dao + služba s poli, jako D1). Zadání docs/vp/zadani/B1.md.
 */
class StaffDao extends DaoEditAbstract implements DaoEditKeyDbVerifiedInterface {

    public function getPrimaryKeyAttributes(): array {
        return ['login_name_fk'];
    }

    public function getAttributes(): array {
        return ['login_name_fk', 'name', 'kind', 'active', 'created'];
    }

    public function getTableName(): string {
        return 'staff_station';
    }

    /** @return list<array<string, mixed>> */
    public function rows(string $sql, array $params = []): array {
        $stmt = $this->bind($sql, $params);
        $stmt->execute();
        $ret = [];
        foreach ($stmt->fetchAll() as $row) {
            $ret[] = $row instanceof \ArrayObject ? $row->getArrayCopy() : (array) $row;
        }
        return $ret;
    }

    public function row(string $sql, array $params = []): ?array {
        return $this->rows($sql, $params)[0] ?? null;
    }

    public function exec(string $sql, array $params = []): int {
        $stmt = $this->bind($sql, $params);
        $stmt->execute();
        return $stmt->rowCount();
    }

    public function lastId(): int {
        return (int) $this->dbHandler->lastInsertId();
    }

    public function transaction(callable $work): mixed {
        if ($this->dbHandler->inTransaction()) {
            return $work();
        }
        $this->dbHandler->beginTransaction();
        try {
            $ret = $work();
            $this->dbHandler->commit();
            return $ret;
        } catch (\Throwable $e) {
            $this->dbHandler->rollBack();
            throw $e;
        }
    }

    private function bind(string $sql, array $params): \PDOStatement {
        $stmt = $this->getPreparedStatement($sql);
        foreach ($params as $name => $value) {
            $stmt->bindValue(':' . $name, $value, $value === null ? \PDO::PARAM_NULL : (is_int($value) ? \PDO::PARAM_INT : \PDO::PARAM_STR));
        }
        return $stmt;
    }
}
