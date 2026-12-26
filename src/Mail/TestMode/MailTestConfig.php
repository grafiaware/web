<?php

namespace Mail\TestMode;

use Site\Common\ActiveSite;

/**
 * Testovací režim pošty. Výchozí v gitu = vypnuto (produkční odesílání).
 * Zapnutí jen souborem app/Site/&lt;Site&gt;/ConfigurationMail.local.php mimo git, vedle ConfigurationRoot.local.php.
 * Nezávisí na PES_RUNNING_ON_PRODUCTION_HOST.
 */
final class MailTestConfig {

    public const MODE_CAPTURE = 'capture';
    public const MODE_REWRITE_B = 'rewrite-b';
    public const MODE_REWRITE_C = 'rewrite-c';

    public const REPLY_TO_REWRITE = 'rewrite';
    public const REPLY_TO_CLEAR = 'clear';

    /**
     * @param list<string> $allowlist další povolené adresy (kromě cíle přepisu)
     */
    public function __construct(
        private readonly bool $enabled,
        private readonly string $mode,
        private readonly string $rewriteDomain,
        private readonly string $fixedTo,
        private readonly array $allowlist,
        private readonly string $replyToPolicy,
        private readonly int $maxMessages,
        private readonly ?string $captureDirectory,
    ) {
    }

    public static function disabled(): self {
        return new self(false, self::MODE_CAPTURE, '', '', [], self::REPLY_TO_REWRITE, 200, null);
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromArray(array $raw): self {
        $enabled = (bool) ($raw['enabled'] ?? false);
        if (!$enabled) {
            return self::disabled();
        }
        $mode = strtolower(trim((string) ($raw['mode'] ?? self::MODE_CAPTURE)));
        $mode = match ($mode) {
            'b', 'rewrite-b', 'rewrite_b' => self::MODE_REWRITE_B,
            'c', 'rewrite-c', 'rewrite_c' => self::MODE_REWRITE_C,
            'capture', 'a', 'd', '' => self::MODE_CAPTURE,
            default => $mode,
        };
        $replyTo = strtolower(trim((string) ($raw['replyTo'] ?? self::REPLY_TO_REWRITE)));
        if ($replyTo !== self::REPLY_TO_CLEAR) {
            $replyTo = self::REPLY_TO_REWRITE;
        }
        $allowlist = [];
        foreach ((array) ($raw['allowlist'] ?? []) as $address) {
            $address = strtolower(trim((string) $address));
            if ($address !== '') {
                $allowlist[] = $address;
            }
        }
        $max = (int) ($raw['maxMessages'] ?? 200);
        if ($max < 1) {
            $max = 200;
        }
        $dir = isset($raw['captureDirectory']) ? trim((string) $raw['captureDirectory']) : '';
        return new self(
            true,
            $mode,
            strtolower(trim((string) ($raw['rewriteDomain'] ?? ''))),
            strtolower(trim((string) ($raw['fixedTo'] ?? ''))),
            $allowlist,
            $replyTo,
            $max,
            $dir !== '' ? $dir : null,
        );
    }

    public static function localFilePath(?string $site = null): string {
        $site ??= ActiveSite::name();
        return dirname(__DIR__, 3) . '/app/Site/' . $site . '/ConfigurationMail.local.php';
    }

    public static function fromLocalFile(?string $file = null): self {
        $file ??= self::localFilePath();
        if (!is_file($file)) {
            return self::disabled();
        }
        $raw = require $file;
        if (!is_array($raw)) {
            throw new MailTestException('ConfigurationMail.local.php musí vracet pole.');
        }
        return self::fromArray($raw);
    }

    public function isEnabled(): bool {
        return $this->enabled;
    }

    public function mode(): string {
        return $this->mode;
    }

    public function isCapture(): bool {
        return $this->enabled && $this->mode === self::MODE_CAPTURE;
    }

    public function isRewrite(): bool {
        return $this->enabled && ($this->mode === self::MODE_REWRITE_B || $this->mode === self::MODE_REWRITE_C);
    }

    public function rewriteDomain(): string {
        return $this->rewriteDomain;
    }

    public function fixedTo(): string {
        return $this->fixedTo;
    }

    /** @return list<string> */
    public function allowlist(): array {
        return $this->allowlist;
    }

    public function replyToPolicy(): string {
        return $this->replyToPolicy;
    }

    public function maxMessages(): int {
        return $this->maxMessages;
    }

    public function captureDirectory(): ?string {
        return $this->captureDirectory;
    }

    public function statusLabel(): string {
        if (!$this->enabled) {
            return 'vypnuto (produkční odesílání)';
        }
        return match ($this->mode) {
            self::MODE_REWRITE_B => 'zapnuto, přepis B (mapování adres)',
            self::MODE_REWRITE_C => 'zapnuto, přepis C (jedna schránka)',
            default => 'zapnuto, zachycení do souborů',
        };
    }

    /**
     * Ověří, že zapnutý přepis má cíl. SMTP se zde nekontroluje.
     */
    public function assertRewriteReady(): void {
        if ($this->mode === self::MODE_REWRITE_B && $this->rewriteDomain === '') {
            throw new MailTestException('Přepis B vyžaduje rewriteDomain v ConfigurationMail.local.php.');
        }
        if ($this->mode === self::MODE_REWRITE_C && ($this->fixedTo === '' || !str_contains($this->fixedTo, '@'))) {
            throw new MailTestException('Přepis C vyžaduje fixedTo v ConfigurationMail.local.php.');
        }
        if ($this->mode !== self::MODE_CAPTURE && $this->mode !== self::MODE_REWRITE_B && $this->mode !== self::MODE_REWRITE_C) {
            throw new MailTestException("Neznámý režim testovací pošty '{$this->mode}'.");
        }
    }
}
