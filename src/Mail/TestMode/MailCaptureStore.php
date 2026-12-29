<?php

namespace Mail\TestMode;

/**
 * Souborové úložiště zachycených zpráv. Jedna zpráva = složka s meta.json, body.html a přílohami att-N,
 * po označení „zpráva přečtena“ také read.json (klíče schránek, ve kterých je zpráva přečtená).
 * Cestu z URL nečte: identifikátor musí být 32 hex znaků a hledá se jen uvnitř úložiště.
 */
final class MailCaptureStore {

    public function __construct(
        private readonly string $directory,
        private readonly int $maxMessages = 200,
    ) {
        MailCapturePaths::assertOutsidePublic($this->directory);
    }

    public static function fromConfig(MailTestConfig $config): self {
        return new self(MailCapturePaths::resolve($config->captureDirectory()), $config->maxMessages());
    }

    public function directory(): string {
        return $this->directory;
    }

    /**
     * @param array<string, mixed> $snapshot
     * @param array<string, mixed> $extra
     */
    public function save(array $snapshot, array $extra = []): string {
        $this->ensureDirectory();
        $id = bin2hex(random_bytes(16));
        $msgDir = $this->directory . '/' . $id;
        if (!mkdir($msgDir, 0770, true) && !is_dir($msgDir)) {
            throw new MailTestException('Zachycenou zprávu nelze uložit: složku nejde vytvořit.');
        }
        try {
            $attachmentsMeta = [];
            foreach ($snapshot['attachments'] ?? [] as $i => $attachment) {
                $stored = 'att-' . $i;
                $bytes = (string) ($attachment['bytes'] ?? '');
                if (file_put_contents($msgDir . '/' . $stored, $bytes) === false) {
                    throw new MailTestException('Zachycenou zprávu nelze uložit: přílohu nejde zapsat.');
                }
                $attachmentsMeta[] = [
                    'index' => $i,
                    'name' => self::sanitizeFilename((string) ($attachment['name'] ?? 'priloha')),
                    'stored' => $stored,
                    'size' => strlen($bytes),
                ];
            }
            $html = (string) ($snapshot['html'] ?? '');
            if (file_put_contents($msgDir . '/body.html', $html) === false) {
                throw new MailTestException('Zachycenou zprávu nelze uložit: tělo nejde zapsat.');
            }
            $meta = [
                'id' => $id,
                'savedAt' => (new \DateTimeImmutable('now'))->format('c'),
                'mode' => $extra['mode'] ?? MailTestConfig::MODE_CAPTURE,
                'status' => $extra['status'] ?? 'captured',
                'refuseReason' => $extra['refuseReason'] ?? null,
                'from' => $snapshot['from'] ?? [],
                'to' => $snapshot['to'] ?? [],
                'cc' => $snapshot['cc'] ?? [],
                'bcc' => $snapshot['bcc'] ?? [],
                'replyTo' => $snapshot['replyTo'] ?? [],
                'subject' => (string) ($snapshot['subject'] ?? ''),
                'attachments' => $attachmentsMeta,
            ];
            $json = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            if ($json === false || file_put_contents($msgDir . '/meta.json', $json) === false) {
                throw new MailTestException('Zachycenou zprávu nelze uložit: metadata nejdou zapsat.');
            }
        } catch (\Throwable $e) {
            $this->removeDirectory($msgDir);
            if ($e instanceof MailTestException) {
                throw $e;
            }
            throw new MailTestException('Zachycenou zprávu nelze uložit.', 0, $e);
        }
        $this->enforceQuota();
        return $id;
    }

    /** @return list<array<string, mixed>> */
    public function list(): array {
        if (!is_dir($this->directory)) {
            return [];
        }
        $items = [];
        foreach (scandir($this->directory) ?: [] as $name) {
            if (!$this->isSafeId($name)) {
                continue;
            }
            $meta = $this->readMeta($name);
            if ($meta !== null) {
                $items[] = $meta;
            }
        }
        usort($items, static fn(array $a, array $b): int => strcmp((string) ($b['savedAt'] ?? ''), (string) ($a['savedAt'] ?? '')));
        return $items;
    }

    /** @return array<string, mixed>|null */
    public function get(string $id): ?array {
        if (!$this->isSafeId($id)) {
            return null;
        }
        return $this->readMeta($id);
    }

    public function html(string $id): ?string {
        if (!$this->isSafeId($id)) {
            return null;
        }
        $file = $this->messageDir($id) . '/body.html';
        if (!is_file($file)) {
            return null;
        }
        $html = file_get_contents($file);
        return $html === false ? null : $html;
    }

    /**
     * @return array{name: string, bytes: string}|null
     */
    public function attachment(string $id, int $index): ?array {
        $meta = $this->get($id);
        if ($meta === null) {
            return null;
        }
        foreach ($meta['attachments'] ?? [] as $attachment) {
            if ((int) ($attachment['index'] ?? -1) !== $index) {
                continue;
            }
            $stored = (string) ($attachment['stored'] ?? '');
            if (!preg_match('/^att-[0-9]+$/', $stored)) {
                return null;
            }
            $file = $this->messageDir($id) . '/' . $stored;
            if (!is_file($file)) {
                return null;
            }
            $bytes = file_get_contents($file);
            if ($bytes === false) {
                return null;
            }
            return [
                'name' => self::sanitizeFilename((string) ($attachment['name'] ?? 'priloha')),
                'bytes' => $bytes,
            ];
        }
        return null;
    }

