<?php

declare(strict_types=1);

namespace Deploy\Config;

use Deploy\Plan\EnvironmentKind;
use Deploy\Plan\PathRules;

/**
 * Multi-site profil: site + environment + remote root + transport + path rules.
 */
final class DeployProfile
{
    /**
     * @param array<string, mixed> $credentials host/user/password/port/…
     */
    public function __construct(
        private readonly string $id,
        private readonly string $site,
        private readonly EnvironmentKind $environment,
        private readonly string $remoteRoot,
        private readonly string $transport,
        private readonly PathRules $pathRules,
        private readonly array $credentials,
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function site(): string
    {
        return $this->site;
    }

    public function environment(): EnvironmentKind
    {
        return $this->environment;
    }

    public function remoteRoot(): string
    {
        return $this->remoteRoot;
    }

    public function transport(): string
    {
        return $this->transport;
    }

    public function pathRules(): PathRules
    {
        return $this->pathRules;
    }

    /**
     * @return array<string, mixed>
     */
    public function credentials(): array
    {
        return $this->credentials;
    }
}
