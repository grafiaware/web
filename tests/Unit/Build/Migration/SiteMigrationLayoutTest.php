<?php

declare(strict_types=1);

namespace Test\Unit\Build\Migration;

use Build\Migration\BaselineDumpPaths;
use Build\Migration\MigrationTarget;
use Build\Migration\SiteMigrationLayout;
use PHPUnit\Framework\TestCase;
use Site\Common\ActiveSite;
use Site\ConfigurationCache;

final class SiteMigrationLayoutTest extends TestCase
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

    public function testSiteDirectoryAndLocalDbFileNames(): void
    {
        $this->assertSame('najdisi', SiteMigrationLayout::siteDirectoryName());
        $this->assertSame('najdisi.sql', SiteMigrationLayout::dumpFileName(MigrationTarget::Red));
        $this->assertSame('single_login.sql', SiteMigrationLayout::dumpFileName(MigrationTarget::Auth));
        $this->assertSame('events.sql', SiteMigrationLayout::dumpFileName(MigrationTarget::Events));
    }

    public function testBaselinePathsResolveUnderSiteFolder(): void
    {
        $red = BaselineDumpPaths::dumpFile(MigrationTarget::Red);
        $auth = BaselineDumpPaths::dumpFile(MigrationTarget::Auth);
        $events = BaselineDumpPaths::dumpFile(MigrationTarget::Events);

        $this->assertStringContainsString(
            'docker' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . 'najdisi'
            . DIRECTORY_SEPARATOR . 'baseline' . DIRECTORY_SEPARATOR . '2025',
            $red
        );
        $this->assertStringEndsWith('najdisi.sql', $red);
        $this->assertStringEndsWith('single_login.sql', $auth);
        $this->assertStringEndsWith('events.sql', $events);
        if (!is_file($red) || !is_file($auth) || !is_file($events)) {
            // baseline dumpy nejsou v gitu (data) – v CI a v čistém klonu chybí
            $this->markTestSkipped('Baseline dumpy nejsou k dispozici (docker/migrations není v gitu).');
        }
        $this->assertFileIsReadable($red);
        $this->assertFileIsReadable($auth);
        $this->assertFileIsReadable($events);
    }

    public function testSchemaQualifierAllowlistIncludesLocalNames(): void
    {
        $names = SiteMigrationLayout::schemaQualifierNames();
        $this->assertContains('najdisi', $names);
        $this->assertContains('single_login', $names);
        $this->assertContains('events', $names);
        $this->assertContains('login', $names); // legacy dump alias
    }
}
