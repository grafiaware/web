<?php

declare(strict_types=1);

namespace Deploy\Plan;

use Deploy\Exception\DeployConfigException;

/**
 * Seznam lokálních souborů k nahrání a jejich relativních remote cest.
 */
final class FileManifest
{
    /**
     * @param array<string, string> $entries remoteRelative => localAbsolute
     */
    public function __construct(
        private readonly array $entries,
    ) {
    }

    /**
     * @return array<string, string> remoteRelative => localAbsolute
     */
    public function entries(): array
    {
        return $this->entries;
    }

    /**
     * @return list<string>
     */
    public function remotePaths(): array
    {
        return array_keys($this->entries);
    }

    public function count(): int
    {
        return count($this->entries);
    }

    public function containsRemote(string $remoteRelative): bool
    {
        $remoteRelative = ltrim(str_replace('\\', '/', $remoteRelative), '/');

        return array_key_exists($remoteRelative, $this->entries);
    }

    /**
     * Sestaví manifest z project rootu podle PathRules.
     */
    public static function buildFromProjectRoot(string $projectRoot, PathRules $rules): self
    {
        $projectRoot = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $entries = [];

        foreach ($rules->includePrefixes() as $prefix) {
            $prefix = ltrim(str_replace('\\', '/', $prefix), '/');
            $absolute = $projectRoot . '/' . $prefix;

            if (is_file($absolute)) {
                $relative = $prefix;
                if (!$rules->isExcluded($relative) && !$rules->isProtected($relative)) {
                    $entries[$relative] = $absolute;
                }
                continue;
            }

            if (!is_dir($absolute)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($absolute, \FilesystemIterator::SKIP_DOTS)
            );

            /** @var \SplFileInfo $file */
            foreach ($iterator as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                $full = str_replace('\\', '/', $file->getPathname());
                $relative = ltrim(substr($full, strlen($projectRoot)), '/');
                if ($rules->isExcluded($relative) || $rules->isProtected($relative)) {
                    continue;
                }
                if (!$rules->isManagedRelative($relative)) {
                    continue;
                }
                $entries[$relative] = $full;
            }
        }

        foreach ($rules->denyFiles() as $remote => $source) {
            if ($remote === 'vendor/.htaccess' && !$rules->isManagedRelative($remote)) {
                continue;
            }
            $absolute = $projectRoot . '/' . $source;
            if (!is_file($absolute)) {
                throw new DeployConfigException("Chybí zákaz přístupu $source pro $remote.");
            }
            $entries[$remote] = $absolute;
        }

        ksort($entries);

        return new self($entries);
    }
}
