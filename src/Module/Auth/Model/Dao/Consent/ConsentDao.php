<?php

namespace Auth\Model\Dao\Consent;

use Pes\Model\Dao\DaoEditAbstract;
use Pes\Model\Dao\DaoEditKeyDbVerifiedInterface;

/**
 * C1 (#263): souhlasy – evidence kroků (consent_event) a naplánované smazání (consent_deletion).
 * Tabulka Dao je consent_deletion; ostatní přes rows()/exec(). Odchylka ADR 001 (Dao + služba s poli, jako B1, D1).
 */
class ConsentDao extends DaoEditAbstract implements DaoEditKeyDbVerifiedInterface {

    public function getPrimaryKeyAttributes(): array {
        return ['login_name_fk'];
    }

    public function getAttributes(): array {
        return ['login_name_fk', 'reason', 'due', 'data_mailed', 'cancelled', 'done', 'created'];
    }

    public function getTableName(): string {
        return 'consent_deletion';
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
