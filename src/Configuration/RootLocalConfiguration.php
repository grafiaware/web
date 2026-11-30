<?php

namespace Configuration;

/**
 * Konfigurace účtů jen na serveru: app/Site/<Site>/ConfigurationRoot.local.php (není v gitu, viz .gitignore).
 *
 * Formát (ADR 003, docs/architektura/003-pristup-build.md):
 *   return [
 *       'roleGrantor'   => ['enabled' => …, 'loginName' => 'global_role_grantor',   'passwordHash' => '…'],  // A9
 *       'buildOperator' => ['enabled' => …, 'loginName' => 'global_build_operator', 'passwordHash' => '…'],  // /build
 *   ];
 * Starší formát A9 (jen pole účtu global_role_grantor na nejvyšší úrovni) se čte jako 'roleGrantor'.
 * Hash hesla: php scripts/global-role-grantor-hash.php [roleGrantor|buildOperator]
 */
final class RootLocalConfiguration {

    public const ROLE_GRANTOR = 'roleGrantor';
    public const BUILD_OPERATOR = 'buildOperator';

    /**
     * @return array{roleGrantor: ?array, buildOperator: ?array} chybějící soubor nebo sekce = null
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
     * @return array{roleGrantor: ?array, buildOperator: ?array}
     */
    public static function normalize(?array $config): array {
        if ($config === null) {
            return [self::ROLE_GRANTOR => null, self::BUILD_OPERATOR => null];
        }
        $isOldFormat = !array_key_exists(self::ROLE_GRANTOR, $config) && !array_key_exists(self::BUILD_OPERATOR, $config)
            && (array_key_exists('passwordHash', $config) || array_key_exists('enabled', $config));
        if ($isOldFormat) {
            return [self::ROLE_GRANTOR => $config, self::BUILD_OPERATOR => null];
        }
        return [
            self::ROLE_GRANTOR => is_array($config[self::ROLE_GRANTOR] ?? null) ? $config[self::ROLE_GRANTOR] : null,
            self::BUILD_OPERATOR => is_array($config[self::BUILD_OPERATOR] ?? null) ? $config[self::BUILD_OPERATOR] : null,
        ];
    }
}
