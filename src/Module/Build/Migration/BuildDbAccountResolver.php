<?php

declare(strict_types=1);

namespace Build\Migration;

/**
 * Statický výběr build DB účtu podle {@see MigrationTarget}.
 *
 * Volitelné klíče `build.db.user.{red|auth|events}.{name,password}`;
 * chybí-li, fallback na legacy `build.db.user.{name,password}`.
 */
final class BuildDbAccountResolver
{
    /**
     * @param array<string, mixed> $buildCfg ConfigurationCache::build() / ConfigurationBuild::build()
     * @return array{0: string, 1: string} [name, password]
     */
    public static function credentials(MigrationTarget $target, array $buildCfg): array
    {
        $suffix = $target->value;
        $nameKey = "build.db.user.{$suffix}.name";
        $passwordKey = "build.db.user.{$suffix}.password";

        $name = $buildCfg[$nameKey] ?? $buildCfg['build.db.user.name'] ?? null;
        $password = $buildCfg[$passwordKey] ?? $buildCfg['build.db.user.password'] ?? null;

        if (!is_string($name) || $name === '' || !is_string($password) || $password === '') {
            throw new \RuntimeException(
                "Chybí build DB účet pro target {$suffix} "
                . "(očekáván {$nameKey}/{$passwordKey} nebo fallback build.db.user.name/password)."
            );
        }

        return [$name, $password];
    }
}
