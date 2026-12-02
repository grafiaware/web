<?php

declare(strict_types=1);

/**
 * Regeneruje docker/migrations/{site}/baseline/2025/{localDb}.sql
 * z raw dumpů v docker/migrations/{site}/dumps/{localDb}.sql (gitignore).
 *
 * Site = strtolower(ActiveSite) nebo --site=NajdiSi.
 * Jména souborů = lokální (non-prod) DB jména z site config
 * (např. najdisi.sql, single_login.sql, events.sql).
 *
 * Odstraní schema_migrations, schema kvalifikátory (jen známá DB jména —
 * ne table.column ve VIEW), USE/CREATE DATABASE, a přes BaselineDumpSanitizer
 * i DEFINER / SQL SECURITY DEFINER→INVOKER / utf8mb4_uca1400_ai_ci→unicode_ci /
 * privilege statements / nebezpečné komentáře.
 *
 * Usage:
 *   php scripts/prepare-baseline-dumps.php
 *   php scripts/prepare-baseline-dumps.php --site=NajdiSi
 */

$root = dirname(__DIR__);
chdir($root);

if (!isset($_SERVER['DOCUMENT_ROOT']) || $_SERVER['DOCUMENT_ROOT'] === '') {
    $_SERVER['DOCUMENT_ROOT'] = str_replace('\\', '/', $root);
}
$_SERVER['SERVER_NAME'] = $_SERVER['SERVER_NAME'] ?? 'localhost';
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';

$bootstrapEntryFile = $root . '/vendor/pes/pes-bootstrap/src/BootstrapEntry.php';
if (!is_readable($bootstrapEntryFile)) {
    fwrite(STDERR, "Missing bootstrap: {$bootstrapEntryFile}\n");
    exit(1);
}
require_once $bootstrapEntryFile;
Pes\Bootstrap\BootstrapEntry::load();

use Build\Migration\BaselineDumpSanitizer;
use Build\Migration\MigrationTarget;
use Build\Migration\ReleaseBaseline;
use Build\Migration\SiteMigrationLayout;
use Site\Common\ActiveSite;
use Site\ConfigurationCache;

$siteArg = '';
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--site=')) {
        $siteArg = substr($arg, 7);
        continue;
    }
    if ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT, "Usage: php scripts/prepare-baseline-dumps.php [--site=NajdiSi]\n");
        exit(0);
    }
    fwrite(STDERR, "Neznámý argument: {$arg}\n");
    exit(2);
}

if ($siteArg !== '') {
    ActiveSite::force($siteArg);
    ConfigurationCache::resetCache();
}

$siteDir = SiteMigrationLayout::siteDirectoryName();
$srcDir = SiteMigrationLayout::dumpsDir($root);
$dstDir = SiteMigrationLayout::baselineDir($root, null, ReleaseBaseline::PRODUCTION);
if (!is_dir($dstDir)) {
    mkdir($dstDir, 0777, true);
}

function stripSchemaMigrations(string $sql): string
{
    $sql = preg_replace('/DROP\s+TABLE\s+IF\s+EXISTS\s+`?schema_migrations`?\s*;/i', '', $sql) ?? $sql;
    $sql = preg_replace('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?schema_migrations`?[\s\S]*?;\s*/i', '', $sql) ?? $sql;
    $sql = preg_replace('/INSERT\s+INTO\s+`?schema_migrations`?[\s\S]*?;\s*/i', '', $sql) ?? $sql;

    return $sql;
}

/**
 * Strip only known database schema prefixes (`najdisi`.`table`),
 * never table.column / alias.column inside VIEW DDL.
 */
function stripSchemaQualifiers(string $sql): string
{
    $schemas = implode('|', array_map(
        static fn (string $n): string => preg_quote($n, '/'),
        SiteMigrationLayout::schemaQualifierNames()
    ));

    return preg_replace('/`(?:' . $schemas . ')`\s*\.\s*(`[A-Za-z0-9_]+`)/i', '$1', $sql) ?? $sql;
}

/**
 * Navicat-style dumps often omit DROP before CREATE TABLE.
 * Skip when DROP TABLE IF EXISTS for the same table already appears just above
 * (mysqldump typically has DROP, then session SET, then CREATE).
 */
function ensureDropTableBeforeCreate(string $sql): string
{
    if (!preg_match_all(
        '/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`([^`]+)`/im',
        $sql,
        $matches,
        PREG_OFFSET_CAPTURE | PREG_SET_ORDER
    )) {
        return $sql;
    }

    for ($i = count($matches) - 1; $i >= 0; $i--) {
        $table = $matches[$i][1][0];
        $pos = (int) $matches[$i][0][1];
        $before = substr($sql, max(0, $pos - 600), min(600, $pos));
        if (preg_match('/DROP\s+TABLE\s+IF\s+EXISTS\s+`' . preg_quote($table, '/') . '`\s*;/i', $before) === 1) {
            continue;
        }
        $sql = substr($sql, 0, $pos) . "DROP TABLE IF EXISTS `{$table}`;\n" . substr($sql, $pos);
    }

    return $sql;
}

/**
 * Ensure DROP VIEW before plain CREATE VIEW (rebuild may leave views after DROP TABLE).
 * Skip mysqldump versioned stubs (/*!50001 CREATE VIEW …) — those already have DROP VIEW.
 */
