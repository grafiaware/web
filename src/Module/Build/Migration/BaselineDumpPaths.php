<?php

namespace Build\Migration;

/**
 * Cesty k baseline dumpům 2025 (společný start schématu před migrate).
 *
 * Soubory: docker/migrations/{site}/baseline/2025/{localDbName}.sql
 * (site = strtolower(ActiveSite), localDbName z non-prod config).
 */
final class BaselineDumpPaths
{
    public static function defaultRoot(?string $projectRoot = null): string
    {
        return SiteMigrationLayout::baselineDir($projectRoot);
    }

    public static function dumpFile(MigrationTarget $target, ?string $projectRoot = null): string
    {
        return SiteMigrationLayout::baselineFilePath($target, $projectRoot);
    }

    public static function assertReadable(MigrationTarget $target, ?string $projectRoot = null): string
    {
        $path = self::dumpFile($target, $projectRoot);
        if (!is_readable($path)) {
            $site = SiteMigrationLayout::siteDirectoryName();
            $file = SiteMigrationLayout::dumpFileName($target);
            throw new \RuntimeException(
                "Chybí baseline dump pro {$target->value} (site={$site}, file={$file}): {$path}"
            );
        }

        return $path;
    }
}
