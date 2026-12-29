<?php

declare(strict_types=1);

namespace Deploy\Report;

/**
 * Souhrn běhu pro stdout.
 */
final class DeployReport
{
    /** @var list<string> */
    private array $uploaded = [];

    /** @var list<string> */
    private array $skipped = [];

    /** @var list<string> */
    private array $wouldUpload = [];

    /** @var list<string> */
    private array $deleted = [];

    /** @var list<string> */
    private array $wouldDelete = [];

    /** @var list<string> */
    private array $protectedSkipped = [];

    /** @var list<string> */
    private array $errors = [];

    /** @var list<string> */
    private array $warnings = [];

    private string $status = 'ok';

    public function markUploaded(string $path): void
    {
        $this->uploaded[] = $path;
    }

    public function markWouldUpload(string $path): void
    {
        $this->wouldUpload[] = $path;
    }

    public function markSkipped(string $path, string $reason = ''): void
    {
        $this->skipped[] = $reason === '' ? $path : "{$path} ({$reason})";
    }

    public function markDeleted(string $path): void
    {
        $this->deleted[] = $path;
    }

    public function markWouldDelete(string $path): void
    {
        $this->wouldDelete[] = $path;
    }

    public function markProtected(string $path): void
    {
        $this->protectedSkipped[] = $path;
    }

    public function markError(string $message): void
    {
        $this->errors[] = $message;
        $this->status = 'error';
    }

    /** Upozornění, které nemění stav běhu. */
    public function markWarning(string $message): void
    {
        $this->warnings[] = $message;
    }

    /**
     * @return list<string>
     */
    public function warnings(): array
    {
        return $this->warnings;
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
    }

    public function status(): string
    {
        return $this->status;
    }

    /**
     * @return list<string>
     */
    public function wouldDelete(): array
    {
        return $this->wouldDelete;
    }

    /**
     * @return list<string>
     */
    public function protectedSkipped(): array
    {
        return $this->protectedSkipped;
    }

    /**
     * @return list<string>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    public function render(): string
    {
        $lines = [];
        $lines[] = '=== Deploy report ===';
        $lines[] = 'Status: ' . $this->status;
        $lines[] = sprintf('Upload: %d nahráno, %d plánováno (dry-run), %d přeskočeno', count($this->uploaded), count($this->wouldUpload), count($this->skipped));
        $lines[] = sprintf('Delete: %d smazáno, %d kandidátů (dry-run/confirm), %d protected', count($this->deleted), count($this->wouldDelete), count($this->protectedSkipped));

        if ($this->wouldUpload !== []) {
            $lines[] = '';
            $lines[] = '-- Plán uploadu --';
            foreach ($this->wouldUpload as $path) {
                $lines[] = '  + ' . $path;
            }
        }
        if ($this->uploaded !== []) {
            $lines[] = '';
            $lines[] = '-- Nahráno --';
            foreach ($this->uploaded as $path) {
                $lines[] = '  ↑ ' . $path;
            }
        }
        if ($this->skipped !== []) {
            $lines[] = '';
            $lines[] = '-- Přeskočeno --';
            foreach ($this->skipped as $path) {
                $lines[] = '  · ' . $path;
            }
        }
        if ($this->wouldDelete !== []) {
            $lines[] = '';
            $lines[] = '-- Kandidáti na smazání --';
            foreach ($this->wouldDelete as $path) {
                $lines[] = '  − ' . $path;
            }
        }
        if ($this->deleted !== []) {
            $lines[] = '';
            $lines[] = '-- Smazáno --';
            foreach ($this->deleted as $path) {
                $lines[] = '  × ' . $path;
            }
        }
        if ($this->protectedSkipped !== []) {
            $lines[] = '';
            $lines[] = '-- Protected (nesmazáno) --';
            foreach ($this->protectedSkipped as $path) {
                $lines[] = '  ⚠ ' . $path;
            }
        }
        if ($this->warnings !== []) {
            $lines[] = '';
            $lines[] = '-- Upozornění --';
            foreach ($this->warnings as $warning) {
                $lines[] = '  ⚠ ' . $warning;
            }
        }
        if ($this->errors !== []) {
            $lines[] = '';
            $lines[] = '-- Chyby --';
            foreach ($this->errors as $error) {
                $lines[] = '  ! ' . $error;
            }
        }

        return implode("\n", $lines) . "\n";
    }
}
