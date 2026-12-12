<?php

namespace Configuration;

/**
 * Konfigurace účtů jen na serveru: app/Site/<Site>/ConfigurationRoot.local.php (není v gitu, viz .gitignore).
 *
 * Formát (ADR 003, docs/architektura/003-pristup-build.md):
 *   return [
 *       'roleGrantor'   => ['enabled' => …, 'loginName' => 'global_role_grantor',   'passwordHash' => '…'],  // A9
 *       'buildOperator' => ['enabled' => …, 'loginName' => 'global_build_operator', 'passwordHash' => '…'],  // /build
 *       'authSync'      => ['secret' => '…'],  // Z1b: sdílené tajemství pro volání auth z events (synchro, validuser)
 *   ];
 * Hash hesla: php scripts/global-account-hash.php (pro každý účet zvlášť).
 */
final class RootLocalConfiguration {

    public const ROLE_GRANTOR = 'roleGrantor';
    public const BUILD_OPERATOR = 'buildOperator';
    public const AUTH_SYNC = 'authSync';

    /**
     * @return array{roleGrantor: ?array, buildOperator: ?array, authSync: ?array} chybějící soubor nebo sekce = null
     */
    public static function load(string $file): array {
        $config = is_file($file) ? (require $file) : null;
        return self::normalize(is_array($config) ? $config : null);
    }

    /** Jedna sekce souboru, nebo null. */
    public static function section(string $file, string $section): ?array {
        return self::load($file)[$section] ?? null;
    }

    /**
     * @return array{roleGrantor: ?array, buildOperator: ?array, authSync: ?array}
     */
    public static function normalize(?array $config): array {
        return [
            self::ROLE_GRANTOR => is_array($config[self::ROLE_GRANTOR] ?? null) ? $config[self::ROLE_GRANTOR] : null,
            self::BUILD_OPERATOR => is_array($config[self::BUILD_OPERATOR] ?? null) ? $config[self::BUILD_OPERATOR] : null,
            self::AUTH_SYNC => is_array($config[self::AUTH_SYNC] ?? null) ? $config[self::AUTH_SYNC] : null,
        ];
    }
}