    /**
     * Schránky, ve kterých je zpráva označená jako přečtená. Bez read.json je nepřečtená všude.
     *
     * @return list<string>
     */
    public function readMailboxKeys(string $id): array {
        if (!$this->isSafeId($id)) {
            return [];
        }
        $file = $this->messageDir($id) . '/read.json';
        $raw = is_file($file) ? file_get_contents($file) : false;
        return $raw === false ? [] : self::decodeKeys($raw);
    }

    /**
     * Uloží stav přečtení zprávy v jedné schránce. Zámek chrání souběžné označení téže zprávy v jiné schránce.
     *
     * @return bool false = zpráva neexistuje
     */
    public function setRead(string $id, string $mailboxKey, bool $read): bool {
        if ($this->get($id) === null) {
            return false;
        }
        $file = $this->messageDir($id) . '/read.json';
        $handle = @fopen($file, 'c+');
        if ($handle === false) {
            throw new MailTestException('Stav přečtení nelze uložit.');
        }
        try {
            if (!flock($handle, LOCK_EX)) {
                throw new MailTestException('Stav přečtení nelze uložit.');
            }
            $keys = array_diff(self::decodeKeys((string) stream_get_contents($handle)), [$mailboxKey]);
            if ($read) {
                $keys[] = $mailboxKey;
            }
            $json = json_encode(array_values($keys), JSON_THROW_ON_ERROR);
            if (!ftruncate($handle, 0) || !rewind($handle) || fwrite($handle, $json) !== strlen($json) || !fflush($handle)) {
                throw new MailTestException('Stav přečtení nelze uložit.');
            }
        } finally {
            fclose($handle);
        }
        return true;
    }

    public function delete(string $id): bool {
        if (!$this->isSafeId($id)) {
            return false;
        }
        $dir = $this->messageDir($id);
        if (!is_dir($dir)) {
            return false;
        }
        $this->removeDirectory($dir);
        return true;
    }

    public function deleteAll(): void {
        foreach ($this->list() as $item) {
            $this->delete((string) $item['id']);
        }
    }

    public function isSafeId(string $id): bool {
        return preg_match('/^[a-f0-9]{32}$/', $id) === 1;
    }

    public static function sanitizeFilename(string $name): string {
        $name = str_replace(["\0", '/', '\\'], '', $name);
        $name = preg_replace('/[\x00-\x1F\x7F]/', '', $name) ?? '';
        $name = trim($name, " .\t");
        if ($name === '' || $name === '.' || $name === '..') {
            return 'priloha';
        }
        if (strlen($name) > 180) {
            $name = substr($name, 0, 180);
        }
        return $name;
    }

    /** HTML náhled: bez skriptů. Zdroj se v prohlížeči ukazuje zvlášť escapovaný. */
    public static function previewHtml(string $html): string {
        $html = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html) ?? $html;
        $html = preg_replace('#<script\b[^>]*/?>#is', '', $html) ?? $html;
        return $html;
    }

    private function ensureDirectory(): void {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0770, true) && !is_dir($this->directory)) {
            throw new MailTestException('Úložiště zachycených e-mailů nelze vytvořit.');
        }
        $htaccess = $this->directory . '/.htaccess';
        if (!is_file($htaccess) && @file_put_contents($htaccess, "Require all denied\nDeny from all\n") === false && !is_file($htaccess)) {
            throw new MailTestException('Zákaz přístupu k úložišti zachycených e-mailů nelze zapsat.');
        }
        $deny = $this->directory . '/index.html';
        if (!is_file($deny)) {
            file_put_contents($deny, '');
        }
    }

    /** @return array<string, mixed>|null */
    private function readMeta(string $id): ?array {
        $file = $this->messageDir($id) . '/meta.json';
        if (!is_file($file)) {
            return null;
        }
        $raw = file_get_contents($file);
        if ($raw === false) {
            return null;
        }
        $meta = json_decode($raw, true);
        return is_array($meta) ? $meta : null;
    }

    /** @return list<string> */
    private static function decodeKeys(string $raw): array {
        $keys = json_decode($raw, true);
        return is_array($keys) ? array_values(array_filter($keys, 'is_string')) : [];
    }

    private function messageDir(string $id): string {
        return $this->directory . '/' . $id;
    }

    private function enforceQuota(): void {
        $items = $this->list();
        $overflow = count($items) - $this->maxMessages;
        if ($overflow <= 0) {
            return;
        }
        $oldest = array_slice(array_reverse($items), 0, $overflow);
        foreach ($oldest as $item) {
            $this->delete((string) $item['id']);
        }
    }

    private function removeDirectory(string $dir): void {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $path = $dir . '/' . $name;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
