<?php

declare(strict_types=1);

namespace Test\Unit\Build\Migration\Support;

use PDO;
use PDOStatement;

/**
 * PDO double pro DatabaseRebuilder::dropAllTables — SQLite neumí SET FOREIGN_KEY_CHECKS.
 */
final class RecordingDropPdo extends PDO
{
    /** @var list<string> */
    public array $executed = [];

    /**
     * @param list<string> $tables
     * @param list<string> $views
     */
    public function __construct(
        private readonly array $tables,
        private readonly array $views,
    ) {
        parent::__construct('sqlite::memory:');
        $this->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function exec(string $statement): int|false
    {
        if (preg_match('/^(SET |DROP )/i', $statement) === 1) {
            $this->executed[] = $statement;

            return 0;
        }

        return parent::exec($statement);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $names = str_contains(strtolower($query), 'information_schema.views')
            ? $this->views
            : $this->tables;
        parent::exec('CREATE TABLE IF NOT EXISTS drop_names (table_name TEXT)');
        parent::exec('DELETE FROM drop_names');
        $insert = parent::prepare('INSERT INTO drop_names (table_name) VALUES (:n)');
        foreach ($names as $name) {
            $insert->execute(['n' => $name]);
        }

        // DatabaseRebuilder binduje :db — dummy podmínka, ať SQLite execute nespadne.
        return parent::prepare('SELECT table_name FROM drop_names WHERE :db IS NOT NULL OR :db IS NULL');
    }
}
