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
 *   'buildOperator' => ['enabled' => true, 'loginName' => 'global_build_operator', 'passwordHash' => '<hash>'],
 * Hash: php scripts/global-role-grantor-hash.php buildOperator. Po zásahu 'enabled' => false nebo soubor smazat.
 * Nezávisí na přepínačích funkcí (Build panel není funkce webu).
 */
final class GlobalBuildOperator {

    public const DEFAULT_LOGIN_NAME = 'global_build_operator';

    public function __construct(private ?array $config) {
    }

    public static function fromConfiguration(): self {
        $config = ConfigurationCache::build()['buildOperator'] ?? null;
        return new self(is_array($config) ? $config : null);
    }

    /** Sekce 'buildOperator' ze souboru (volá Configuration*::build() dané site). */
    public static function loadConfigFile(string $file): ?array {
        return RootLocalConfiguration::section($file, RootLocalConfiguration::BUILD_OPERATOR);
    }

    public function isActive(): bool {
        return is_array($this->config)
            && ($this->config['enabled'] ?? false) === true
            && $this->loginName() !== ''
            && is_string($this->config['passwordHash'] ?? null)
            && ($this->config['passwordHash'] ?? '') !== '';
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

    /** Přihlášený uživatel pro session (přihlášení formulářem mimo HTTPS) – pseudorole global_build_operator. */
    public function loginAggregate(): LoginAggregateFull {
        $credentials = new Credentials();
        $credentials->setLoginNameFk($this->loginName());
        $credentials->setRoleFk(RoleEnum::GLOBAL_BUILD_OPERATOR);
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
