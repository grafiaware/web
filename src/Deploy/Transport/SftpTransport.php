<?php

declare(strict_types=1);

namespace Deploy\Transport;

use Deploy\Exception\DeployTransportException;

/**
 * SFTP transport (kód ve stejné PR jako FTP; provozní config odložena).
 * Vyžaduje PHP rozšíření ssh2 (ext-ssh2).
 */
final class SftpTransport implements TransportInterface
{
    /** @var resource|null */
    private $connection = null;

    /** @var resource|\SSH2\Sftp|null */
    private $sftp = null;

    public function __construct(
        private readonly string $host,
        private readonly string $user,
        private readonly string $password,
        private readonly string $remoteRoot,
        private readonly int $port = 22,
        private readonly ?string $privateKeyPath = null,
        private readonly ?string $publicKeyPath = null,
        private readonly int $timeout = 90,
    ) {
    }

    public function connect(): void
    {
        if (!function_exists('ssh2_connect')) {
            throw new DeployTransportException(
                'SFTP vyžaduje PHP rozšíření ssh2 (ext-ssh2). Provozní SFTP config je odložena; použijte FTP.'
            );
        }

        $connection = @ssh2_connect($this->host, $this->port);
        if ($connection === false) {
            throw new DeployTransportException("SFTP/SSH připojení k {$this->host}:{$this->port} selhalo.");
        }

        $authenticated = false;
        if ($this->privateKeyPath !== null && $this->privateKeyPath !== '') {
            $pub = $this->publicKeyPath ?? ($this->privateKeyPath . '.pub');
            $authenticated = @ssh2_auth_pubkey_file($connection, $this->user, $pub, $this->privateKeyPath, $this->password);
        }
        if (!$authenticated) {
            $authenticated = @ssh2_auth_password($connection, $this->user, $this->password);
        }
        if (!$authenticated) {
            throw new DeployTransportException("SFTP autentizace uživatele {$this->user} selhala.");
        }

        $sftp = @ssh2_sftp($connection);
        if ($sftp === false) {
            throw new DeployTransportException('Inicializace SFTP subsystému selhala.');
        }

        $root = $this->normalizeRemoteRoot($this->remoteRoot);
        if ($root !== '') {
            $rootUrl = $this->sftpUrl($sftp, $root);
            if (!is_dir($rootUrl)) {
                throw new DeployTransportException(
                    "SFTP remote root „{$root}“ neexistuje nebo není přístupný (očekává se doménová složka)."
                );
            }
        }

        $this->connection = $connection;
        $this->sftp = $sftp;
        // $this->timeout je připraveno pro budoucí timeout při connect (ext-ssh2 API je omezené).
    }

    public function disconnect(): void
    {
        $this->sftp = null;
        $this->connection = null;
    }

    public function reconnect(): void
    {
        $this->disconnect();
        $this->connect();
    }

    public function put(string $localAbsolutePath, string $remoteRelativePath): void
    {
        $sftp = $this->requireSftp();
        $remoteRelativePath = $this->normalizeRelative($remoteRelativePath);
        $dir = dirname($remoteRelativePath);
        if ($dir !== '.' && $dir !== '') {
            $this->mkdir($dir);
        }

        $target = $this->absoluteRemote($remoteRelativePath);
        $stream = @fopen($this->sftpUrl($sftp, $target), 'w');
        if ($stream === false) {
            throw new DeployTransportException("SFTP open pro zápis selhal: {$remoteRelativePath}");
        }

        $data = @file_get_contents($localAbsolutePath);
        if ($data === false) {
            fclose($stream);
            throw new DeployTransportException("Nelze číst lokální soubor: {$localAbsolutePath}");
        }

        $written = fwrite($stream, $data);
        fclose($stream);
        if ($written === false) {
            throw new DeployTransportException("SFTP zápis selhal: {$remoteRelativePath}");
        }
    }

    public function mkdir(string $remoteRelativePath): void
    {
        $sftp = $this->requireSftp();
        $remoteRelativePath = $this->normalizeRelative($remoteRelativePath);
        if ($remoteRelativePath === '' || $remoteRelativePath === '.') {
            return;
        }

        $parts = explode('/', $remoteRelativePath);
        $current = '';
        foreach ($parts as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            $current = $current === '' ? $part : $current . '/' . $part;
            $absolute = $this->absoluteRemote($current);
            $url = $this->sftpUrl($sftp, $absolute);
            if (is_dir($url)) {
                continue;
            }
            if (!@ssh2_sftp_mkdir($sftp, $absolute, 0755, true) && !is_dir($url)) {
                throw new DeployTransportException("SFTP mkdir selhal: {$current}");
            }
        }
    }

