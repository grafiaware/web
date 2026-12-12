<?php

declare(strict_types=1);

namespace Build\Migration;

/**
 * Statický výběr DB účtu pro migrace / rebuild podle {@see MigrationTarget}.
 *
 * Pořadí (mimo hosting):
 * 1. `build.db.user.{red|auth|events}.{name,password}`
 * 2. legacy `build.db.user.{name,password}` (DBA / na_upgrader)
 *
 * Na hostingu ({@see PES_RUNNING_ON_PRODUCTION_HOST}):
 * 1. stejné per-target `build.db.user.{target}.*` (typicky = runtime účet)
 * 2. pokud chybí → runtime účet dané DB (web / login / dbEvents)
 * 3. **nikdy** legacy `build.db.user.name/password` — DBA na MariaDB často má
 *    plugin ed25519, který PHP mysqlnd neumí.
 */
final class BuildDbAccountResolver
{
    /**
     * @param array<string, mixed> $buildCfg ConfigurationCache::build()
     * @param array<string, mixed> $webCfg ConfigurationCache::web() — red runtime (hosting fallback)
     * @param array<string, mixed> $loginCfg ConfigurationCache::login() — auth runtime
     * @param array<string, mixed> $eventsCfg ConfigurationCache::dbEvents() — events runtime
     * @param bool|null $onProductionHost null = čti PES_RUNNING_ON_PRODUCTION_HOST (testy předají bool)
     * @return array{0: string, 1: string} [name, password]
     */
    public static function credentials(
        MigrationTarget $target,
        array $buildCfg,
        array $webCfg = [],
        array $loginCfg = [],
        array $eventsCfg = [],
        ?bool $onProductionHost = null,
    ): array {
        $onProd = $onProductionHost ?? self::isProductionHost();
        $suffix = $target->value;
        $nameKey = "build.db.user.{$suffix}.name";
        $passwordKey = "build.db.user.{$suffix}.password";

        $perTargetName = $buildCfg[$nameKey] ?? null;
        $perTargetPassword = $buildCfg[$passwordKey] ?? null;
        if (self::isNonEmptyString($perTargetName) && self::isNonEmptyString($perTargetPassword)) {
            return [$perTargetName, $perTargetPassword];
        }

        if ($onProd) {
            return self::runtimeCredentials($target, $webCfg, $loginCfg, $eventsCfg);
        }

        $name = $buildCfg['build.db.user.name'] ?? null;
        $password = $buildCfg['build.db.user.password'] ?? null;
        if (!self::isNonEmptyString($name) || !self::isNonEmptyString($password)) {
            throw new \RuntimeException(
                "Chybí build DB účet pro target {$suffix} "
                . "(očekáván {$nameKey}/{$passwordKey} nebo fallback build.db.user.name/password)."
            );
        }

        return [$name, $password];
    }

    public static function isProductionHost(): bool
    {
        return defined('PES_RUNNING_ON_PRODUCTION_HOST') && PES_RUNNING_ON_PRODUCTION_HOST;
    }

    /**
     * @param array<string, mixed> $webCfg
     * @param array<string, mixed> $loginCfg
     * @param array<string, mixed> $eventsCfg
     * @return array{0: string, 1: string}
     */
    private static function runtimeCredentials(
        MigrationTarget $target,
        array $webCfg,
        array $loginCfg,
        array $eventsCfg,
    ): array {
        [$nameKey, $passwordKey, $cfg] = match ($target) {
            MigrationTarget::Red => [
                'web.db.account.everyone.name',
                'web.db.account.everyone.password',
                $webCfg,
            ],
            MigrationTarget::Auth => [
                'auth.db.account.everyone.name',
                'auth.db.account.everyone.password',
                $loginCfg,
            ],
            MigrationTarget::Events => [
                'events.db.account.everyone.name',
                'events.db.account.everyone.password',
                $eventsCfg,
            ],
        };

        $name = $cfg[$nameKey] ?? null;
        $password = $cfg[$passwordKey] ?? null;

        if (!self::isNonEmptyString($name) || !self::isNonEmptyString($password)) {
            throw new \RuntimeException(
                "Na hostingu chybí per-target build.db.user.{$target->value}.* "
                . "i runtime DB účet (očekáván {$nameKey}/{$passwordKey}). "
                . "Legacy build.db.user.name/password se na hostingu pro migrace nepoužívá "
                . "(ed25519 / DBA)."
            );
        }

        return [$name, $password];
    }

    private static function isNonEmptyString(mixed $value): bool
    {
        return is_string($value) && $value !== '';
    }
}
