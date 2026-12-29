<?php

namespace Firewall\Middleware\OperatorAccess;

use Access\Enum\RoleEnum;

/**
 * Oblast chráněná middleware OperatorAccess (ADR 003).
 *
 * Přístup do všech oblastí má role build_operator – uživatelé z DB i účet global_build_operator z konfigurace serveru
 * (Build\Service\Access\GlobalBuildOperator), který se ověřuje jen tehdy, když role v session chybí.
 */
final class OperatorArea {

    /**
     * @param string $segment první segment cesty stacku bez lomítek, např. 'build'
     * @param string $title název oblasti pro uživatele – realm HTTP Basic auth (dialog prohlížeče), nadpis přihlašovacího
     *                      formuláře, chybové texty a záznam o neúspěšném přihlášení v logu
     * @param string $role role přihlášeného uživatele (v session), která má přístup
     * @param list<string> $forbiddenOnProduction akce (druhý segment cesty) zakázané na produkčním serveru
     */
    public function __construct(
        public readonly string $segment,
        public readonly string $title,
        public readonly string $role = RoleEnum::BUILD_OPERATOR,
        public readonly array $forbiddenOnProduction = [],
    ) {
    }

    /**
     * Build panel /build – na produkci (hostingu) jen migrace.
     * Zakázané = všechna tlačítka pod nadpisem „Panel“ až po „Migrace databází“
     * (listconfig, createdb/dropdb, createusers/dropusers, droptables, convert, make, import).
     */
    public static function build(): self {
        return new self('build', 'Build panel', RoleEnum::BUILD_OPERATOR, [
            'listconfig',
            'createdb',
            'dropdb',
            'createusers',
            'dropusers',
            'droptables',
            'convert',
            'make',
            'import',
        ]);
    }

    /** E-maily /authmail – testovací e-mail šablon auth a schránky zachycených zpráv. */
    public static function authMail(): self {
        return new self('authmail', 'E-maily', RoleEnum::BUILD_OPERATOR);
    }

    /** Kampaně /sendmail – stejný operátorský přístup jako /build, bez supervisora. */
    public static function sendMail(): self {
        return new self('sendmail', 'Kampaně e-mailů', RoleEnum::BUILD_OPERATOR);
    }
}
