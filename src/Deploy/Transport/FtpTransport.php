<?php

declare(strict_types=1);

namespace Deploy\Transport;

use Deploy\Exception\DeployConnectionException;
use Deploy\Exception\DeployTransportException;
use FTP\Connection;

/**
 * FTP transport (provozní MVP). Pasivní režim.
 * Po loginu chdir na remote root (doménová složka) — viz {@see FtpRemoteRootPath}.
 */
final class FtpTransport implements TransportInterface
{
    private Connection|false|null $connection = null;

    /** @var array<string, true> Složky už ověřené / vytvořené v tomto spojení */
    private array $knownDirs = [];

    private ?bool $sizeSupported = null;

    /** Pracovní složka remote rootu po připojení. */
    private ?string $rootCwd = null;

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

    public function host(): string
    {
        return $this->host;
    }

    public function port(): int
    {
        return $this->port;
    }

    public function timeout(): int
    {
        return $this->timeout;
    }

    public function connect(): void
    {
        if (!function_exists('ftp_connect')) {
            throw new DeployTransportException('PHP rozšíření ftp není dostupné.');
        }

        $this->knownDirs = [];
        $this->sizeSupported = null;

        $connection = $this->ssl
            ? @ftp_ssl_connect($this->host, $this->port, $this->timeout)
            : @ftp_connect($this->host, $this->port, $this->timeout);

        if ($connection === false) {
            throw new DeployTransportException(
                "FTP připojení k {$this->host}:{$this->port} selhalo (timeout {$this->timeout} s)."
            );
        }

        if (defined('FTP_TIMEOUT_SEC')) {
            @ftp_set_option($connection, FTP_TIMEOUT_SEC, $this->timeout);
        }

        if (!@ftp_login($connection, $this->user, $this->password)) {
            @ftp_close($connection);
            throw new DeployTransportException("FTP přihlášení uživatele {$this->user} selhalo.");
        }

        if (!@ftp_pasv($connection, true)) {
            @ftp_close($connection);
            throw new DeployTransportException('FTP pasivní režim se nepodařilo zapnout.');
        }

        $pwd = @ftp_pwd($connection);
        $pwdForCandidates = is_string($pwd) ? $pwd : null;
        $candidates = FtpRemoteRootPath::chdirCandidates($this->remoteRoot, $pwdForCandidates);
        if ($candidates !== []) {
            $changed = false;
            foreach ($candidates as $candidate) {
                if (@ftp_chdir($connection, $candidate)) {
                    $changed = true;
                    break;
                }
            }
            if (!$changed) {
                $hintNames = $this->listNamesForHint($connection);
                @ftp_close($connection);
                throw new DeployTransportException($this->remoteRootFailureMessage(
                    FtpRemoteRootPath::displayName($this->remoteRoot),
                    $pwdForCandidates,
                    $candidates,
                    $hintNames,
                ));
            }
        }

        $rootCwd = @ftp_pwd($connection);
        $this->rootCwd = is_string($rootCwd) ? $rootCwd : null;
        @ftp_raw($connection, 'TYPE I');

        $this->connection = $connection;
    }

