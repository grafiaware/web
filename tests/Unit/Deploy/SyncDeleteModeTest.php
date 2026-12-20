<?php

declare(strict_types=1);

namespace Test\Unit\Deploy;

use Deploy\Config\DeployProfile;
use Deploy\Plan\DeployPlan;
use Deploy\Plan\EnvironmentKind;
use Deploy\Plan\FileManifest;
use Deploy\Plan\PathRules;
use Deploy\Plan\SyncDeleteMode;
use PHPUnit\Framework\TestCase;

final class SyncDeleteModeTest extends TestCase
{
    public function testOffWithoutFlag(): void
    {
        $this->assertSame(
            SyncDeleteMode::Off,
            DeployPlan::resolveSyncDeleteMode(false, false, false, EnvironmentKind::Test)
        );
    }

    public function testTestDefaultsToDryRun(): void
    {
        $this->assertSame(
            SyncDeleteMode::DryRun,
            DeployPlan::resolveSyncDeleteMode(true, false, false, EnvironmentKind::Test)
        );
    }

    public function testTestExecute(): void
    {
        $this->assertSame(
            SyncDeleteMode::Execute,
            DeployPlan::resolveSyncDeleteMode(true, true, false, EnvironmentKind::Test)
        );
    }

    public function testProductionDefaultsToConfirm(): void
    {
        $this->assertSame(
            SyncDeleteMode::ConfirmRequired,
            DeployPlan::resolveSyncDeleteMode(true, false, false, EnvironmentKind::Production)
        );
    }

    public function testProductionExecuteNeedsConfirm(): void
    {
        $this->assertSame(
            SyncDeleteMode::ConfirmRequired,
            DeployPlan::resolveSyncDeleteMode(true, true, false, EnvironmentKind::Production)
        );
        $this->assertSame(
            SyncDeleteMode::Execute,
            DeployPlan::resolveSyncDeleteMode(true, true, true, EnvironmentKind::Production)
        );
    }

    public function testOrphanCandidatesRespectProtectAndManaged(): void
    {
        $rules = new PathRules(
            includePrefixes: ['app/', 'src/'],
            excludePatterns: ['*.local.php'],
            protectPatterns: ['app/Site/active-site.php', '_files/'],
        );
        $profile = new DeployProfile(
            id: 'najdisi-test',
            site: 'najdisi',
            environment: EnvironmentKind::Test,
            remoteRoot: 'revoluce.org',
            transport: 'ftp',
            pathRules: $rules,
            credentials: [],
        );
        $manifest = new FileManifest([
            'app/ok.php' => '/tmp/ok.php',
            'src/Foo.php' => '/tmp/Foo.php',
        ]);
        $plan = new DeployPlan($profile, $manifest, true, SyncDeleteMode::DryRun, false);

        $remote = [
            'app/ok.php',
            'app/orphan.php',
            'app/Site/active-site.php',
            '_files/up.txt',
            'src/gone.php',
            'CRON.den/job.php',
            'random-unmanaged.txt',
        ];

        $orphans = $plan->orphanCandidates($remote);

        $this->assertContains('app/orphan.php', $orphans);
        $this->assertContains('src/gone.php', $orphans);
        $this->assertContains('app/Site/active-site.php', $orphans); // protected → runner nesmaže
        $this->assertContains('_files/up.txt', $orphans); // protected
        $this->assertNotContains('app/ok.php', $orphans);
        $this->assertNotContains('CRON.den/job.php', $orphans);
        $this->assertNotContains('random-unmanaged.txt', $orphans);
    }
}
