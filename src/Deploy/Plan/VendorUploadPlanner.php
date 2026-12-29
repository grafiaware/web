<?php

declare(strict_types=1);

namespace Deploy\Plan;

use Deploy\Config\DeployProfile;
use Deploy\Exception\DeployConfigException;

/**
 * Na testu přeskočí upload vendor/, jen když hash composer.lock sedí
 * s hashem z minulého úspěšného přenosu na tentýž cíl z tohoto stroje.
 * Produkční profil vendor vždy nahrává celý. Obsah vendor/ se nehashuje.
 */
final class VendorUploadPlanner
{
    public function __construct(
        private readonly VendorLockStore $store,
    ) {
    }

    public function decide(
        DeployProfile $profile,
        string $composerLockSha256,
        bool $forceVendor,
        ?string $transportOverride = null,
    ): VendorUploadDecision {
        if ($profile->environment() === EnvironmentKind::Production) {
            return new VendorUploadDecision(
                uploadVendor: true,
                reason: 'produkční profil nahrává vendor celý',
                rememberHashAfterSuccess: false,
            );
        }

        if ($forceVendor) {
            return new VendorUploadDecision(
                uploadVendor: true,
                reason: 'vynuceno --force-vendor',
                rememberHashAfterSuccess: true,
            );
        }

        $target = VendorLockTarget::fromProfile($profile, $transportOverride);
        $stored = $this->store->readHash($target);
        if ($stored === null) {
            return new VendorUploadDecision(
                uploadVendor: true,
                reason: 'chybí uložený hash pro tento cíl',
                rememberHashAfterSuccess: true,
            );
        }

        if (!hash_equals($stored, $composerLockSha256)) {
            return new VendorUploadDecision(
                uploadVendor: true,
                reason: 'hash composer.lock se liší od minulého úspěšného přenosu',
                rememberHashAfterSuccess: true,
            );
        }

        return new VendorUploadDecision(
            uploadVendor: false,
            reason: 'hash composer.lock se shoduje s minulým úspěšným přenosem na tento cíl',
            rememberHashAfterSuccess: false,
        );
    }

    public function rememberSuccessfulUpload(
        DeployProfile $profile,
        string $composerLockSha256,
        ?string $transportOverride = null,
    ): void {
        if ($profile->environment() !== EnvironmentKind::Test) {
            return;
        }

        $this->store->writeHash(
            VendorLockTarget::fromProfile($profile, $transportOverride),
            $composerLockSha256,
        );
    }

    public static function hashComposerLock(string $projectRoot): string
    {
        $path = rtrim($projectRoot, '/') . '/composer.lock';
        if (!is_readable($path)) {
            throw new DeployConfigException(
                'Chybí čitelný composer.lock. Bez něj nelze na testu rozhodnout, zda nahrát vendor/.'
            );
        }

        $hash = hash_file('sha256', $path);
        if ($hash === false) {
            throw new DeployConfigException('Nelze spočítat hash composer.lock.');
        }

        return $hash;
    }

    public static function isVendorRemotePath(string $remoteRelative): bool
    {
        $remoteRelative = ltrim(str_replace('\\', '/', $remoteRelative), '/');

        return $remoteRelative === 'vendor' || str_starts_with($remoteRelative, 'vendor/');
    }

    /**
     * Cesty k nahrání. Manifest zůstává celý kvůli sync-delete.
     *
     * @return array<string, string> remoteRelative => localAbsolute
     */
    public static function uploadEntries(FileManifest $manifest, bool $uploadVendor): array
    {
        if ($uploadVendor) {
            return $manifest->entries();
        }

        $entries = [];
        foreach ($manifest->entries() as $remote => $local) {
            // Z16: zákaz přístupu do vendor/ se nahraje i při přeskočeném vendoru
            if (self::isVendorRemotePath($remote) && $remote !== 'vendor/.htaccess') {
                continue;
            }
            $entries[$remote] = $local;
        }

        return $entries;
    }

    public static function vendorFileCount(FileManifest $manifest): int
    {
        $count = 0;
        foreach ($manifest->remotePaths() as $remote) {
            if (self::isVendorRemotePath($remote)) {
                $count++;
            }
        }

        return $count;
    }
}
