<?php

declare(strict_types=1);

namespace Deploy;

use Deploy\Cli\ProgressOutput;
use Deploy\Exception\DeployAbortException;
use Deploy\Exception\DeployConnectionException;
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
    private const MAX_CONSECUTIVE_FAILURES = 3;

    private const MAX_RECONNECTS = 20;

    private int $reconnects = 0;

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
        $this->reconnects = 0;
        try {
            $aborted = false;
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
                $consecutiveFailures = 0;
                $processed = 0;
                foreach ($entries as $remote => $local) {
                    $processed++;
                    try {
                        try {
                            $this->uploadOne($local, $remote, $verify, $report);
                        } catch (DeployAbortException $e) {
                            throw $e;
                        } catch (\Throwable $first) {
                            $this->progress?->line("Chyba u {$remote}: {$first->getMessage()} – obnovuji spojení a zkouším znovu.");
                            $this->reconnect();
                            $this->uploadOne($local, $remote, $verify, $report);
                        }
                        $report->markUploaded($remote);
                        $this->progress?->uploadedOne($remote);
                        $consecutiveFailures = 0;
                        if ($verify === true && basename($remote) === '.htaccess') {
                            $htaccess[$remote] = $local;
                        }
                    } catch (DeployAbortException $e) {
                        $report->markError("Upload {$remote}: " . $e->getMessage());
                        $aborted = true;
                    } catch (\Throwable $e) {
                        $report->markError("Upload {$remote}: " . $e->getMessage());
                        $consecutiveFailures++;
                        if ($consecutiveFailures >= self::MAX_CONSECUTIVE_FAILURES) {
                            $report->markError("Selhalo {$consecutiveFailures} souborů po sobě i po obnovení spojení.");
                            $aborted = true;
                        } else {
                            try {
                                $this->reconnect();
                            } catch (DeployAbortException $abort) {
                                $report->markError($abort->getMessage());
                                $aborted = true;
                            }
                        }
                    }
                    if ($aborted) {
                        $remaining = count($entries) - $processed;
                        $report->markError("Běh zastaven, nenahráno dalších {$remaining} souborů. Sync-delete a závěrečná kontrola .htaccess se neprovedly.");
                        break;
                    }
                }
            }

            if (!$aborted) {
                try {
                    $this->handleSyncDelete($plan, $report);
                } catch (DeployConnectionException|DeployAbortException $e) {
                    $report->markError('Sync-delete: ' . $e->getMessage());
                    $aborted = true;
                }
            }

            if (!$aborted) {
                $this->recheckHtaccess($htaccess, $report);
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

    private function uploadOne(string $local, string $remote, ?bool &$verify, DeployReport $report): void
    {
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
    }

    private function reconnect(): void
    {
        if ($this->reconnects >= self::MAX_RECONNECTS) {
            throw new DeployAbortException('Překročen limit ' . self::MAX_RECONNECTS . ' obnovení spojení.');
        }
        $this->reconnects++;
        try {
            $this->transport->reconnect();
        } catch (\Throwable $e) {
            throw new DeployAbortException('Spojení se nepodařilo obnovit: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Soubory .htaccess ověřit znovu na konci běhu, kdyby je server mezitím odstranil.
     *
     * @param array<string, string> $htaccess
     */
    private function recheckHtaccess(array $htaccess, DeployReport $report): void
    {
        foreach ($htaccess as $remote => $local) {
            try {
                $this->verifyUpload($local, $remote);
            } catch (DeployConnectionException|DeployAbortException $e) {
                $report->markError("Kontrolu {$remote} na konci běhu nelze provést: " . $e->getMessage());

                return;
            } catch (\Throwable $e) {
                $report->markError("Kontrola {$remote} na konci běhu: " . $e->getMessage());
            }
        }
    }

    /** Úspěšný návrat put() nestačí: soubor musí na serveru existovat a mít stejnou velikost. */
    private function verifyUpload(string $local, string $remote): void
    {
        clearstatcache(true, $local);
        $expected = @filesize($local);
        if ($expected === false) {
            throw new DeployTransportException("Nelze zjistit velikost lokálního souboru: {$local}");
        }
        try {
            $actual = $this->transport->fileSize($remote);
        } catch (DeployConnectionException) {
            $actual = null;
        }
        if ($actual !== $expected) {
            // Opakovaný dotaz na novém spojení, aby rozbité spojení nehlásilo chybějící soubor.
            $this->reconnect();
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
            } catch (DeployConnectionException $e) {
                throw $e;
            } catch (\Throwable $e) {
                $report->markError("Delete {$orphan}: " . $e->getMessage());
                $this->reconnect();
            }
        }
    }
}
