<?php

declare(strict_types=1);

namespace Deploy\Cli;

/**
 * Průběžný výstup na stdout s okamžitým flush — aby ostrý deploy
 * s tisíci soubory nevypadal jako hang po hlavičce profilu.
 */
final class ProgressOutput
{
    private int $uploaded = 0;

    private int $uploadTotal = 0;

    private int $lastPrintedUploaded = 0;

    /**
     * @param resource $stream
     */
    public function __construct(
        private mixed $stream = STDOUT,
        private readonly int $uploadEvery = 25,
    ) {
    }

    public function line(string $message): void
    {
        fwrite($this->stream, $message . "\n");
        $this->flush();
    }

    public function connecting(string $host, int $port, int $timeoutSeconds): void
    {
        $this->line(sprintf(
            'Připojuji se k FTP %s:%d (timeout %d s)…',
            $host,
            $port,
            $timeoutSeconds,
        ));
    }

    public function connected(): void
    {
        $this->line('Připojeno.');
    }

    public function uploadStart(int $total): void
    {
        $this->uploadTotal = $total;
        $this->uploaded = 0;
        $this->lastPrintedUploaded = 0;
        $this->line(sprintf('Nahrávám %d souborů…', $total));
    }

    public function uploadedOne(string $remotePath): void
    {
        $this->uploaded++;
        $shouldPrint = $this->uploaded === 1
            || $this->uploaded === $this->uploadTotal
            || ($this->uploaded - $this->lastPrintedUploaded) >= $this->uploadEvery;

        if (!$shouldPrint) {
            return;
        }

        $this->lastPrintedUploaded = $this->uploaded;
        $this->line(sprintf(
            'Nahráno %d/%d: %s',
            $this->uploaded,
            $this->uploadTotal,
            $remotePath,
        ));
    }

    public function syncDeleteListing(): void
    {
        $this->line('Sync-delete: procházím remote soubory…');
    }

    public function syncDeleteListed(int $remoteCount, int $orphanCount): void
    {
        $this->line(sprintf(
            'Sync-delete: remote=%d, kandidátů na smazání=%d',
            $remoteCount,
            $orphanCount,
        ));
    }

    private function flush(): void
    {
        if (is_resource($this->stream)) {
            fflush($this->stream);
        }
    }
}
