<?php

declare(strict_types=1);

namespace Test\Unit\Build\Migration;

use Build\Migration\MigrationConnectionFactory;
use Build\Migration\MigrationTarget;
use Pes\Database\Handler\Account;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Site\Common\ActiveSite;
use Site\ConfigurationCache;

final class MigrationConnectionFactoryTest extends TestCase
{
    protected function setUp(): void
    {
        ActiveSite::force('NajdiSi');
        ConfigurationCache::resetCache();
    }

    protected function tearDown(): void
    {
        ActiveSite::reset();
        ConfigurationCache::resetCache();
    }

    public function testDatabaseNameMatchesLocalNajdiSiConfig(): void
    {
        $factory = new MigrationConnectionFactory();
        $this->assertSame('najdisi', $factory->databaseName(MigrationTarget::Red));
        $this->assertSame('single_login', $factory->databaseName(MigrationTarget::Auth));
        $this->assertSame('events', $factory->databaseName(MigrationTarget::Events));
    }

    public function testCreateBuildAccountReturnsAccountForEachTarget(): void
    {
        $factory = new MigrationConnectionFactory();
        foreach (MigrationTarget::all() as $target) {
            $account = $factory->createBuildAccount($target);
            $this->assertInstanceOf(Account::class, $account);
        }
    }

    public function testMissingConfigKeyThrowsWithoutConnecting(): void
    {
        $factory = new MigrationConnectionFactory();
        $cfg = new ReflectionMethod(MigrationConnectionFactory::class, 'cfg');
        $cfg->setAccessible(true);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Chybí konfigurační klíč pro migrace: red.db.chybi');
        $cfg->invoke($factory, 'red.db.chybi', ['red.db.type' => 'mysql']);
    }

    public function testLogsDirectoryConstructorDoesNotConnect(): void
    {
        $factory = new MigrationConnectionFactory(
            projectRoot: sys_get_temp_dir(),
            logsDirectory: sys_get_temp_dir() . '/grafia-t2-logs'
        );
        $this->assertSame('events', $factory->databaseName(MigrationTarget::Events));
    }
}
