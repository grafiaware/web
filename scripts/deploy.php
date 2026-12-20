<?php

/**
 * CLI / IDE Run: nasazení souborů aplikace na hosting (FTP / SFTP).
 *
 * Usage:
 *   php scripts/deploy.php
 *       # IDE Run default: profil z configu (najdisi-test) + --dry-run
 *   php scripts/deploy.php --profile=najdisi-test --dry-run
 *   php scripts/deploy.php --profile=najdisi-test
 *   php scripts/deploy.php --profile=najdisi-test --sync-delete
 *   php scripts/deploy.php --profile=najdisi-test --sync-delete --execute
 *   php scripts/deploy.php --profile=najdisi-production --sync-delete --execute --confirm
 *
 * Konfigurace: deploy.local.php (gitignore) zkopírovaný z deploy.example.php
 * Credentials: v deploy.local.php nebo env DEPLOY_FTP_* / DEPLOY_SFTP_*
 */

declare(strict_types=1);

use Deploy\Cli\ArgvParser;
use Deploy\Cli\ProgressOutput;
use Deploy\Config\ConfigLoader;
use Deploy\DeployRunner;
use Deploy\Plan\DeployPlan;
use Deploy\Plan\FileManifest;
use Deploy\Plan\SyncDeleteMode;
use Deploy\Transport\FtpTransport;
use Deploy\Transport\TransportFactory;

$projectRoot = dirname(__DIR__);
chdir($projectRoot);

$autoload = $projectRoot . '/vendor/autoload.php';
if (!is_readable($autoload)) {
    fwrite(STDERR, "Chybí vendor/autoload.php. Spusťte: composer install --no-dev\n");
    exit(1);
}
require_once $autoload;

$opts = ArgvParser::parse($argv);

if ($opts['help']) {
    echo <<<HELP
Deploy souborů na hosting (FTP provoz teď; SFTP kód připraven).

  php scripts/deploy.php [--profile=ID] [--dry-run] [--sync-delete] [--execute] [--confirm] [--transport=ftp|sftp]

Bez argumentů (IDE Run): default profil z konfigurace + dry-run.

Před deployem: composer install --no-dev
Konfigurace: zkopírujte deploy.example.php → deploy.local.php (nebo nastavte env).

HELP;
    exit(0);
}

try {
    $loader = new ConfigLoader($projectRoot);
    $profileId = $opts['profile'] ?? $loader->defaultProfileId();
    $profile = $loader->getProfile($profileId);

    $syncMode = DeployPlan::resolveSyncDeleteMode(
        syncDeleteRequested: $opts['sync_delete'],
        execute: $opts['execute'],
        confirm: $opts['confirm'],
        environment: $profile->environment(),
    );

    if ($syncMode === SyncDeleteMode::ConfirmRequired && $opts['execute'] && !$opts['confirm']) {
        fwrite(STDERR, "Produkční sync-delete s --execute vyžaduje také --confirm.\n");
        exit(2);
    }

    $manifest = FileManifest::buildFromProjectRoot($projectRoot, $profile->pathRules());
    $plan = new DeployPlan(
        profile: $profile,
        manifest: $manifest,
        dryRun: $opts['dry_run'],
        syncDeleteMode: $syncMode,
        confirmed: $opts['confirm'],
    );

    $progress = new ProgressOutput();
    $progress->line(sprintf(
        'Profil: %s (site=%s, env=%s, transport=%s, remote_root=%s)',
        $profile->id(),
        $profile->site(),
        $profile->environment()->value,
        $opts['transport'] ?? $profile->transport(),
        $profile->remoteRoot(),
    ));
    $progress->line(sprintf(
        'Režim: dry-run=%s, sync-delete=%s, souborů v manifestu=%d',
        $plan->isDryRun() ? 'ano' : 'ne',
        $plan->syncDeleteMode()->value,
        $manifest->count(),
    ));

    if ($manifest->count() === 0) {
        fwrite(STDERR, "Manifest je prázdný — zkontrolujte include cesty a composer install.\n");
        exit(2);
    }

    // Dry-run bez sync-delete nepotřebuje credentials / transport
    if ($plan->isDryRun() && $plan->syncDeleteMode() === SyncDeleteMode::Off) {
        $progress->line('=== Deploy report ===');
        $progress->line('Status: dry-run');
        $progress->line(sprintf(
            'Upload: 0 nahráno, %d plánováno (dry-run), 0 přeskočeno',
            $manifest->count(),
        ));
        $progress->line('Delete: 0 smazáno, 0 kandidátů (dry-run/confirm), 0 protected');
        $progress->line('');
        $progress->line('-- Plán uploadu --');
        $n = 0;
        foreach ($manifest->remotePaths() as $path) {
            $n++;
            // Streamovat — nebufferovat celý plán (~tisíce řádků) před prvním výpisem
            echo '  + ' . $path . "\n";
            if ($n % 500 === 0) {
                fflush(STDOUT);
            }
        }
        fflush(STDOUT);
        exit(0);
    }

    $factory = new TransportFactory();
    $transport = $factory->create($profile, $opts['transport']);
    if ($transport instanceof FtpTransport) {
        $progress->connecting($transport->host(), $transport->port(), $transport->timeout());
    } else {
        $progress->line('Připojuji se…');
    }
    $runner = new DeployRunner($transport, $progress);
    $report = $runner->run($plan);
    echo $report->render();
    fflush(STDOUT);

    if ($report->status() === 'confirm-required') {
        fwrite(STDERR, "Sync-delete čeká na --confirm (a --execute pro ostré mazání).\n");
        exit(3);
    }
    if ($report->errors() !== []) {
        exit(1);
    }
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Chyba: ' . $e->getMessage() . "\n");
    exit(1);
}
