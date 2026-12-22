<?php

declare(strict_types=1);

namespace Deploy\Cli;

/**
 * Jednoduchý parser CLI argumentů pro scripts/deploy.php.
 */
final class ArgvParser
{
    /**
     * @param list<string> $argv
     * @return array{
     *   help: bool,
     *   profile: ?string,
     *   dry_run: bool,
     *   sync_delete: bool,
     *   execute: bool,
     *   confirm: bool,
     *   transport: ?string,
     *   force_vendor: bool
     * }
     */
    public static function parse(array $argv): array
    {
        $opts = [
            'help' => false,
            'profile' => null,
            'dry_run' => false,
            'sync_delete' => false,
            'execute' => false,
            'confirm' => false,
            'transport' => null,
            'force_vendor' => false,
        ];

        // Bez args (IDE Run): bezpečný default = dry-run
        if (count($argv) <= 1) {
            $opts['dry_run'] = true;
            return $opts;
        }

        foreach (array_slice($argv, 1) as $arg) {
            if ($arg === '--help' || $arg === '-h') {
                $opts['help'] = true;
                continue;
            }
            if ($arg === '--dry-run') {
                $opts['dry_run'] = true;
                continue;
            }
            if ($arg === '--sync-delete') {
                $opts['sync_delete'] = true;
                continue;
            }
            if ($arg === '--execute' || $arg === '--force') {
                $opts['execute'] = true;
                continue;
            }
            if ($arg === '--confirm') {
                $opts['confirm'] = true;
                continue;
            }
            if (str_starts_with($arg, '--profile=')) {
                $opts['profile'] = substr($arg, strlen('--profile='));
                continue;
            }
            if ($arg === '--profile') {
                // další token by měl být hodnota — zjednodušeně ignorujeme oddělenou formu
                continue;
            }
            if (str_starts_with($arg, '--transport=')) {
                $opts['transport'] = strtolower(substr($arg, strlen('--transport=')));
                continue;
            }
            if ($arg === '--force-vendor') {
                $opts['force_vendor'] = true;
                continue;
            }
        }

        return $opts;
    }
}
