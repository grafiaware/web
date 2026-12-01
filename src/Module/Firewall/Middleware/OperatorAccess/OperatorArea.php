<?php

namespace Firewall\Middleware\OperatorAccess;

use Access\Enum\RoleEnum;

/**
 * Oblast chráněná middleware OperatorAccess (ADR 003): URL segment stacku, název pro přihlášení,
 * role ze session webu s přístupem a akce zakázané na produkčním serveru.
 *
 * Přístup mají uživatelé webu s rolí build_operator a účet global_build_operator z konfigurace serveru
 * (Build\Service\Access\GlobalBuildOperator) – pro všechny oblasti stejně.
 */
final class OperatorArea {

    public const OPERATOR_ROLES = [RoleEnum::BUILD_OPERATOR, RoleEnum::GLOBAL_BUILD_OPERATOR];

    /**
     * @param string $segment první segment cesty stacku bez lomítek, např. 'build'
     * @param list<string> $sessionRoles role přihlášeného uživatele webu, které mají přístup
     * @param list<string> $forbiddenOnProduction akce (druhý segment) zakázané na produkčním serveru
     */
    public function __construct(
        public readonly string $segment,
        public readonly string $title,
        public readonly array $sessionRoles = self::OPERATOR_ROLES,
        public readonly array $forbiddenOnProduction = [],
    ) {
    }

    /** Build panel /build – na produkci jen migrace a nedestruktivní akce. */
    public static function build(): self {
        return new self('build', 'Build panel', self::OPERATOR_ROLES,
            ['dropdb', 'droptables', 'dropusers', 'import', 'make', 'convert']);
    }

    /** #201: testovací e-maily auth /authmail – náhled HTML e-mailů v reálných poštovních klientech. */
    public static function authMail(): self {
        return new self('authmail', 'Testovací e-maily auth', self::OPERATOR_ROLES);
    }
}
