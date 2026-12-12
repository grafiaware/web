<?php

declare(strict_types=1);

namespace Test\Unit\Build\Migration;

use Build\Migration\BuildDbAccountResolver;
use Build\Migration\MigrationTarget;
use PHPUnit\Framework\TestCase;

final class BuildDbAccountResolverTest extends TestCase
{
    /** @return array<string, mixed> */
    private function buildCfgWithPerTarget(): array
    {
        return [
            'build.db.user.name' => 'fallback_user',
            'build.db.user.password' => 'fallback_pass',
            'build.db.user.red.name' => 'red_user',
            'build.db.user.red.password' => 'red_pass',
            'build.db.user.auth.name' => 'auth_user',
            'build.db.user.auth.password' => 'auth_pass',
            'build.db.user.events.name' => 'events_user',
            'build.db.user.events.password' => 'events_pass',
        ];
    }

    /** @return array<string, mixed> */
    private function runtimeWeb(): array
    {
        return [
            'web.db.account.everyone.name' => 'runtime_red',
            'web.db.account.everyone.password' => 'runtime_red_pass',
        ];
    }

    /** @return array<string, mixed> */
    private function runtimeLogin(): array
    {
        return [
            'auth.db.account.everyone.name' => 'runtime_auth',
            'auth.db.account.everyone.password' => 'runtime_auth_pass',
        ];
    }

    /** @return array<string, mixed> */
    private function runtimeEvents(): array
    {
        return [
            'events.db.account.everyone.name' => 'runtime_events',
            'events.db.account.everyone.password' => 'runtime_events_pass',
        ];
    }

    public function testUsesPerTargetCredentialsWhenPresent(): void
    {
        $cfg = $this->buildCfgWithPerTarget();

        $this->assertSame(
            ['red_user', 'red_pass'],
            BuildDbAccountResolver::credentials(MigrationTarget::Red, $cfg, onProductionHost: false)
        );
        $this->assertSame(
            ['auth_user', 'auth_pass'],
            BuildDbAccountResolver::credentials(MigrationTarget::Auth, $cfg, onProductionHost: false)
        );
        $this->assertSame(
            ['events_user', 'events_pass'],
            BuildDbAccountResolver::credentials(MigrationTarget::Events, $cfg, onProductionHost: false)
        );
    }

    public function testFallsBackToLegacyBuildUserWhenPerTargetMissingOffHost(): void
    {
        $cfg = [
            'build.db.user.name' => 'na_upgrader',
            'build.db.user.password' => 'na_upgrader',
        ];

        foreach (MigrationTarget::all() as $target) {
            $this->assertSame(
                ['na_upgrader', 'na_upgrader'],
                BuildDbAccountResolver::credentials($target, $cfg, onProductionHost: false),
                $target->value
            );
        }
    }

    public function testPartialPerTargetFallsBackPerFieldOffHost(): void
    {
        // Jen jméno per-target — bez hesla se bere celý legacy pár (ne míchání polí).
        $cfg = [
            'build.db.user.name' => 'fallback_user',
            'build.db.user.password' => 'fallback_pass',
            'build.db.user.auth.name' => 'auth_only',
        ];

        $this->assertSame(
            ['fallback_user', 'fallback_pass'],
            BuildDbAccountResolver::credentials(MigrationTarget::Auth, $cfg, onProductionHost: false)
        );
        $this->assertSame(
            ['fallback_user', 'fallback_pass'],
            BuildDbAccountResolver::credentials(MigrationTarget::Red, $cfg, onProductionHost: false)
        );
    }

    public function testThrowsWhenNeitherPerTargetNorFallbackPresentOffHost(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Chybí build DB účet');
        BuildDbAccountResolver::credentials(MigrationTarget::Events, [], onProductionHost: false);
    }

    public function testOnHostingPrefersPerTargetBuildOverRuntimeAndLegacy(): void
    {
        $build = $this->buildCfgWithPerTarget();
        $build['build.db.user.name'] = 'dba_ed25519';
        $build['build.db.user.password'] = 'dba_secret';

        $this->assertSame(
            ['red_user', 'red_pass'],
            BuildDbAccountResolver::credentials(
                MigrationTarget::Red,
                $build,
                $this->runtimeWeb(),
                $this->runtimeLogin(),
                $this->runtimeEvents(),
                true,
            )
        );
    }

    public function testOnHostingFallsBackToRuntimeWhenPerTargetMissing(): void
    {
        $build = [
            'build.db.user.name' => 'dba_ed25519',
            'build.db.user.password' => 'dba_secret',
        ];

        $this->assertSame(
            ['runtime_red', 'runtime_red_pass'],
            BuildDbAccountResolver::credentials(
                MigrationTarget::Red,
                $build,
                $this->runtimeWeb(),
                $this->runtimeLogin(),
                $this->runtimeEvents(),
                true,
            )
        );
        $this->assertSame(
            ['runtime_auth', 'runtime_auth_pass'],
            BuildDbAccountResolver::credentials(
                MigrationTarget::Auth,
                $build,
                $this->runtimeWeb(),
                $this->runtimeLogin(),
                $this->runtimeEvents(),
                true,
            )
        );
        $this->assertSame(
            ['runtime_events', 'runtime_events_pass'],
            BuildDbAccountResolver::credentials(
                MigrationTarget::Events,
                $build,
                $this->runtimeWeb(),
                $this->runtimeLogin(),
                $this->runtimeEvents(),
                true,
            )
        );
    }

    public function testOnHostingNeverFallsBackToLegacyBuildUser(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Legacy build.db.user.name/password se na hostingu');

        BuildDbAccountResolver::credentials(
            MigrationTarget::Auth,
            [
                'build.db.user.name' => 'dba_ed25519',
                'build.db.user.password' => 'dba_secret',
            ],
            $this->runtimeWeb(),
            [], // login bez auth runtime
            $this->runtimeEvents(),
            true,
        );
    }

    public function testOnHostingPartialPerTargetFallsBackToRuntimeNotLegacy(): void
    {
        $build = [
            'build.db.user.name' => 'dba_ed25519',
            'build.db.user.password' => 'dba_secret',
            'build.db.user.red.name' => 'only_name',
            // chybí password → per-target neplatí
        ];

        $this->assertSame(
            ['runtime_red', 'runtime_red_pass'],
            BuildDbAccountResolver::credentials(
                MigrationTarget::Red,
                $build,
                $this->runtimeWeb(),
                $this->runtimeLogin(),
                $this->runtimeEvents(),
                true,
            )
        );
    }

    public function testOffHostIgnoresRuntimeWhenBuildCredentialsPresent(): void
    {
        $this->assertSame(
            ['red_user', 'red_pass'],
            BuildDbAccountResolver::credentials(
                MigrationTarget::Red,
                $this->buildCfgWithPerTarget(),
                $this->runtimeWeb(),
                $this->runtimeLogin(),
                $this->runtimeEvents(),
                false,
            )
        );
    }
}