    public function exists(string $remoteRelativePath): bool
    {
        $sftp = $this->requireSftp();
        $remoteRelativePath = $this->normalizeRelative($remoteRelativePath);
        $url = $this->sftpUrl($sftp, $this->absoluteRemote($remoteRelativePath));

        return file_exists($url);
    }

    public function fileSize(string $remoteRelativePath): ?int
    {
        $sftp = $this->requireSftp();
        $url = $this->sftpUrl($sftp, $this->absoluteRemote($this->normalizeRelative($remoteRelativePath)));
        clearstatcache(true, $url);
        $stat = @stat($url);

        return is_array($stat) && isset($stat['size']) ? (int) $stat['size'] : null;
    }

    public function supportsFileSize(string $probeRelativePath): bool
    {
        return true;
    }

    public function listFiles(string $remoteRelativePath = ''): array
    {
        $sftp = $this->requireSftp();
        $base = $this->normalizeRelative($remoteRelativePath);
        $files = [];
        $this->collectFiles($sftp, $base, $files);

        return $files;
    }

    public function delete(string $remoteRelativePath): void
    {
        $sftp = $this->requireSftp();
        $remoteRelativePath = $this->normalizeRelative($remoteRelativePath);
        if ($remoteRelativePath === '') {
            throw new DeployTransportException('SFTP delete odmítá smazat remote root.');
        }

        $absolute = $this->absoluteRemote($remoteRelativePath);
        $url = $this->sftpUrl($sftp, $absolute);

        if (is_dir($url)) {
            $children = $this->listFiles($remoteRelativePath);
            usort($children, static fn (string $a, string $b): int => substr_count($b, '/') <=> substr_count($a, '/'));
            foreach ($children as $child) {
                if (!@ssh2_sftp_unlink($sftp, $this->absoluteRemote($child))) {
                    throw new DeployTransportException("SFTP delete souboru selhal: {$child}");
                }
            }
            $this->removeEmptyDirs($sftp, $remoteRelativePath);
            return;
        }

        if (!@ssh2_sftp_unlink($sftp, $absolute)) {
            throw new DeployTransportException("SFTP delete selhal: {$remoteRelativePath}");
        }
    }

    /**
     * @param resource|\SSH2\Sftp $sftp
     * @param list<string> $files
     */
    private function collectFiles(mixed $sftp, string $dir, array &$files): void
    {
        $absolute = $this->absoluteRemote($dir);
        $url = $this->sftpUrl($sftp, $absolute);
        $handle = @opendir($url);
        if ($handle === false) {
            return;
        }

        while (($name = readdir($handle)) !== false) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $relative = $dir === '' ? $name : $dir . '/' . $name;
            $childUrl = $this->sftpUrl($sftp, $this->absoluteRemote($relative));
            if (is_dir($childUrl)) {
                $this->collectFiles($sftp, $relative, $files);
                continue;
            }
            $files[] = $relative;
        }
        closedir($handle);
    }

    /**
     * @param resource|\SSH2\Sftp $sftp
     */
    private function removeEmptyDirs(mixed $sftp, string $dir): void
    {
        $absolute = $this->absoluteRemote($dir);
        $url = $this->sftpUrl($sftp, $absolute);
        $handle = @opendir($url);
        if ($handle !== false) {
            while (($name = readdir($handle)) !== false) {
                if ($name === '.' || $name === '..') {
                    continue;
                }
                $relative = $dir . '/' . $name;
                $childUrl = $this->sftpUrl($sftp, $this->absoluteRemote($relative));
                if (is_dir($childUrl)) {
                    $this->removeEmptyDirs($sftp, $relative);
                }
            }
            closedir($handle);
        }
        @ssh2_sftp_rmdir($sftp, $absolute);
    }

    /**
     * @return resource|\SSH2\Sftp
     */
    private function requireSftp(): mixed
    {
        if ($this->sftp === null) {
            throw new DeployTransportException('SFTP není připojeno. Zavolejte connect().');
        }

        return $this->sftp;
    }

    /**
     * @param resource|\SSH2\Sftp $sftp
     */
    private function sftpUrl(mixed $sftp, string $absolutePath): string
    {
        $id = intval($sftp);

        return "ssh2.sftp://{$id}/{$absolutePath}";
    }

    private function absoluteRemote(string $relative): string
    {
        $root = $this->normalizeRemoteRoot($this->remoteRoot);
        $relative = $this->normalizeRelative($relative);
        if ($root === '') {
            return $relative;
        }
        if ($relative === '') {
            return $root;
        }

        return $root . '/' . $relative;
    }

    private function normalizeRemoteRoot(string $root): string
    {
        return trim(str_replace('\\', '/', $root), '/');
    }

    private function normalizeRelative(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $path = ltrim($path, '/');
        if (str_contains($path, '..')) {
            throw new DeployTransportException("Nepovolená relativní cesta: {$path}");
        }

        return $path;
    }
}
