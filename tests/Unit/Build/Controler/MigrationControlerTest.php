<?php

declare(strict_types=1);

namespace Test\Unit\Build\Controler;

use Build\Middleware\Build\Controler\MigrationControler;
use Build\Migration\MigrationRunner;
use Build\Migration\MigrationTarget;
use Build\Migration\ReleaseBaseline;
use Build\Migration\SchemaStructureDiff;
use Build\Migration\SchemaStructureMismatchException;
use PHPUnit\Framework\TestCase;
use Test\Unit\Build\Controler\Support\BuildControlerTestTrait;
use Test\Unit\Build\Migration\Support\SqliteRunnerFactory;

final class MigrationControlerTest extends TestCase
{
    use BuildControlerTestTrait;

    private SqliteRunnerFactory $sqlite;

    protected function setUp(): void
    {
        $this->sqlite = SqliteRunnerFactory::createEmpty();
    }

    protected function tearDown(): void
    {
        $this->sqlite->cleanup();
    }

    public function testStatusDryRunListsPendingWithoutApplying(): void
    {
        $this->sqlite->writeMigration(
            MigrationTarget::Red,
            '20260101000001_next.sql',
            'CREATE TABLE t_next (id INTEGER PRIMARY KEY);'
        );
        $ctrl = $this->controler();
        $this->bindHtmlReport($ctrl, 'POST', '/build/migrations/status');

        $html = $this->responseBody($ctrl->status($this->buildRequest(['target' => 'red'])));

        $this->assertStringContainsString('Stav migrací — red', $html);
        $this->assertStringContainsString('Stav: bez baseline', $html);
        $this->assertStringContainsString('20260101000001_next', $html);
        $tables = $this->sqlite->pdo->query(
            "SELECT name FROM sqlite_master WHERE type='table' AND name='t_next'"
        )->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertSame([], $tables);
    }

    public function testDefaultTargetIsRedWhenBodyMissing(): void
    {
        $ctrl = $this->controler();
        $this->bindHtmlReport($ctrl, 'POST', '/build/migrations/status');

        $html = $this->responseBody($ctrl->status($this->buildRequest(null)));

        $this->assertStringContainsString('Stav migrací — red', $html);
    }

    public function testBaselineThenMigrateAppliesPending(): void
    {
        $this->sqlite->writeMigration(
            MigrationTarget::Events,
            '20250101000001_old.sql',
            'CREATE TABLE t_old (id INTEGER PRIMARY KEY);'
        );
        $this->sqlite->writeMigration(
            MigrationTarget::Events,
            '20260101000001_next.sql',
            'CREATE TABLE t_next (id INTEGER PRIMARY KEY);'
        );
        $ctrl = $this->controler();

        $this->bindHtmlReport($ctrl, 'POST', '/build/migrations/baseline');
        $baselineHtml = $this->responseBody($ctrl->baseline($this->buildRequest([
            'target' => 'events',
            'release' => ReleaseBaseline::PRODUCTION,
        ])));
        $this->assertStringContainsString('Baseline 2025 — events', $baselineHtml);
        $this->assertStringContainsString('2025', $baselineHtml);

        $this->bindHtmlReport($ctrl, 'POST', '/build/migrations/migrate');
        $migrateHtml = $this->responseBody($ctrl->migrate($this->buildRequest(['target' => 'events'])));
        $this->assertStringContainsString('Migrace dokončena — events', $migrateHtml);
        $this->assertStringContainsString('20260101000001_next', $migrateHtml);

        $tables = $this->sqlite->pdo->query(
            "SELECT name FROM sqlite_master WHERE type='table' AND name IN ('t_old','t_next') ORDER BY name"
        )->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertSame(['t_next'], $tables);

        $again = $this->responseBody($ctrl->migrate($this->buildRequest(['target' => 'events'])));
        $this->assertStringContainsString('Žádné pending migrace', $again);
    }

    public function testBaselineWhenMarkerAlreadyPresent(): void
    {
        $ctrl = $this->controler();
        $this->bindHtmlReport($ctrl, 'POST', '/build/migrations/baseline');
        $ctrl->baseline($this->buildRequest(['target' => 'auth', 'release' => '2025']));
        $html = $this->responseBody($ctrl->baseline($this->buildRequest(['target' => 'auth'])));

        $this->assertStringContainsString('Marker už v žurnálu byl', $html);
    }

    public function testInvalidTargetThrows(): void
    {
        $ctrl = $this->controler();
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Neplatný target migrace');
        $ctrl->status($this->buildRequest(['target' => 'jina']));
    }

    public function testInvalidReleaseThrows(): void
    {
        $ctrl = $this->controler();
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Release baseline musí být rok YYYY');
        $ctrl->baseline($this->buildRequest(['target' => 'red', 'release' => '2025-01']));
    }

    public function testStructureMismatchReturnsBlockingHtml(): void
    {
        $ctrl = $this->controler(throwMismatch: true);
        $this->bindHtmlReport($ctrl, 'POST', '/build/migrations/status');
        $html = $this->responseBody($ctrl->status($this->buildRequest(['target' => 'red'])));

        $this->assertStringContainsString('Blokováno — struktura DB ≠ baseline dump', $html);
        $this->assertStringContainsString('najdisi.sql', $html);
    }

    public function testMigrateStructureMismatchReturnsBlockingHtml(): void
    {
        $ctrl = $this->controler(throwMismatch: true);
        $this->bindHtmlReport($ctrl, 'POST', '/build/migrations/migrate');
        $html = $this->responseBody($ctrl->migrate($this->buildRequest(['target' => 'auth'])));

        $this->assertStringContainsString('Blokováno', $html);
    }

    private function controler(bool $throwMismatch = false): MigrationControler
    {
        $runner = $this->sqlite->runner();
        $ctrl = new class (
            $this->createStub(\Status\Model\Repository\StatusSecurityRepo::class),
            $this->createStub(\Status\Model\Repository\StatusFlashRepo::class),
            $this->presentationRepo(),
            $runner,
            $throwMismatch,
        ) extends MigrationControler {
            public function __construct(
                $security,
                $flash,
                $presentation,
                private readonly MigrationRunner $injected,
                private readonly bool $throwMismatch,
            ) {
                parent::__construct($security, $flash, $presentation);
            }

            protected function createRunner(MigrationTarget $target): MigrationRunner
            {
                if ($this->throwMismatch) {
                    throw new SchemaStructureMismatchException(
                        $target,
                        new SchemaStructureDiff(['chybí tabulka `menu_item`']),
                        '/tmp/najdisi.sql',
                    );
                }

                return $this->injected;
            }
        };

        return $ctrl;
    }

    private function presentationRepo(): \Status\Model\Repository\StatusPresentationRepo
    {
        $presentation = $this->createStub(\Status\Model\Entity\PresentationInterface::class);
        $presentation->method('getLanguageCode')->willReturn('cs');
        $repo = $this->createStub(\Status\Model\Repository\StatusPresentationRepo::class);
        $repo->method('getClone')->willReturn($presentation);

        return $repo;
    }
}
