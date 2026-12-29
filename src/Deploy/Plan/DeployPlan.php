<?php

declare(strict_types=1);

namespace Deploy\Plan;

use Deploy\Config\DeployProfile;

/**
 * Plán jednoho běhu: profil, dry-run, sync-delete režim, manifest.
 */
final class DeployPlan
{
    public function __construct(
        private readonly DeployProfile $profile,
        private readonly FileManifest $manifest,
        private readonly bool $dryRun,
        private readonly SyncDeleteMode $syncDeleteMode,
        private readonly bool $confirmed,
        private readonly bool $uploadVendor = true,
        private readonly string $vendorSkipReason = '',
    ) {
    }

    public function profile(): DeployProfile
    {
        return $this->profile;
    }

    public function manifest(): FileManifest
    {
        return $this->manifest;
    }

    public function isDryRun(): bool
    {
        return $this->dryRun;
    }

    public function syncDeleteMode(): SyncDeleteMode
    {
        return $this->syncDeleteMode;
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed;
    }

    public function uploadVendor(): bool
    {
        return $this->uploadVendor;
    }

    public function vendorSkipReason(): string
    {
        return $this->vendorSkipReason;
    }

    /**
     * Soubory, které se v tomto běhu opravdu nahrávají.
     * Manifest zůstává celý, aby sync-delete nepovažoval přeskočený vendor za orphan.
     *
     * @return array<string, string> remoteRelative => localAbsolute
     */
    public function uploadEntries(): array
    {
        return VendorUploadPlanner::uploadEntries($this->manifest, $this->uploadVendor);
    }

    /**
     * Odfiltruje remote orphan kandidáty: managed a neprotected, chybí lokálně.
     *
     * @param list<string> $remoteFiles
     * @return list<string>
     */
    public function orphanCandidates(array $remoteFiles): array
    {
        $rules = $this->profile->pathRules();
        $orphans = [];
        foreach ($remoteFiles as $remote) {
            $remote = ltrim(str_replace('\\', '/', $remote), '/');
            if ($remote === '') {
                continue;
            }
            if ($rules->isExcluded($remote)) {
                continue;
            }
            // Z16: kořenový .htaccess se nahrává, ale sync-delete ho nikdy nesmaže
            if (strcasecmp($remote, '.htaccess') === 0 && !$rules->isProtected($remote)) {
                continue;
            }
            // Protected cesty sem patří — runner je označí a nesmaže (isManagedRelative je u protected false).
            if ($rules->isProtected($remote)) {
                if (!$this->manifest->containsRemote($remote)) {
                    $orphans[] = $remote;
                }
                continue;
            }
            if (!$rules->isManagedRelative($remote)) {
                continue;
            }
            if ($this->manifest->containsRemote($remote)) {
                continue;
            }
            $orphans[] = $remote;
        }
        sort($orphans);

        return $orphans;
    }

    /**
     * Sestaví SyncDeleteMode z CLI flagů a typu prostředí.
     *
     * Pravidla ze zadání:
     * - bez --sync-delete → Off
     * - test + --sync-delete → DryRun; + --execute → Execute
     * - production + --sync-delete → ConfirmRequired; + --execute a --confirm → Execute
     */
    public static function resolveSyncDeleteMode(
        bool $syncDeleteRequested,
        bool $execute,
        bool $confirm,
        EnvironmentKind $environment,
    ): SyncDeleteMode {
        if (!$syncDeleteRequested) {
            return SyncDeleteMode::Off;
        }

        if ($execute) {
            if ($environment === EnvironmentKind::Production && !$confirm) {
                return SyncDeleteMode::ConfirmRequired;
            }

            return SyncDeleteMode::Execute;
        }

        return match ($environment) {
            EnvironmentKind::Test => SyncDeleteMode::DryRun,
            EnvironmentKind::Production => SyncDeleteMode::ConfirmRequired,
        };
    }
}