    public function reconnect(): void
    {
        if ($this->connection instanceof Connection) {
            // Rozbité spojení nemusí odpovědět na QUIT.
            @ftp_set_option($this->connection, FTP_TIMEOUT_SEC, 2);
        }
        $this->disconnect();
        sleep(1);
        $this->connect();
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

        $warning = '';
        set_error_handler(static function (int $errno, string $message) use (&$warning): bool {
            $warning = $message;

            return true;
        });
        try {
            $ok = ftp_put($connection, $remoteRelativePath, $localAbsolutePath, FTP_BINARY);
        } finally {
            restore_error_handler();
        }
        if (!$ok) {
            $detail = $warning !== '' ? " ({$warning})" : '';
            throw new DeployTransportException("FTP upload selhal: {$remoteRelativePath}{$detail}");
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
            if (isset($this->knownDirs[$current]) || $this->isDirectory($current)) {
                $this->knownDirs[$current] = true;
                continue;
            }
            if (!@ftp_mkdir($connection, $current)) {
                // Race / existuje — ověř znovu
                if (!$this->isDirectory($current)) {
                    throw new DeployTransportException("FTP mkdir selhal: {$current}");
                }
            }
            $this->knownDirs[$current] = true;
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

    public function fileSize(string $remoteRelativePath): ?int
    {
        $connection = $this->requireConnection();
        $path = $this->normalizeRelative($remoteRelativePath);
        $size = FtpSizeSupport::parseSize(@ftp_raw($connection, 'SIZE ' . $path));
        if ($size === null) {
            // Chybějící soubor hlásíme jen na funkčním spojení ve správné složce.
            $this->assertHealthy();
        }

        return $size;
    }

    private function assertHealthy(): void
    {
        $cwd = @ftp_pwd($this->requireConnection());
        if (!is_string($cwd)) {
            throw new DeployConnectionException('FTP spojení neodpovídá nebo je rozsynchronizované.');
        }
        if ($this->rootCwd !== null && $cwd !== $this->rootCwd) {
            throw new DeployConnectionException("FTP spojení je ve složce {$cwd} místo {$this->rootCwd}.");
        }
    }

    public function supportsFileSize(string $probeRelativePath): bool
    {
        if ($this->sizeSupported !== null) {
            return $this->sizeSupported;
        }
        $connection = $this->requireConnection();
        $path = $this->normalizeRelative($probeRelativePath);
        @ftp_raw($connection, 'TYPE I');
        $sizeReply = @ftp_raw($connection, 'SIZE ' . $path);
        $featReply = @ftp_raw($connection, 'FEAT');

        return $this->sizeSupported = FtpSizeSupport::isSupported($sizeReply, $featReply);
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
        if (isset($this->knownDirs[$remoteRelativePath])) {
            return true;
        }

        $connection = $this->requireConnection();
        $cwd = @ftp_pwd($connection);
        if ($cwd === false) {
            throw new DeployConnectionException('FTP spojení neodpovídá nebo je rozsynchronizované.');
        }
        $ok = @ftp_chdir($connection, $remoteRelativePath);
        if (!@ftp_chdir($connection, $cwd)) {
            throw new DeployConnectionException("FTP návrat do složky {$cwd} selhal.");
        }
        if ($ok) {
            $this->knownDirs[$remoteRelativePath] = true;
        }

        return $ok;
    }

    private function requireConnection(): Connection
    {
        if (!$this->connection instanceof Connection) {
            throw new DeployTransportException('FTP není připojeno. Zavolejte connect().');
        }

        return $this->connection;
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

    /**
     * @param list<string> $candidates
     * @param list<string> $hintNames
     */
    private function remoteRootFailureMessage(
        string $displayRoot,
        ?string $pwd,
        array $candidates,
        array $hintNames,
    ): string {
        $pwdLabel = $pwd ?? '(neznámé)';
        $tried = implode(', ', array_map(
            static fn (string $c): string => '„' . $c . '“',
            $candidates,
        ));
        $available = $hintNames === []
            ? '(listing CWD nedostupný)'
            : implode(', ', $hintNames);

        return "FTP remote root „{$displayRoot}“ neexistuje nebo není přístupný"
            . " z CWD „{$pwdLabel}“ (očekává se doménová složka)."
            . " Zkoušeno: {$tried}. Položky v login CWD: {$available}."
            . ' Tip: remote_root = jméno složky relativně k CWD po loginu (např. revoluce.org),'
            . ' nebo absolutní FTP cesta (/revoluce.org), nebo „.“ pokud login CWD už je app root.';
    }

    /**
     * @return list<string>
     */
    private function listNamesForHint(Connection $connection): array
    {
        $listing = @ftp_nlist($connection, '.');
        if ($listing === false) {
            return [];
        }

        $names = [];
        foreach ($listing as $entry) {
            $name = basename(str_replace('\\', '/', (string) $entry));
            if ($name === '.' || $name === '..' || $name === '') {
                continue;
            }
            $names[] = $name;
        }
        sort($names);

        return array_values(array_slice($names, 0, 30));
    }
}
