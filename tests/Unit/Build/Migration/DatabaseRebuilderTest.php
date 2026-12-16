<?php

declare(strict_types=1);

namespace Test\Unit\Build\Migration;

use Build\Migration\DatabaseRebuilder;
use Build\Migration\MigrationConnectionFactory;
use Build\Migration\MigrationTarget;
use PDO;
use Pes\Database\Handler\HandlerInterface;
use Pes\Database\Manipulator\Manipulator;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Site\Common\ActiveSite;
use Site\ConfigurationCache;
use Test\Unit\Build\Migration\Support\RecordingDropPdo;
use Test\Unit\Build\Migration\Support\SqliteRunnerFactory;

final class DatabaseRebuilderTest extends TestCase
{
    private SqliteRunnerFactory $sqlite;
    private string $projectRoot;

    protected function setUp(): void
    {
        ActiveSite::force('NajdiSi');
        ConfigurationCache::resetCache();
        $this->sqlite = SqliteRunnerFactory::createEmpty();
        $this->projectRoot = sys_get_temp_dir() . '/grafia-t2-rebuild-' . uniqid('', true);
        mkdir($this->projectRoot, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->sqlite->cleanup();
        $this->removeTree($this->projectRoot);
        ActiveSite::reset();
        ConfigurationCache::resetCache();
    }

    public function testMissingBaselineDumpFailsBeforeDrop(): void
    {
        $factory = $this->createStub(MigrationConnectionFactory::class);
        $factory->method('createManipulator')->willThrowException(
            new RuntimeException('createManipulator se při chybějícím dumpu nesmí volat')
        );
        $factory->method('databaseName')->willThrowException(
            new RuntimeException('databaseName se při chybějícím dumpu nesmí volat')
        );

        $rebuilder = new DatabaseRebuilder($factory, $this->projectRoot);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Chybí baseline dump');
        $rebuilder->rebuild(MigrationTarget::Events);
    }

    public function testEmptyDumpAfterSanitizeFails(): void
    {
        $this->writeDump(MigrationTarget::Red, "-- jen komentar\n");
        $pdo = new RecordingDropPdo([], []);
        $imported = [];
        $factory = $this->factory($pdo, $imported);

        $rebuilder = new DatabaseRebuilder($factory, $this->projectRoot);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('prázdný po sanitizaci');
        $rebuilder->rebuild(MigrationTarget::Red);
    }

    public function testRebuildDropsImportsBaselinesAndMigratesPending(): void
    {
        $this->writeDump(
            MigrationTarget::Events,
            "CREATE TABLE company (id INTEGER PRIMARY KEY);\n"
        );
        $this->sqlite->writeMigration(
            MigrationTarget::Events,
            '20260101000001_next.sql',
            'CREATE TABLE t_next (id INTEGER PRIMARY KEY);'
        );

        $pdo = new RecordingDropPdo(['company', 'schema_migrations'], ['pocet_pozic']);
        $imported = [];
        $factory = $this->factory($pdo, $imported);

        $result = (new DatabaseRebuilder($factory, $this->projectRoot))->rebuild(MigrationTarget::Events);

        $this->assertSame('events', $result['target']);
        $this->assertSame('events', $result['database']);
        $this->assertSame(['company', 'schema_migrations'], $result['dropped_tables']);
        $this->assertContains('DROP TABLE IF EXISTS `company`', $pdo->executed);
        $this->assertContains('DROP VIEW IF EXISTS `pocet_pozic`', $pdo->executed);
        $this->assertNotSame([], $imported);
        $this->assertStringContainsString('CREATE TABLE company', $imported[0]);
        $this->assertSame(['2025'], $result['baseline']);
        $this->assertSame(['20260101000001_next'], $result['migrated']);
        $this->assertSame([], $result['pending_after']);
    }

    public function testRebuildEscapesBackticksInTableNames(): void
    {
        $this->writeDump(MigrationTarget::Auth, "CREATE TABLE login (id INTEGER PRIMARY KEY);\n");
        $pdo = new RecordingDropPdo(['we`ird'], []);
        $imported = [];
        $factory = $this->factory($pdo, $imported, 'single_login');

        (new DatabaseRebuilder($factory, $this->projectRoot))->rebuild(MigrationTarget::Auth);

        $this->assertContains('DROP TABLE IF EXISTS `we``ird`', $pdo->executed);
    }

    /**
     * @param list<string> $imported
     */
    private function factory(PDO $pdo, array &$imported, string $dbName = 'events'): MigrationConnectionFactory
    {
        $handler = new class ($pdo) implements HandlerInterface {
            public function __construct(private PDO $connection)
            {
            }

            public function getInstanceInfo()
            {
                return 't2-fake';
            }

            public function getSchemaName(): string
            {
                return 'events';
            }

            public function getDatabaseHandlerErrorInfo(): string
            {
                return '';
            }
        };

        $manipulator = $this->createStub(Manipulator::class);
        $manipulator->method('getHandler')->willReturn($handler);
        $manipulator->method('executeSequence')->willReturnCallback(
            static function (string $sql) use (&$imported): void {
                $imported[] = $sql;
            }
        );

        $runner = $this->sqlite->runner();

        return new class ($dbName, $manipulator, $runner) extends MigrationConnectionFactory {
            public function __construct(
                private readonly string $dbName,
                private readonly Manipulator $manipulator,
                private readonly \Build\Migration\MigrationRunner $runner,
            ) {
                parent::__construct();
            }

            public function databaseName(MigrationTarget $target): string
            {
                return $this->dbName;
            }

            public function createManipulator(MigrationTarget $target): Manipulator
            {
                return $this->manipulator;
            }

            public function createRunner(
                MigrationTarget $target,
                bool $bypassStructureGate = false
            ): \Build\Migration\MigrationRunner {
                return $this->runner;
            }
        };
    }

    private function writeDump(MigrationTarget $target, string $sql): void
    {
        $file = \Build\Migration\SiteMigrationLayout::baselineFilePath($target, $this->projectRoot);
        $dir = dirname($file);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents($file, $sql);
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
