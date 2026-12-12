<?php

namespace Auth\Service;

use Auth\Model\Dao\CredentialsDao;
use Auth\Model\Dao\LoginDao;

/**
 * Z1b (#249, docs/vp/zadani/Z1b.md): data pro synchronizaci účtů auth → events (auth/v1/synchro, auth/v1/validuser).
 * Účet = řádek single_login.login; role z credentials (nepotvrzená registrace = bez credentials → role null).
 */
class AuthSyncService {

    public function __construct(
            private LoginDao $loginDao,
            private CredentialsDao $credentialsDao) {
    }

    /** @return array<string, ?string> přihlašovací jméno => role (null = bez credentials) */
    public function loginsWithRoles(): array {
        $roles = [];
        foreach ($this->credentialsDao->findAll() as $row) {
            $roles[(string) $row['login_name_fk']] = $row['role_fk'] !== null ? (string) $row['role_fk'] : null;
        }
        $logins = [];
        foreach ($this->loginDao->findAll() as $row) {
            $name = (string) $row['login_name'];
            $logins[$name] = $roles[$name] ?? null;
        }
        ksort($logins);
        return $logins;
    }

    /** @return array{exists: bool, role: ?string} */
    public function account(string $loginName): array {
        if ($loginName === '' || $this->loginDao->get(['login_name' => $loginName]) === null) {
            return ['exists' => false, 'role' => null];
        }
        $cred = $this->credentialsDao->get(['login_name_fk' => $loginName]);
        return ['exists' => true, 'role' => ($cred !== null && $cred['role_fk'] !== null) ? (string) $cred['role_fk'] : null];
    }
}
