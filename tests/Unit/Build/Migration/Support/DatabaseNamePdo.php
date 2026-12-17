<?php

declare(strict_types=1);

namespace Test\Unit\Build\Migration\Support;

use PDO;
use PDOStatement;

/**
 * Přesměruje prepare na SQLite information_schema a SELECT DATABASE() vrátí zadané jméno.
 */
final class DatabaseNamePdo extends PDO
{
    public function __construct(
        private readonly PDO $inner,
        private readonly string $database,
    ) {
        parent::__construct('sqlite::memory:');
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if (stripos($query, 'DATABASE()') !== false) {
            $stmt = parent::query('SELECT ' . $this->quote($this->database));

            return $stmt;
        }

        return $this->inner->query($query, $fetchMode ?? PDO::FETCH_BOTH, ...$fetchModeArgs);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return $this->inner->prepare($query, $options);
    }
}
