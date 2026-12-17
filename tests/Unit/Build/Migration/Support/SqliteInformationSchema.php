<?php

declare(strict_types=1);

namespace Test\Unit\Build\Migration\Support;

use PDO;

/**
 * SQLite in-memory náhrada information_schema pro LiveSchemaStructureReader (bez MySQL).
 */
final class SqliteInformationSchema
{
    public readonly PDO $pdo;

    public function __construct()
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec('ATTACH \':memory:\' AS information_schema');
        $this->pdo->exec(
            'CREATE TABLE information_schema.TABLES (
                TABLE_NAME TEXT, ENGINE TEXT, TABLE_COLLATION TEXT,
                TABLE_SCHEMA TEXT, TABLE_TYPE TEXT
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE information_schema.COLUMNS (
                COLUMN_NAME TEXT, COLUMN_TYPE TEXT, IS_NULLABLE TEXT, COLUMN_DEFAULT TEXT,
                EXTRA TEXT, CHARACTER_SET_NAME TEXT, COLLATION_NAME TEXT,
                TABLE_SCHEMA TEXT, TABLE_NAME TEXT, ORDINAL_POSITION INTEGER
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE information_schema.STATISTICS (
                INDEX_NAME TEXT, NON_UNIQUE INTEGER, INDEX_TYPE TEXT, COLUMN_NAME TEXT,
                SEQ_IN_INDEX INTEGER, TABLE_SCHEMA TEXT, TABLE_NAME TEXT
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE information_schema.REFERENTIAL_CONSTRAINTS (
                CONSTRAINT_NAME TEXT, UPDATE_RULE TEXT, DELETE_RULE TEXT,
                CONSTRAINT_SCHEMA TEXT, TABLE_NAME TEXT
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE information_schema.KEY_COLUMN_USAGE (
                CONSTRAINT_SCHEMA TEXT, CONSTRAINT_NAME TEXT, TABLE_NAME TEXT,
                COLUMN_NAME TEXT, REFERENCED_TABLE_NAME TEXT, REFERENCED_COLUMN_NAME TEXT,
                ORDINAL_POSITION INTEGER
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE information_schema.VIEWS (
                TABLE_NAME TEXT, VIEW_DEFINITION TEXT, TABLE_SCHEMA TEXT
            )'
        );
    }

    public function addTable(
        string $schema,
        string $name,
        string $engine = 'InnoDB',
        string $collation = 'utf8mb4_general_ci',
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO information_schema.TABLES
             (TABLE_NAME, ENGINE, TABLE_COLLATION, TABLE_SCHEMA, TABLE_TYPE)
             VALUES (:n, :e, :c, :s, \'BASE TABLE\')'
        );
        $stmt->execute(['n' => $name, 'e' => $engine, 'c' => $collation, 's' => $schema]);
    }

    public function addColumn(
        string $schema,
        string $table,
        string $name,
        string $type,
        string $nullable = 'NO',
        ?string $default = null,
        string $extra = '',
        int $position = 1,
        ?string $charset = 'utf8mb4',
        ?string $collation = 'utf8mb4_general_ci',
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO information_schema.COLUMNS
             (COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA,
              CHARACTER_SET_NAME, COLLATION_NAME, TABLE_SCHEMA, TABLE_NAME, ORDINAL_POSITION)
             VALUES (:n, :t, :nul, :d, :x, :cs, :col, :s, :tbl, :p)'
        );
        $stmt->execute([
            'n' => $name,
            't' => $type,
            'nul' => $nullable,
            'd' => $default,
            'x' => $extra,
            'cs' => $charset,
            'col' => $collation,
            's' => $schema,
            'tbl' => $table,
            'p' => $position,
        ]);
    }

    public function addIndex(
        string $schema,
        string $table,
        string $index,
        string $column,
        int $nonUnique = 0,
        string $indexType = 'BTREE',
        int $seq = 1,
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO information_schema.STATISTICS
             (INDEX_NAME, NON_UNIQUE, INDEX_TYPE, COLUMN_NAME, SEQ_IN_INDEX, TABLE_SCHEMA, TABLE_NAME)
             VALUES (:i, :u, :t, :c, :q, :s, :tbl)'
        );
        $stmt->execute([
            'i' => $index,
            'u' => $nonUnique,
            't' => $indexType,
            'c' => $column,
            'q' => $seq,
            's' => $schema,
            'tbl' => $table,
        ]);
    }

    public function addForeignKey(
        string $schema,
        string $table,
        string $constraint,
        string $column,
        string $refTable,
        string $refColumn,
        string $onUpdate = 'RESTRICT',
        string $onDelete = 'CASCADE',
        int $ordinal = 1,
    ): void {
        $rc = $this->pdo->prepare(
            'INSERT INTO information_schema.REFERENTIAL_CONSTRAINTS
             (CONSTRAINT_NAME, UPDATE_RULE, DELETE_RULE, CONSTRAINT_SCHEMA, TABLE_NAME)
             VALUES (:n, :u, :d, :s, :t)'
        );
        $rc->execute(['n' => $constraint, 'u' => $onUpdate, 'd' => $onDelete, 's' => $schema, 't' => $table]);
        $kcu = $this->pdo->prepare(
            'INSERT INTO information_schema.KEY_COLUMN_USAGE
             (CONSTRAINT_SCHEMA, CONSTRAINT_NAME, TABLE_NAME, COLUMN_NAME,
              REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME, ORDINAL_POSITION)
             VALUES (:s, :n, :t, :c, :rt, :rc, :o)'
        );
        $kcu->execute([
            's' => $schema,
            'n' => $constraint,
            't' => $table,
            'c' => $column,
            'rt' => $refTable,
            'rc' => $refColumn,
            'o' => $ordinal,
        ]);
    }

    public function addView(string $schema, string $name, string $definition): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO information_schema.VIEWS (TABLE_NAME, VIEW_DEFINITION, TABLE_SCHEMA)
             VALUES (:n, :d, :s)'
        );
        $stmt->execute(['n' => $name, 'd' => $definition, 's' => $schema]);
    }
}
