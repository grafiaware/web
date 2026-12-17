<?php

declare(strict_types=1);

namespace Test\Unit\Build\Controler;

use Build\Middleware\Build\Controler\DatabaseControler;
use PDO;
use Pes\Database\Manipulator\Manipulator;
use Pes\Database\Statement\Statement;
use Pes\Database\Statement\StatementInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Test\Unit\Build\Controler\Support\BuildControlerTestTrait;

final class DatabaseControlerTest extends TestCase
{
    use BuildControlerTestTrait;

    public function testListConfigPrintsParamsAndFactoryValues(): void
    {
        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')->willReturnCallback(static fn (string $id) => 'hodnota-' . $id);

        $ctrl = $this->makeBuildControler(DatabaseControler::class, $container);
        $this->bindHtmlReport($ctrl, 'POST', '/build/listconfig');
        $html = $this->responseBody($ctrl->listConfig($this->buildRequest([])));

        $this->assertStringContainsString('<h3>Params</h3>', $html);
        $this->assertStringContainsString('<h3>Factories values</h3>', $html);
        $this->assertStringContainsString('build.config.drop', $html);
    }

    public function testDropDbRunsDropTemplateOnManipulator(): void
    {
        $sql = [];
        $manipulator = $this->recordingManipulator($sql);
        $ctrl = $this->makeBuildControler(DatabaseControler::class, $this->mapContainer([
            'manipulator_for_drop_database' => $manipulator,
            'build.config.drop' => ['database' => '`najdisi`'],
        ]));
        $this->bindHtmlReport($ctrl, 'POST', '/build/dropdb');
        $html = $this->responseBody($ctrl->dropDb());

        $this->assertNotSame([], $sql);
        $this->assertStringContainsString('DROP DATABASE IF EXISTS `najdisi`', $sql[0]);
        $this->assertStringContainsString('Záznam o smazání databáze', $html);
        $this->assertStringContainsString('Vykonán krok', $html);
    }

    public function testCreateDbRunsCreateTemplate(): void
    {
        $sql = [];
        $manipulator = $this->recordingManipulator($sql);
        $ctrl = $this->makeBuildControler(DatabaseControler::class, $this->mapContainer([
            'manipulator_for_create_database' => $manipulator,
            'build.config.createdb' => ['database' => '`najdisi`'],
        ]));
        $this->bindHtmlReport($ctrl, 'POST', '/build/createdb');
        $html = $this->responseBody($ctrl->createDb());

        $this->assertStringContainsString('CREATE DATABASE `najdisi`', $sql[0]);
        $this->assertStringContainsString('Záznam o vytvoření databáze', $html);
    }

    public function testDropDbRecordsExecutorErrorInReport(): void
    {
        $manipulator = $this->createStub(Manipulator::class);
        $manipulator->method('executeSequence')->willThrowException(new \RuntimeException('nelze smazat DB'));
        $ctrl = $this->makeBuildControler(DatabaseControler::class, $this->mapContainer([
            'manipulator_for_drop_database' => $manipulator,
            'build.config.drop' => ['database' => '`najdisi`'],
        ]));
        $this->bindHtmlReport($ctrl, 'POST', '/build/dropdb');
        $html = $this->responseBody($ctrl->dropDb());

        $this->assertStringContainsString('Výjimka:', $html);
        $this->assertStringContainsString('nelze smazat DB', $html);
    }

    public function testDropUsersRunsBothTemplates(): void
    {
        $sql = [];
        $manipulator = $this->recordingManipulator($sql);
        $ctrl = $this->makeBuildControler(DatabaseControler::class, $this->mapContainer([
            'manipulator_for_create_database' => $manipulator,
            'build.config.createdropusers.everyone' => [
                'everyone_user' => '`najdisi_everyone`',
                'host' => '`localhost`',
            ],
            'build.config.createdropusers.granted' => [
                'authenticated_user' => '`najdisi_auth`',
                'administrator_user' => '`najdisi_admin`',
                'host' => '`localhost`',
            ],
        ]));
        $this->bindHtmlReport($ctrl, 'POST', '/build/dropusers');
        $html = $this->responseBody($ctrl->dropUsers());

        $joined = implode("\n", $sql);
        $this->assertStringContainsString('DROP USER `najdisi_everyone`@`localhost`', $joined);
        $this->assertStringContainsString('DROP USER `najdisi_auth`@`localhost`', $joined);
        $this->assertStringContainsString('Záznam o smazání uživatelů', $html);
    }

