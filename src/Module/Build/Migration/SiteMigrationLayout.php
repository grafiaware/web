<?php

declare(strict_types=1);

namespace Build\Migration;

use Site\Common\ActiveSite;
use Site\ConfigurationCache;

/**
 * Site-specific cesty pro dumps / baseline / grant / init.
 *
 * Složka = strtolower({@see ActiveSite::name()}), např. NajdiSi → najdisi.
 * Soubory dumps/baseline = lokální (non-prod) jména DB z site config
 * (najdisi.sql, single_login.sql, events.sql) — ne red|auth|events.
 *
 * Verzované migrace zůstávají globální v {@see MigrationPaths} (`migrations/{red,auth,events}/`).
 */
final class SiteMigrationLayout
{
    /**
     * Historická / produkční jména schémat z raw dumpů — strip kvalifikátorů.
     *
     * @var list<string>
     */
    private const LEGACY_SCHEMA_ALIASES = [
        'login',
        'auth',
        'red',
        'grafia',
        'veletrhprace',
        'najdisicz01',
        'najdisicz02',
        'najdisicz03',
    ];

    public static function siteDirectoryName(?string $siteName = null): string
    {
        $name = $siteName ?? ActiveSite::name();

        return strtolower($name);
    }

    public static function dockerMigrationsRoot(?string $projectRoot = null): string
    {
        $root = $projectRoot ?? dirname(__DIR__, 4);

        return $root . DIRECTORY_SEPARATOR . 'docker' . DIRECTORY_SEPARATOR . 'migrations';
    }

    public static function siteRoot(?string $projectRoot = null, ?string $siteName = null): string
    {
        return self::dockerMigrationsRoot($projectRoot)
            . DIRECTORY_SEPARATOR . self::siteDirectoryName($siteName);
    }

    public static function dumpsDir(?string $projectRoot = null, ?string $siteName = null): string
    {
        return self::siteRoot($projectRoot, $siteName) . DIRECTORY_SEPARATOR . 'dumps';
    }

    public static function baselineDir(
        ?string $projectRoot = null,
        ?string $siteName = null,
        string $release = ReleaseBaseline::PRODUCTION
    ): string {
        return self::siteRoot($projectRoot, $siteName)
            . DIRECTORY_SEPARATOR . 'baseline'
            . DIRECTORY_SEPARATOR . $release;
    }

    public static function grantSqlPath(?string $projectRoot = null, ?string $siteName = null): string
    {
        return self::siteRoot($projectRoot, $siteName)
            . DIRECTORY_SEPARATOR . 'grant-auth-events.sql';
    }

    public static function initDir(?string $projectRoot = null, ?string $siteName = null): string
    {
        return self::siteRoot($projectRoot, $siteName) . DIRECTORY_SEPARATOR . 'init';
    }

    /**
     * Lokální (non-prod) jméno DB pro dump/baseline soubor.
     *
     * Vyžaduje běžící site bootstrap ({@see ConfigurationCache}).
     * Skripty prepare-baseline / db-rebuild běží mimo produkční host
     * (nebo s local config), kde connection.name = lokální DB.
     */
    public static function localDatabaseName(MigrationTarget $target): string
    {
        return match ($target) {
            MigrationTarget::Red => (string) self::cfg(
                'red.db.connection.name',
                ConfigurationCache::dbUpgrade()
            ),
            MigrationTarget::Auth => (string) self::cfg(
                'auth.db.connection.name',
                ConfigurationCache::dbOld()
            ),
            MigrationTarget::Events => (string) self::cfg(
                'dbEvents.db.connection.name',
                ConfigurationCache::dbEvents()
            ),
        };
    }

    /**
     * @return array<string, string> MigrationTarget->value => local DB name
     */
    public static function localDatabaseNames(): array
    {
        $map = [];
        foreach (MigrationTarget::all() as $target) {
            $map[$target->value] = self::localDatabaseName($target);
        }

        return $map;
    }

    public static function dumpFileName(MigrationTarget $target): string
    {
        return self::localDatabaseName($target) . '.sql';
    }

    public static function dumpFilePath(
        MigrationTarget $target,
        ?string $projectRoot = null,
        ?string $siteName = null
    ): string {
        return self::dumpsDir($projectRoot, $siteName)
            . DIRECTORY_SEPARATOR . self::dumpFileName($target);
    }

    public static function baselineFilePath(
        MigrationTarget $target,
        ?string $projectRoot = null,
        ?string $siteName = null,
        string $release = ReleaseBaseline::PRODUCTION
    ): string {
        return self::baselineDir($projectRoot, $siteName, $release)
            . DIRECTORY_SEPARATOR . self::dumpFileName($target);
    }

    /**
     * Allowlist schema kvalifikátorů pro sanitize raw dumpů (local + legacy).
     *
     * @return list<string>
     */
    public static function schemaQualifierNames(): array
    {
        $names = self::LEGACY_SCHEMA_ALIASES;
        foreach (self::localDatabaseNames() as $dbName) {
            $names[] = $dbName;
        }

        $names = array_values(array_unique(array_filter(
            $names,
            static fn (string $n): bool => $n !== ''
        )));
        sort($names);

        return $names;
    }

    /**
     * @param array<string, mixed> $cfg
     */
    private static function cfg(string $key, array $cfg): mixed
    {
        if (!array_key_exists($key, $cfg)) {
            throw new \RuntimeException("Chybí konfigurační klíč pro site migration layout: {$key}");
        }

        return $cfg[$key];
    }
}
