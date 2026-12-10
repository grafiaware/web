<?php

declare(strict_types=1);

namespace Test\Unit\Build\Migration;

use Build\Migration\BuildDbAccountResolver;
use Build\Migration\MigrationTarget;
use PHPUnit\Framework\TestCase;

final class BuildDbAccountResolverTest extends TestCase
{
    public function testUsesPerTargetCredentialsWhenPresent(): void
    {
        $cfg = [
            'build.db.user.name' => 'fallback_user',
            'build.db.user.password' => 'fallback_pass',
            'build.db.user.red.name' => 'red_user',
            'build.db.user.red.password' => 'red_pass',
            'build.db.user.auth.name' => 'auth_user',
            'build.db.user.auth.password' => 'auth_pass',
            'build.db.user.events.name' => 'events_user',
            'build.db.user.events.password' => 'events_pass',
        ];

        $this->assertSame(
            ['red_user', 'red_pass'],
            BuildDbAccountResolver::credentials(MigrationTarget::Red, $cfg)
        );
        $this->assertSame(
            ['auth_user', 'auth_pass'],
            BuildDbAccountResolver::credentials(MigrationTarget::Auth, $cfg)
        );
        $this->assertSame(
            ['events_user', 'events_pass'],
            BuildDbAccountResolver::credentials(MigrationTarget::Events, $cfg)
        );
    }

    public function testFallsBackToLegacyBuildUserWhenPerTargetMissing(): void
    {
        $cfg = [
            'build.db.user.name' => 'na_upgrader',
            'build.db.user.password' => 'na_upgrader',
        ];

        foreach (MigrationTarget::all() as $target) {
            $this->assertSame(
                ['na_upgrader', 'na_upgrader'],
                BuildDbAccountResolver::credentials($target, $cfg),
                $target->value
            );
        }
    }

    public function testPartialPerTargetFallsBackPerField(): void
    {
        $cfg = [
            'build.db.user.name' => 'fallback_user',
            'build.db.user.password' => 'fallback_pass',
            'build.db.user.auth.name' => 'auth_only',
        ];

        $this->assertSame(
            ['auth_only', 'fallback_pass'],
            BuildDbAccountResolver::credentials(MigrationTarget::Auth, $cfg)
        );
        $this->assertSame(
            ['fallback_user', 'fallback_pass'],
            BuildDbAccountResolver::credentials(MigrationTarget::Red, $cfg)
        );
    }

    public function testThrowsWhenNeitherPerTargetNorFallbackPresent(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Chybí build DB účet');
        BuildDbAccountResolver::credentials(MigrationTarget::Events, []);
    }
}