    public function testCreateUsersRunsGrantedTemplates(): void
    {
        $sql = [];
        $manipulator = $this->recordingManipulator($sql);
        $ctrl = $this->makeBuildControler(DatabaseControler::class, $this->mapContainer([
            'manipulator_for_create_database' => $manipulator,
            'build.config.createdropusers.everyone' => [
                'everyone_user' => '`najdisi_everyone`',
                'everyone_password' => 'tajne',
                'host' => '`localhost`',
                'database' => '`najdisi`',
            ],
            'build.config.createdropusers.granted' => [
                'authenticated_user' => '`najdisi_auth`',
                'authenticated_password' => 'tajne',
                'administrator_user' => '`najdisi_admin`',
                'administrator_password' => 'tajne',
                'host' => '`localhost`',
                'database' => '`najdisi`',
            ],
        ]));
        $this->bindHtmlReport($ctrl, 'POST', '/build/createusers');
        $html = $this->responseBody($ctrl->createUsers());

        $joined = implode("\n", $sql);
        $this->assertStringContainsString('CREATE USER `najdisi_everyone`@`localhost`', $joined);
        $this->assertStringContainsString('CREATE USER `najdisi_auth`@`localhost`', $joined);
        $this->assertStringContainsString('Záznam o vytvoření uživatelů', $html);
    }

    public function testDropTablesDropsViewsThenTables(): void
    {
        $sql = [];
        $queries = [];
        $manipulator = $this->createStub(Manipulator::class);
        $manipulator->method('query')->willReturnCallback(
            function (string $statement) use (&$queries) {
                $queries[] = $statement;
                $rows = str_contains($statement, 'information_schema.views')
                    ? ['hierarchy_view']
                    : ['menu_item', 'paper'];

                return $this->sqliteNameStatement($rows);
            }
        );
        $manipulator->method('executeSequence')->willReturnCallback(
            static function (string $statement) use (&$sql): void {
                $sql[] = $statement;
            }
        );

        $ctrl = $this->makeBuildControler(DatabaseControler::class, $this->mapContainer([
            'manipulator_for_drop_database' => $manipulator,
            'build.config.droptables' => ['databasename' => 'najdisi'],
        ]));
        $this->bindHtmlReport($ctrl, 'POST', '/build/droptables');
        $html = $this->responseBody($ctrl->dropTables());

        $this->assertCount(2, $queries);
        $this->assertStringContainsString("table_schema = 'najdisi'", $queries[0] . $queries[1]);
        $joined = implode("\n", $sql);
        $this->assertStringContainsString('DROP TABLE IF EXISTS `hierarchy_view`', $joined);
        $this->assertStringContainsString('`menu_item`', $joined);
        $this->assertStringContainsString('`paper`', $joined);
        $this->assertStringContainsString('Záznam o smazání tabulek a pohledů', $html);
    }

    public function testDropTablesQueryFailurePropagates(): void
    {
        $manipulator = $this->createStub(Manipulator::class);
        $manipulator->method('query')->willThrowException(new \RuntimeException('information_schema nedostupné'));
        $ctrl = $this->makeBuildControler(DatabaseControler::class, $this->mapContainer([
            'manipulator_for_drop_database' => $manipulator,
            'build.config.droptables' => ['databasename' => 'najdisi'],
        ]));
        $this->bindHtmlReport($ctrl, 'POST', '/build/droptables');

        $this->expectException(\Build\Middleware\Build\Exception\SqlExecutionStepFailedException::class);
        $ctrl->dropTables();
    }

    /**
     * @param list<string> $sql
     */
    private function recordingManipulator(array &$sql): Manipulator
    {
        $manipulator = $this->createStub(Manipulator::class);
        $manipulator->method('executeSequence')->willReturnCallback(
            static function (string $statement) use (&$sql): void {
                $sql[] = $statement;
            }
        );

        return $manipulator;
    }

    /**
     * @param list<string> $names
     */
    private function sqliteNameStatement(array $names): StatementInterface
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [Statement::class, []]);
        $pdo->exec('CREATE TABLE names (table_name TEXT)');
        $insert = $pdo->prepare('INSERT INTO names (table_name) VALUES (:n)');
        foreach ($names as $name) {
            $insert->execute(['n' => $name]);
        }
        $stmt = $pdo->query('SELECT table_name FROM names');
        $this->assertInstanceOf(StatementInterface::class, $stmt);

        return $stmt;
    }
}
