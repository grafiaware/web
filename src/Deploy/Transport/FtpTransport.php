<?php

declare(strict_types=1);

namespace Deploy\Transport;

use Deploy\Exception\DeployTransportException;
use FTP\Connection;

/**
 * FTP transport (provozní MVP). Pasivní režim; remote root = doménová složka.
 */
final class FtpTransport implements TransportInterface
{
    private Connection|false|null $connection = null;

    public function __construct(
        private readonly string $host,
        private readonly string $user,
        private readonly string $password,
        private readonly string $remoteRoot,
        private readonly int $port = 21,
        private readonly bool $ssl = false,
        private readonly int $timeout = 90,
    ) {
    }

    public function connect(): void
    {
        if (!function_exists('ftp_connect')) {
            throw new DeployTransportException('PHP rozšíření ftp není dostupné.');
        }

        $connection = $this->ssl
            ? @ftp_ssl_connect($this->host, $this->port, $this->timeout)
            : @ftp_connect($this->host, $this->port, $this->timeout);

        if ($connection === false) {
            throw new DeployTransportException("FTP připojení k {$this->host}:{$this->port} selhalo.");
        }

        if (!@ftp_login($connection, $this->user, $this->password)) {
            @ftp_close($connection);
            throw new DeployTransportException("FTP přihlášení uživatele {$this->user} selhalo.");
        }

        if (!@ftp_pasv($connection, true)) {
            @ftp_close($connection);
            throw new DeployTransportException('FTP pasivní režim se nepodařilo zapnout.');
        }

        $root = $this->normalizeRemoteRoot($this->remoteRoot);
        if ($root !== '' && !@ftp_chdir($connection, $root)) {
            @ftp_close($connection);
            throw new DeployTransportException(
                "FTP remote root „{$root}“ neexistuje nebo není přístupný (očekává se doménová složka)."
            );
        }

        $this->connection = $connection;
    }

    public function disconnect(): void
    {
        if ($this->connection instanceof Connection) {
            @ftp_close($this->connection);
        }
        $this->connection = null;
    }

    public function put(string $localAbsolutePath, string $remoteRelativePath): void
    {
        $connection = $this->requireConnection();
        $remoteRelativePath = $this->normalizeRelative($remoteRelativePath);
        $dir = dirname($remoteRelativePath);
        if ($dir !== '.' && $dir !== '') {
            $this->mkdir($dir);
        }

        if (!@ftp_put($connection, $remoteRelativePath, $localAbsolutePath, FTP_BINARY)) {
            throw new DeployTransportException("FTP upload selhal: {$remoteRelativePath}");
        }
    }

    public function mkdir(string $remoteRelativePath): void
    {
        $connection = $this->requireConnection();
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
            if ($this->isDirectory($current)) {
                continue;
            }
            if (!@ftp_mkdir($connection, $current)) {
                // Race / existuje — ověř znovu
                if (!$this->isDirectory($current)) {
                    throw new DeployTransportException("FTP mkdir selhal: {$current}");
                }
            }
        }
    }

    public function exists(string $remoteRelativePath): bool
    {
        $connection = $this->requireConnection();
        $remoteRelativePath = $this->normalizeRelative($remoteRelativePath);
        if ($remoteRelativePath === '') {
            return true;
        }

        $size = @ftp_size($connection, $remoteRelativePath);
        if ($size >= 0) {
            return true;
        }

        return $this->isDirectory($remoteRelativePath);
    }

    public function listFiles(string $remoteRelativePath = ''): array
    {
        $connection = $this->requireConnection();
        $base = $this->normalizeRelative($remoteRelativePath);
        $files = [];
        $this->collectFiles($connection, $base, $files);

        return $files;
    }

    public function delete(string $remoteRelativePath): void
    {
        $connection = $this->requireConnection();
        $remoteRelativePath = $this->normalizeRelative($remoteRelativePath);
        if ($remoteRelativePath === '') {
            throw new DeployTransportException('FTP delete odmítá smazat remote root.');
        }

        if ($this->isDirectory($remoteRelativePath)) {
            $children = $this->listFiles($remoteRelativePath);
            // Smazat soubory od nejhlubších
            usort($children, static fn (string $a, string $b): int => substr_count($b, '/') <=> substr_count($a, '/'));
            foreach ($children as $child) {
                if (!@ftp_delete($connection, $child)) {
                    throw new DeployTransportException("FTP delete souboru selhal: {$child}");
                }
            }
            $this->removeEmptyDirs($connection, $remoteRelativePath);
            return;
        }

        if (!@ftp_delete($connection, $remoteRelativePath)) {
            throw new DeployTransportException("FTP delete selhal: {$remoteRelativePath}");
        }
    }

    /**
     * @param list<string> $files
     */
    private function collectFiles(Connection $connection, string $dir, array &$files): void
    {
        $listPath = $dir === '' ? '.' : $dir;
        $listing = @ftp_nlist($connection, $listPath);
        if ($listing === false) {
            return;
        }

        foreach ($listing as $entry) {
            $name = basename(str_replace('\\', '/', $entry));
            if ($name === '.' || $name === '..') {
                continue;
            }
            $relative = $dir === '' ? $name : $dir . '/' . $name;
            if ($this->isDirectory($relative)) {
                $this->collectFiles($connection, $relative, $files);
                continue;
            }
            $files[] = $relative;
        }
    }

    private function removeEmptyDirs(Connection $connection, string $dir): void
    {
        $listing = @ftp_nlist($connection, $dir);
        if ($listing === false) {
            return;
        }

        foreach ($listing as $entry) {
            $name = basename(str_replace('\\', '/', $entry));
            if ($name === '.' || $name === '..') {
                continue;
            }
            $relative = $dir . '/' . $name;
            if ($this->isDirectory($relative)) {
                $this->removeEmptyDirs($connection, $relative);
            }
        }

        @ftp_rmdir($connection, $dir);
    }

    private function isDirectory(string $remoteRelativePath): bool
    {
        $connection = $this->requireConnection();
        $cwd = @ftp_pwd($connection);
        if ($cwd === false) {
            return false;
        }
        $ok = @ftp_chdir($connection, $remoteRelativePath);
        @ftp_chdir($connection, $cwd);

        return $ok;
    }

    private function requireConnection(): Connection
    {
        if (!$this->connection instanceof Connection) {
            throw new DeployTransportException('FTP není připojeno. Zavolejte connect().');
        }

        return $this->connection;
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
