<?php

namespace Mail\TestMode;

/**
 * Společný účet testerů pro čtení zachycených schránek /authmail.
 * Jméno a hash hesla jsou v ConfigurationMail.local.php (klíče testerLoginName, testerPasswordHash).
 * Účet platí jen při zapnutém testovacím režimu ('enabled' => true). Nezávisí na PES_RUNNING_ON_PRODUCTION_HOST.
 */
final class MailTesterAccount {

    public const DEFAULT_LOGIN_NAME = 'mail_tester';
    public const BASIC_REALM = 'Schránky testovací pošty';

    public function __construct(
        private readonly bool $testModeEnabled,
        private readonly string $loginName,
        private readonly string $passwordHash,
    ) {
    }

    public static function inactive(): self {
        return new self(false, '', '');
    }

    /**
     * @param array<string, mixed> $raw obsah ConfigurationMail.local.php
     */
    public static function fromArray(array $raw): self {
        $enabled = ($raw['enabled'] ?? false) === true;
        $login = trim((string) ($raw['testerLoginName'] ?? self::DEFAULT_LOGIN_NAME));
        $hash = trim((string) ($raw['testerPasswordHash'] ?? ''));
        return new self($enabled, $login, $hash);
    }

    public static function fromLocalFile(?string $file = null): self {
        $file ??= MailTestConfig::localFilePath();
        if (!is_file($file)) {
            return self::inactive();
        }
        $raw = require $file;
        if (!is_array($raw)) {
            return self::inactive();
        }
        return self::fromArray($raw);
    }

    public function isActive(): bool {
        return $this->testModeEnabled && $this->loginName !== '' && $this->passwordHash !== '';
    }

    public function loginName(): string {
        return $this->loginName;
    }

    public function verify(string $loginName, string $password): bool {
        return $this->isActive()
            && mb_strtolower(trim($loginName)) === mb_strtolower($this->loginName)
            && password_verify($password, $this->passwordHash);
    }
}
