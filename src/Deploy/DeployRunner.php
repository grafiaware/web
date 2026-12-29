<?php

declare(strict_types=1);

namespace Deploy;

use Deploy\Cli\ProgressOutput;
use Deploy\Exception\DeployTransportException;
use Deploy\Plan\DeployPlan;
use Deploy\Plan\SyncDeleteMode;
use Deploy\Plan\VendorUploadPlanner;
use Deploy\Report\DeployReport;
use Deploy\Transport\TransportInterface;

/**
 * Provede upload a volitelný sync-delete podle plánu.
 */
final class DeployRunner
{
    public function __construct(
        private readonly TransportInterface $transport,
        private readonly ?ProgressOutput $progress = null,
    ) {
    }

    public function run(DeployPlan $plan): DeployReport
    {
        $report = new DeployReport();
        $manifest = $plan->manifest();
        $needsRemote = !$plan->isDryRun() || $plan->syncDeleteMode() !== SyncDeleteMode::Off;

        if ($plan->isDryRun()) {
            foreach ($plan->uploadEntries() as $remote => $_local) {
                $report->markWouldUpload($remote);
            }
            if (!$plan->uploadVendor()) {
                $skipped = VendorUploadPlanner::vendorFileCount($manifest);
                $report->markSkipped(
                    'vendor/',
                    $plan->vendorSkipReason() !== ''
                        ? $plan->vendorSkipReason() . ', souborů ' . $skipped
                        : 'souborů ' . $skipped,
                );
            }
        }

        if (!$needsRemote) {
            $report->setStatus('dry-run');
            return $report;
        }

        try {
            $this->transport->connect();
            $this->progress?->connected();
        } catch (\Throwable $e) {
            $report->markError($e->getMessage());
            return $report;
        }

        $htaccess = [];
        try {
            if (!$plan->isDryRun()) {
                $entries = $plan->uploadEntries();
                if (!$plan->uploadVendor()) {
                    $report->markSkipped(
                        'vendor/',
                        $plan->vendorSkipReason() !== ''
                            ? $plan->vendorSkipReason()
                            : 'přeskočeno',
                    );
                }
                $this->progress?->uploadStart(count($entries));
                $verify = null;
                foreach ($entries as $remote => $local) {
                    try {
                        $dir = dirname($remote);
                        if ($dir !== '.' && $dir !== '') {
                            $this->transport->mkdir($dir);
                        }
                        $this->transport->put($local, $remote);
                        if ($verify === null) {
                            $verify = $this->transport->supportsFileSize($remote);
                            if (!$verify) {
                                $warning = 'Server nepodporuje zjištění velikosti souboru (FTP SIZE). Kontrola po nahrání je v tomto běhu vypnutá.';
                                $report->markWarning($warning);
                                $this->progress?->line('Upozornění: ' . $warning);
                            }
                        }
                        if ($verify) {
                            $this->verifyUpload($local, $remote);
                        }
                        $report->markUploaded($remote);
                        $this->progress?->uploadedOne($remote);
                        if ($verify && basename($remote) === '.htaccess') {
                            $htaccess[$remote] = $local;
                        }
                    } catch (\Throwable $e) {
                        $report->markError("Upload {$remote}: " . $e->getMessage());
                    }
                }
            }

            $this->handleSyncDelete($plan, $report);

            // Soubory .htaccess ověřit znovu na konci běhu, kdyby je server mezitím odstranil.
            foreach ($htaccess as $remote => $local) {
                try {
                    $this->verifyUpload($local, $remote);
                } catch (\Throwable $e) {
                    $report->markError("Kontrola {$remote} na konci běhu: " . $e->getMessage());
                }
            }
        } finally {
            $this->transport->disconnect();
        }

        if ($report->errors() !== []) {
            $report->setStatus('error');
        } elseif ($plan->isDryRun()) {
            $report->setStatus('dry-run');
        } elseif ($plan->syncDeleteMode() === SyncDeleteMode::ConfirmRequired && !$plan->isConfirmed()) {
            $report->setStatus('confirm-required');
        }

        return $report;
    }

    /** Úspěšný návrat put() nestačí: soubor musí na serveru existovat a mít stejnou velikost. */
    private function verifyUpload(string $local, string $remote): void
    {
        clearstatcache(true, $local);
        $expected = @filesize($local);
        if ($expected === false) {
            throw new DeployTransportException("Nelze zjistit velikost lokálního souboru: {$local}");
        }
        $actual = $this->transport->fileSize($remote);
        if ($actual !== $expected) {
            // Jeden opakovaný dotaz kvůli přechodným chybám nebo zpožděnému zápisu na serveru.
            $actual = $this->transport->fileSize($remote);
        }
        if ($actual === null) {
            throw new DeployTransportException('Soubor po nahrání na serveru chybí.');
        }
        if ($actual !== $expected) {
            throw new DeployTransportException("Velikost na serveru {$actual} B nesouhlasí s lokální {$expected} B.");
        }
    }

    private function handleSyncDelete(DeployPlan $plan, DeployReport $report): void
    {
        $mode = $plan->syncDeleteMode();
        if ($mode === SyncDeleteMode::Off) {
            return;
        }

        $this->progress?->syncDeleteListing();
        $remoteFiles = $this->transport->listFiles('');
        $orphans = $plan->orphanCandidates($remoteFiles);
        $this->progress?->syncDeleteListed(count($remoteFiles), count($orphans));

        foreach ($orphans as $orphan) {
            if ($plan->profile()->pathRules()->isProtected($orphan)) {
                $report->markProtected($orphan);
                continue;
            }
            $report->markWouldDelete($orphan);
        }

        $shouldExecute = $mode === SyncDeleteMode::Execute
            || ($mode === SyncDeleteMode::ConfirmRequired && $plan->isConfirmed());

        // ConfirmRequired bez confirm: jen vypiš kandidáty
        if ($mode === SyncDeleteMode::DryRun || ($mode === SyncDeleteMode::ConfirmRequired && !$plan->isConfirmed())) {
            return;
        }

        if (!$shouldExecute || $plan->isDryRun()) {
            return;
        }

        foreach ($report->wouldDelete() as $orphan) {
            try {
                $this->transport->delete($orphan);
                $report->markDeleted($orphan);
            } catch (\Throwable $e) {
                $report->markError("Delete {$orphan}: " . $e->getMessage());
            }
        }
    }
}