function ensureDropViewBeforeCreate(string $sql): string
{
    return preg_replace_callback(
        '/(?<!\/\*!\d{5} )\bCREATE\s+(?:ALGORITHM\s*=\s*\w+\s+)?(?:DEFINER\s*=\s*(?:`[^`]+`|\'[^\']+\'|"[^"]+"|[^\s@\'"`]+)\s*@\s*(?:`[^`]+`|\'[^\']+\'|"[^"]+"|[^\s\'"`]+)\s+)?(?:SQL\s+SECURITY\s+\w+\s+)?VIEW\s+`([^`]+)`/i',
        static function (array $m): string {
            return "DROP VIEW IF EXISTS `{$m[1]}`;\n{$m[0]}";
        },
        $sql
    ) ?? $sql;
}

/**
 * @deprecated Kept for ad-hoc structure extracts; baselines are full dumps.
 */
function extractStructureWithDrops(string $sql): string
{
    $out = ["SET FOREIGN_KEY_CHECKS=0;", ''];
    if (preg_match_all('/CREATE\s+TABLE\s+`([^`]+)`\s*\([\s\S]*?\)\s*ENGINE[\s\S]*?;/i', $sql, $m, PREG_SET_ORDER)) {
        foreach ($m as $match) {
            $table = $match[1];
            $create = $match[0];
            $out[] = "-- Table structure for {$table}";
            $out[] = "DROP TABLE IF EXISTS `{$table}`;";
            $out[] = $create;
            $out[] = '';
        }
    }
    $out[] = 'SET FOREIGN_KEY_CHECKS=1;';

    return implode("\n", $out) . "\n";
}

function normalizeDump(string $sql, bool $structureOnly = false): string
{
    $sql = stripSchemaMigrations($sql);
    $sql = stripSchemaQualifiers($sql);
    $sql = preg_replace('/^\s*USE\s+`?[^`;]+`?\s*;\s*$/mi', '', $sql) ?? $sql;
    $sql = preg_replace('/^\s*CREATE\s+DATABASE[\s\S]*?;\s*$/mi', '', $sql) ?? $sql;
    if ($structureOnly) {
        $sql = extractStructureWithDrops($sql);
    } else {
        $sql = ensureDropTableBeforeCreate($sql);
        $sql = ensureDropViewBeforeCreate($sql);
        if (stripos($sql, 'FOREIGN_KEY_CHECKS') === false) {
            $sql = "SET FOREIGN_KEY_CHECKS=0;\n" . $sql . "\nSET FOREIGN_KEY_CHECKS=1;\n";
        }
    }

    // Pozn.: sanitize stripuje i `--` komentáře včetně headeru — header přidáváme až potom.
    return BaselineDumpSanitizer::sanitize($sql);
}

$header = static function (string $target, string $dbFile, string $sourceRel, string $note): string {
    // Bez středníku v komentáři — Manipulator::sqlExplode dělí podle `;` i uvnitř `--` řádků.
    return "-- Baseline dump 2025 — target={$target} file={$dbFile}\n"
        . "-- Source: {$sourceRel}\n"
        . "-- {$note}\n"
        . "-- No schema_migrations (journal written by rebuild CLI after import).\n"
        . "-- No schema-qualified identifiers. Import into the target DB connection.\n\n";
};

$dbNames = SiteMigrationLayout::localDatabaseNames();
echo "Site: {$siteDir} (ActiveSite=" . ActiveSite::name() . ")\n";
echo 'DB files: ' . implode(', ', array_map(static fn ($n) => $n . '.sql', $dbNames)) . "\n";

$notes = [
    MigrationTarget::Red->value => 'structure + full CMS seed data (project-start dump)',
    MigrationTarget::Auth->value => 'structure + seed data',
    MigrationTarget::Events->value => 'structure + seed data',
];

foreach (MigrationTarget::all() as $target) {
    $dbName = $dbNames[$target->value];
    $fileName = $dbName . '.sql';
    $srcPath = $srcDir . DIRECTORY_SEPARATOR . $fileName;
    if (!is_readable($srcPath)) {
        fwrite(STDERR, "Chybí zdrojový dump: {$srcPath}\n");
        fwrite(
            STDERR,
            "Raw prod dump uložte jako docker/migrations/{$siteDir}/dumps/{$fileName}\n"
        );
        exit(1);
    }

    $sourceRel = "dumps/{$fileName}";
    $body = normalizeDump((string) file_get_contents($srcPath), false);
    $dstPath = $dstDir . DIRECTORY_SEPARATOR . $fileName;
    file_put_contents(
        $dstPath,
        $header($target->value, $fileName, $sourceRel, $notes[$target->value]) . $body
    );

    $checkBody = (string) file_get_contents($dstPath);
    echo $fileName
        . ' bytes=' . filesize($dstPath)
        . ' schema_mig=' . (preg_match('/schema_migrations/i', $checkBody) ? 'YES' : 'no')
        . ' definer=' . (preg_match('/DEFINER\s*=/i', $checkBody) ? 'YES' : 'no')
        . ' security_definer=' . (preg_match('/SQL\s+SECURITY\s+DEFINER/i', $checkBody) ? 'YES' : 'no')
        . ' inserts=' . preg_match_all('/INSERT\s+INTO/i', $checkBody)
        . ' creates=' . preg_match_all('/CREATE\s+TABLE/i', $checkBody)
        . PHP_EOL;
}
