<?php

declare(strict_types=1);

namespace Test\Unit\Build\Migration\Support;

use Build\Migration\MigrationJournal;
use Build\Migration\MigrationRunner;
use Build\Migration\MigrationScanner;
use Build\Migration\MigrationTarget;
use Build\Migration\PdoSqlExecutor;
use PDO;

/**
 * MigrationRunner nad SQLite a dočasným adresářem migrací — unit testy bez MySQL.
 */
final class SqliteRunnerFactory
{
    public function __construct(
        public readonly string $tmpRoot,
        public readonly PDO $pdo,
    ) {
    }

    public static function createEmpty(): self
    {
        $tmpRoot = sys_get_temp_dir() . '/grafia-t2-' . uniqid('', true);
        mkdir($tmpRoot . '/red', 0777, true);
        mkdir($tmpRoot . '/auth', 0777, true);
        mkdir($tmpRoot . '/events', 0777, true);

        return new self($tmpRoot, new PDO('sqlite::memory:'));
    }

    public function writeMigration(MigrationTarget $target, string $versionFile, string $sql): void
    {
        file_put_contents($this->tmpRoot . '/' . $target->value . '/' . $versionFile, $sql);
    }

    public function runner(): MigrationRunner
    {
        return new MigrationRunner(
            new MigrationScanner($this->tmpRoot),
            new MigrationJournal($this->pdo),
            new PdoSqlExecutor($this->pdo),
        );
    }

    public function cleanup(): void
    {
        $this->removeTree($this->tmpRoot);
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($dir);
    }
}
