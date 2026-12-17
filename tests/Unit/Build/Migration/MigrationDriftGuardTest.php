<?php

declare(strict_types=1);

namespace Test\Unit\Build\Migration;

use Build\Migration\MigrationConnectionFactory;
use Build\Migration\MigrationDriftGuard;
use Build\Migration\MigrationDriftReport;
use Build\Migration\MigrationDriftStatus;
use Build\Migration\MigrationRunner;
use Build\Migration\MigrationTarget;
use Build\Migration\ReleaseBaseline;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Test\Unit\Build\Migration\Support\SqliteRunnerFactory;

final class MigrationDriftGuardTest extends TestCase
{
    private SqliteRunnerFactory $sqlite;

    protected function setUp(): void
    {
        $this->sqlite = SqliteRunnerFactory::createEmpty();
        MigrationDriftGuard::reset();
        $this->forgetCache();
    }

    protected function tearDown(): void
    {
        $this->sqlite->cleanup();
        MigrationDriftGuard::reset();
        $this->forgetCache();
    }

    public function testEvaluateOkReportsYieldNoMessages(): void
    {
        $ok = new MigrationDriftReport(MigrationTarget::Red, MigrationDriftStatus::Ok, [], [], ['2025']);
        $this->assertSame([], MigrationDriftGuard::evaluate([$ok], true));
        $this->assertSame([], MigrationDriftGuard::evaluate([$ok], false));
    }

    public function testEvaluateBehindFailsOnProductionAndWarnsOnDev(): void
    {
        $behind = new MigrationDriftReport(
            MigrationTarget::Events,
            MigrationDriftStatus::Behind,
            ['20260101000001_next'],
            [],
            ['2025']
        );

        $dev = MigrationDriftGuard::evaluate([$behind], false);
        $this->assertCount(1, $dev);
        $this->assertStringContainsString('behind', $dev[0]);
        $this->assertStringContainsString('--target=events', $dev[0]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Migration drift');
        MigrationDriftGuard::evaluate([$behind], true);
    }

    public function testEvaluateDivergedIsAheadAndBehind(): void
    {
        $report = new MigrationDriftReport(
            MigrationTarget::Auth,
            MigrationDriftStatus::Diverged,
            ['20260101000001_next'],
            ['20260315000001_orphan'],
            []
        );
        $this->assertTrue($report->isAhead());
        $this->assertTrue($report->isBehind());
        $this->assertFalse($report->isOk());
        $this->assertStringContainsString('diverged', $report->summary());
    }

    public function testCheckOnceUsesInjectedFactoryAndCaches(): void
    {
        $this->sqlite->writeMigration(
            MigrationTarget::Red,
            '20260101000001_next.sql',
            'CREATE TABLE t_next (id INTEGER PRIMARY KEY);'
        );
        $runner = $this->sqlite->runner();
        $runner->baseline(MigrationTarget::Red, ReleaseBaseline::PRODUCTION);

        $factory = $this->sqliteFactory($runner);
        $first = MigrationDriftGuard::checkOnce($factory);
        $this->assertNotSame([], $first);
        $this->assertTrue(
            (bool) array_filter($first, static fn (string $m): bool => str_contains($m, 'behind') || str_contains($m, 'events') || str_contains($m, 'auth') || str_contains($m, 'red'))
        );

        $second = MigrationDriftGuard::checkOnce($factory);
        $this->assertSame($first, $second);
    }

    public function testCheckOnceReadsFileCacheAfterResetOfProcessFlag(): void
    {
        $runner = $this->sqlite->runner();
        foreach (MigrationTarget::all() as $target) {
            $runner->baseline($target, ReleaseBaseline::PRODUCTION);
        }
        $factory = $this->sqliteFactory($runner);
        $messages = MigrationDriftGuard::checkOnce($factory);

        MigrationDriftGuard::reset();
        $cached = MigrationDriftGuard::checkOnce($factory);
        $this->assertSame($messages, $cached);
    }

    public function testCheckOnceNonProdSwallowsConnectionFailure(): void
    {
        $factory = new class extends MigrationConnectionFactory {
            public function createRunner(MigrationTarget $target, bool $bypassStructureGate = false): MigrationRunner
            {
                throw new RuntimeException('DB neběží');
            }
        };

        $messages = MigrationDriftGuard::checkOnce($factory);
        $this->assertContains('DB neběží', $messages);
    }

    public function testDetectorScanAllTargetsOkWhenBaselinedAndMigrated(): void
    {
        $runner = $this->sqlite->runner();
        foreach (MigrationTarget::all() as $target) {
            $runner->baseline($target, ReleaseBaseline::PRODUCTION);
            $runner->migrate($target);
        }
        $reports = (new \Build\Migration\MigrationDriftDetector($runner))->detectMany();
        $this->assertCount(3, $reports);
        foreach ($reports as $report) {
            $this->assertTrue($report->isOk(), $report->summary());
        }
    }

    private function sqliteFactory(MigrationRunner $runner): MigrationConnectionFactory
    {
        return new class ($runner) extends MigrationConnectionFactory {
            public function __construct(private readonly MigrationRunner $runner)
            {
                parent::__construct();
            }

            public function createRunner(MigrationTarget $target, bool $bypassStructureGate = false): MigrationRunner
            {
                return $this->runner;
            }
        };
    }

    private function forgetCache(): void
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'grafia-migration-drift-cache.json';
        if (is_file($path)) {
            unlink($path);
        }
    }
}
