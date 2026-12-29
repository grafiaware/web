<?php

declare(strict_types=1);

namespace Deploy\Config;

use Deploy\Exception\DeployConfigException;
use Deploy\Plan\EnvironmentKind;
use Deploy\Plan\PathRules;

/**
 * Načte profily z deploy.local.php / deploy.example.php a credentials z env.
 */
final class ConfigLoader
{
    public function __construct(
        private readonly string $projectRoot,
    ) {
    }

    /**
     * @return array{default_profile: string, profiles: array<string, DeployProfile>}
     */
    public function load(): array
    {
        $config = $this->loadPhpConfig();
        $default = (string) ($config['default_profile'] ?? 'najdisi-test');
        $rawProfiles = $config['profiles'] ?? null;
        if (!is_array($rawProfiles) || $rawProfiles === []) {
            throw new DeployConfigException('V konfiguraci chybí profiles.');
        }

        $profiles = [];
        foreach ($rawProfiles as $id => $raw) {
            if (!is_array($raw)) {
                throw new DeployConfigException("Profil {$id} musí být pole.");
            }
            $profiles[(string) $id] = $this->hydrateProfile((string) $id, $raw);
        }

        return [
            'default_profile' => $default,
            'profiles' => $profiles,
        ];
    }

    public function getProfile(string $id): DeployProfile
    {
        $loaded = $this->load();
        if (!isset($loaded['profiles'][$id])) {
            $known = implode(', ', array_keys($loaded['profiles']));
            throw new DeployConfigException("Neznámý profil „{$id}“. Dostupné: {$known}");
        }

        return $loaded['profiles'][$id];
    }

    public function defaultProfileId(): string
    {
        return $this->load()['default_profile'];
    }

    /**
     * @return array<string, mixed>
     */
    private function loadPhpConfig(): array
    {
        $candidates = [
            $this->projectRoot . '/deploy.local.php',
            $this->projectRoot . '/deploy.example.php',
        ];

        foreach ($candidates as $path) {
            if (!is_readable($path)) {
                continue;
            }
            /** @var mixed $data */
            $data = require $path;
            if (!is_array($data)) {
                throw new DeployConfigException("Config {$path} musí vracet pole.");
            }

            return $data;
        }

        throw new DeployConfigException(
            'Chybí deploy.local.php (nebo deploy.example.php). Zkopírujte deploy.example.php a doplňte credentials.'
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function hydrateProfile(string $id, array $raw): DeployProfile
    {
        $site = (string) ($raw['site'] ?? '');
        if ($site === '') {
            throw new DeployConfigException("Profil {$id}: chybí site.");
        }

        $environment = EnvironmentKind::fromString((string) ($raw['environment'] ?? 'test'));
        // Doménová složka: 'revoluce.org' (relativně k login CWD), '/revoluce.org' (absolutní),
        // nebo '.' (login CWD už je app root). Prázdný string zakázán.
        $remoteRoot = (string) ($raw['remote_root'] ?? '');
        if (trim($remoteRoot) === '') {
            throw new DeployConfigException(
                "Profil {$id}: chybí remote_root (doménová složka relativně k FTP login CWD,"
                . " např. revoluce.org; nebo /revoluce.org; nebo .)."
            );
        }

        $transport = strtolower((string) ($raw['transport'] ?? 'ftp'));
        if (!in_array($transport, ['ftp', 'sftp'], true)) {
            throw new DeployConfigException("Profil {$id}: transport musí být ftp nebo sftp.");
        }

        $includes = $raw['include'] ?? DefaultPathSets::commonIncludes();
        $excludes = $raw['exclude'] ?? DefaultPathSets::commonExcludes($site);
        $protect = $raw['protect'] ?? DefaultPathSets::commonProtect();
        if (!is_array($includes) || !is_array($excludes) || !is_array($protect)) {
            throw new DeployConfigException("Profil {$id}: include/exclude/protect musí být seznamy.");
        }

        /** @var list<string> $includes */
        /** @var list<string> $excludes */
        /** @var list<string> $protect */
        $includes = array_values(array_map('strval', $includes));
        $excludes = array_values(array_map('strval', $excludes));
        $protect = array_values(array_map('strval', $protect));

        $credentials = is_array($raw['credentials'] ?? null) ? $raw['credentials'] : [];
        $credentials = $this->mergeEnvCredentials($id, $transport, $credentials);

        return new DeployProfile(
            id: $id,
            site: $site,
            environment: $environment,
            remoteRoot: $remoteRoot,
            transport: $transport,
            pathRules: new PathRules($includes, $excludes, $protect, DefaultPathSets::denyFiles($site)),
            credentials: $credentials,
        );
    }

    /**
     * @param array<string, mixed> $credentials
     * @return array<string, mixed>
     */
    private function mergeEnvCredentials(string $profileId, string $transport, array $credentials): array
    {
        $prefix = strtoupper(str_replace('-', '_', $profileId));
        $generic = $transport === 'sftp' ? 'DEPLOY_SFTP' : 'DEPLOY_FTP';

        $map = [
            'host' => ["DEPLOY_{$prefix}_HOST", "{$generic}_HOST", 'DEPLOY_HOST'],
            'user' => ["DEPLOY_{$prefix}_USER", "{$generic}_USER", 'DEPLOY_USER'],
            'password' => ["DEPLOY_{$prefix}_PASSWORD", "{$generic}_PASSWORD", 'DEPLOY_PASSWORD'],
            'port' => ["DEPLOY_{$prefix}_PORT", "{$generic}_PORT", 'DEPLOY_PORT'],
            'private_key' => ["DEPLOY_{$prefix}_PRIVATE_KEY", 'DEPLOY_SFTP_PRIVATE_KEY'],
            'public_key' => ["DEPLOY_{$prefix}_PUBLIC_KEY", 'DEPLOY_SFTP_PUBLIC_KEY'],
        ];

        foreach ($map as $key => $envNames) {
            foreach ($envNames as $envName) {
                $value = getenv($envName);
                if ($value !== false && $value !== '') {
                    $credentials[$key] = $key === 'port' ? (int) $value : $value;
                    break;
                }
            }
        }

        return $credentials;
    }
}
