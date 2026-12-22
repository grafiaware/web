<?php

declare(strict_types=1);

namespace Deploy\Plan;

use Deploy\Config\DeployProfile;

/**
 * Cíl, ke kterému se váže uložený hash composer.lock.
 * Jiný profil, host, port nebo remote_root = jiný cíl, žádný minulý přenos.
 */
final class VendorLockTarget
{
    public function __construct(
        private readonly string $profileId,
        private readonly string $host,
        private readonly int $port,
        private readonly string $remoteRoot,
    ) {
    }

    public static function fromProfile(DeployProfile $profile, ?string $transportOverride = null): self
    {
        $transport = strtolower($transportOverride ?? $profile->transport());
        $credentials = $profile->credentials();
        $defaultPort = $transport === 'sftp' ? 22 : 21;
        $port = (int) ($credentials['port'] ?? $defaultPort);
        if ($port <= 0) {
            $port = $defaultPort;
        }

        return new self(
            profileId: $profile->id(),
            host: strtolower(trim((string) ($credentials['host'] ?? ''))),
            port: $port,
            remoteRoot: trim($profile->remoteRoot()),
        );
    }

    public function profileId(): string
    {
        return $this->profileId;
    }

    public function host(): string
    {
        return $this->host;
    }

    public function port(): int
    {
        return $this->port;
    }

    public function remoteRoot(): string
    {
        return $this->remoteRoot;
    }

    public function key(): string
    {
        return hash('sha256', implode("\n", [
            $this->profileId,
            $this->host,
            (string) $this->port,
            $this->remoteRoot,
        ]));
    }
}
