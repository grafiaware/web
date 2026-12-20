<?php

declare(strict_types=1);

namespace Deploy\Transport;

use Deploy\Config\DeployProfile;
use Deploy\Exception\DeployConfigException;

final class TransportFactory
{
    public function create(DeployProfile $profile, ?string $transportOverride = null): TransportInterface
    {
        $type = strtolower($transportOverride ?? $profile->transport());
        $creds = $profile->credentials();
        $host = (string) ($creds['host'] ?? '');
        $user = (string) ($creds['user'] ?? '');
        $password = (string) ($creds['password'] ?? '');
        if ($host === '' || $user === '') {
            throw new DeployConfigException(
                "Profil {$profile->id()}: chybí credentials host/user (env nebo deploy.local.php)."
            );
        }

        $timeout = max(1, (int) ($creds['timeout'] ?? 90));

        return match ($type) {
            'ftp' => new FtpTransport(
                host: $host,
                user: $user,
                password: $password,
                remoteRoot: $profile->remoteRoot(),
                port: (int) ($creds['port'] ?? 21),
                ssl: (bool) ($creds['ssl'] ?? false),
                timeout: $timeout,
            ),
            'sftp' => new SftpTransport(
                host: $host,
                user: $user,
                password: $password,
                remoteRoot: $profile->remoteRoot(),
                port: (int) ($creds['port'] ?? 22),
                privateKeyPath: isset($creds['private_key']) ? (string) $creds['private_key'] : null,
                publicKeyPath: isset($creds['public_key']) ? (string) $creds['public_key'] : null,
                timeout: $timeout,
            ),
            default => throw new DeployConfigException("Nepodporovaný transport: {$type}"),
        };
    }
}
