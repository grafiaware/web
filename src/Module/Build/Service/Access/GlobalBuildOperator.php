<?php

namespace Build\Service\Access;

use Access\Enum\RoleEnum;
use Auth\Model\Entity\Credentials;
use Auth\Model\Entity\LoginAggregateFull;
use Configuration\RootLocalConfiguration;
use Site\ConfigurationCache;

/**
 * ADR 003 (docs/architektura/003-pristup-build.md): účet global_build_operator definovaný jen v konfiguraci na serveru.
 *
 * Slouží ke spuštění Build panelu /build i tehdy, když web nefunguje (čekající migrace, nová DB bez žurnálu) –
 * ověření jen proti hashi v konfiguraci, bez DB. Není v DB, nejde přidělit ani převzít.
 * Konfigurace: app/Site/<Site>/ConfigurationRoot.local.php, sekce 'buildOperator':
 *   'buildOperator' => ['enabled' => true, 'loginName' => 'global_build_operator', 'passwordHash' => '<hash>', 'valid' => '02:00'],
 * Hash: php scripts/global-account-hash.php. Po zásahu 'enabled' => false nebo soubor smazat.
 *
 * 'valid' => 'hh:mm' (povinné): účet platí jen tuto dobu od poslední změny souboru ConfigurationRoot.local.php
 * (čas změny souboru na serveru – po nahrání přes FTP nebo uložení). Po uplynutí se účet nepřihlásí, i když je
 * 'enabled' => true (pojistka proti zapomenutému zapnutému účtu); prodloužení = soubor znovu uložit / nahrát.
 * Čas změny souboru doplní loadConfigFile() do klíče FILE_MODIFIED.
 * Nezávisí na přepínačích funkcí (Build panel není funkce webu).
 */
final class GlobalBuildOperator {

    public const DEFAULT_LOGIN_NAME = 'global_build_operator';
    /** Čas poslední změny konfiguračního souboru (unix timestamp), doplňuje loadConfigFile(). */
    public const FILE_MODIFIED = '_fileModified';

    /**
     * @param int|null $now aktuální čas (unix timestamp) – pro testy; null = time()
     */
    public function __construct(private ?array $config, private ?int $now = null) {
    }

    public static function fromConfiguration(): self {
        $config = ConfigurationCache::build()['buildOperator'] ?? null;
        return new self(is_array($config) ? $config : null);
    }

    /** Sekce 'buildOperator' ze souboru (volá Configuration*::build() dané site) + čas poslední změny souboru. */
    public static function loadConfigFile(string $file): ?array {
        $section = RootLocalConfiguration::section($file, RootLocalConfiguration::BUILD_OPERATOR);
        if ($section !== null) {
            clearstatcache(true, $file);
            $section[self::FILE_MODIFIED] = filemtime($file) ?: null;
        }
        return $section;
    }

    public function isActive(): bool {
        return $this->isConfigured() && !$this->isExpired();
    }

    /** Zapnutý a úplný účet (bez ohledu na platnost). */
    public function isConfigured(): bool {
        return is_array($this->config)
            && ($this->config['enabled'] ?? false) === true
            && $this->loginName() !== ''
            && is_string($this->config['passwordHash'] ?? null)
            && ($this->config['passwordHash'] ?? '') !== '';
    }

    /** Platnost 'valid' od změny souboru uplynula, nebo chybí / je neplatná (bez platnosti se účet nepřihlásí). */
    public function isExpired(): bool {
        $until = $this->validUntil();
        return $until === null || ($this->now ?? time()) > $until;
    }

    /** Konec platnosti (unix timestamp), nebo null – chybí čas souboru nebo 'valid' není ve tvaru hh:mm. */
    public function validUntil(): ?int {
        $modified = $this->config[self::FILE_MODIFIED] ?? null;
        $seconds = self::parseValid($this->config['valid'] ?? null);
        return (is_int($modified) && $seconds !== null) ? $modified + $seconds : null;
    }

    /** 'hh:mm' → sekundy (0:01 až 99:59), jinak null. */
    public static function parseValid(mixed $valid): ?int {
        if (!is_string($valid) || !preg_match('/^(\d{1,2}):([0-5]\d)$/', trim($valid), $m)) {
            return null;
        }
        $seconds = ((int) $m[1]) * 3600 + ((int) $m[2]) * 60;
        return $seconds > 0 ? $seconds : null;
    }

    public function loginName(): string {
        return trim((string) ($this->config['loginName'] ?? self::DEFAULT_LOGIN_NAME));
    }

    /** Jméno i heslo patří tomuto účtu (jméno bez ohledu na velikost písmen). */
    public function verify(string $loginName, string $password): bool {
        return $this->isActive()
            && mb_strtolower(trim($loginName)) === mb_strtolower($this->loginName())
            && password_verify($password, (string) $this->config['passwordHash']);
    }

    /** Přihlášený uživatel pro session (přihlášení formulářem mimo HTTPS) – role build_operator, stejná jako uživatelé z DB. */
    public function loginAggregate(): LoginAggregateFull {
        $credentials = new Credentials();
        $credentials->setLoginNameFk($this->loginName());
        $credentials->setRoleFk(RoleEnum::BUILD_OPERATOR);
        $credentials->setPasswordHash('');
        $aggregate = new LoginAggregateFull();
        $aggregate->setLoginName($this->loginName());
        $aggregate->setCredentials($credentials);
        // platný bezpečnostní kontext vyžaduje „uloženou“ entitu; agregát není v žádném repozitáři, do DB se nezapisuje
        $credentials->setPersisted();
        $aggregate->setPersisted();
        return $aggregate;
    }
}
