<?php

declare(strict_types=1);

namespace Deploy\Plan;

use Deploy\Exception\DeployConfigException;

/**
 * Lokální stav hashe composer.lock po úspěšném nahrání vendoru.
 * Soubor leží v kořeni repa vedle deploy.local.php, mimo git a mimo hosting.
 */
final class VendorLockStore
{
    public const FILE_NAME = 'deploy.vendor-lock.json';

    public function __construct(
        private readonly string $stateFile,
    ) {
    }

    public static function inProjectRoot(string $projectRoot): self
    {
        return new self(rtrim($projectRoot, '/') . '/' . self::FILE_NAME);
    }

    public function stateFile(): string
    {
        return $this->stateFile;
    }

    public function readHash(VendorLockTarget $target): ?string
    {
        $data = $this->readAll();
        $entry = $data['targets'][$target->key()] ?? null;
        if (!is_array($entry)) {
            return null;
        }
        $hash = $entry['composer_lock_sha256'] ?? null;
        if (!is_string($hash) || $hash === '') {
            return null;
        }
        if (($entry['profile'] ?? null) !== $target->profileId()
            || ($entry['host'] ?? null) !== $target->host()
            || (int) ($entry['port'] ?? 0) !== $target->port()
            || ($entry['remote_root'] ?? null) !== $target->remoteRoot()
        ) {
            return null;
        }

        return $hash;
    }

    public function writeHash(VendorLockTarget $target, string $composerLockSha256): void
    {
        $data = $this->readAll();
        $data['version'] = 1;
        $data['targets'][$target->key()] = [
            'profile' => $target->profileId(),
            'host' => $target->host(),
            'port' => $target->port(),
            'remote_root' => $target->remoteRoot(),
            'composer_lock_sha256' => $composerLockSha256,
        ];

        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new DeployConfigException('Nelze zapsat stav hashe composer.lock.');
        }

        $tmp = $this->stateFile . '.tmp';
        if (file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
            throw new DeployConfigException('Nelze zapsat stav hashe composer.lock do ' . $tmp);
        }
        if (!rename($tmp, $this->stateFile)) {
            @unlink($tmp);
            throw new DeployConfigException('Nelze uložit stav hashe composer.lock do ' . $this->stateFile);
        }
    }

    /**
     * @return array{version?: int, targets: array<string, mixed>}
     */
    private function readAll(): array
    {
        if (!is_file($this->stateFile)) {
            return ['version' => 1, 'targets' => []];
        }

        $raw = file_get_contents($this->stateFile);
        if ($raw === false || trim($raw) === '') {
            return ['version' => 1, 'targets' => []];
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            // Poškozený stav = žádný minulý přenos, vendor se nahraje celý.
            return ['version' => 1, 'targets' => []];
        }

        if (!is_array($decoded) || !isset($decoded['targets']) || !is_array($decoded['targets'])) {
            return ['version' => 1, 'targets' => []];
        }

        return [
            'version' => 1,
            'targets' => $decoded['targets'],
        ];
    }
}
