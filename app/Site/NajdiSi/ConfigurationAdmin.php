<?php
namespace Site\NajdiSi;

use Access\Enum\RoleEnum;
use Auth\Middleware\Login\Controler\StaffAdminControler;
use Events\Middleware\Events\Controler\Promo\PromoControlerAbstract;

/**
 * #170 (ADR 004): katalog administrace – stránky mimo menu Red, v layoutu webu s menu administrace.
 * Zapíná se přepínačem vp.administrace (ConfigurationFeatures).
 *
 * Sekce = samostatné administrační menu podle role (odpovídá menu Red: MenuComponentRoleGrantor,
 * MenuComponentEventsAdmin, MenuComponentRedAdmin). Oprávnění plyne ze zařazení stránky do sekce – stránku vidí role
 * sekce. Další rozlišení (které role smí uživatel přidělit apod.) dělá formulář a kontrolér stránky.
 *
 * Stránka:
 *  - 'section', 'group' – zařazení (pořadí = pořadí v menu a v rozcestníku),
 *  - šablonová: 'module' (events|auth|red) + 'template' (cesta ve static, jako u položky menu, bez template.php),
 *  - odkaz: 'url' – hotová stránka s vlastním kontrolérem (oprávnění hlídá ten kontrolér),
 *  - 'roles' – jen výjimečně: nahradí role sekce (odkaz na stránku, jejíž kontrolér pouští jiné role),
 *  - 'feature' – volitelný přepínač stránky.
 */
class ConfigurationAdmin {

    public static function admin(): array {
        return [
            'sections' => [
                // jako MenuComponentRoleGrantor
                'role' => [
                    'title' => 'Přidělování rolí',
                    'roles' => [RoleEnum::GLOBAL_ROLE_GRANTOR, RoleEnum::AUTH_ROLE_GRANTOR, RoleEnum::EVENTS_ROLE_GRANTOR, RoleEnum::RED_ROLE_GRANTOR],
                    'groups' => ['ucty' => 'Účty a role'],
                ],
                // jako MenuComponentEventsAdmin
                'events' => [
                    'title' => 'Administrace veletrhu',
                    'roles' => [RoleEnum::EVENTS_ADMINISTRATOR],
                    'groups' => ['program' => 'Program', 'firmy' => 'Firmy a zástupci', 'veletrh' => 'Veletrh'],
                ],
                // jako MenuComponentRedAdmin
                'red' => [
                    'title' => 'Administrace obsahu',
                    'roles' => [RoleEnum::RED_ADMINISTRATOR],
                    'groups' => ['staticke' => 'Statické stránky'],
                ],
            ],
            'pages' => [
                // Přidělování rolí (A9 – které role smí uživatel přidělit, rozhoduje formulář a kontrolér podle RoleGrantPolicy)
                'ucty' => ['title' => 'Účty', 'section' => 'role', 'group' => 'ucty', 'module' => 'auth', 'template' => 'auth/admin/admin-credentials'],
                'role' => ['title' => 'Role', 'section' => 'role', 'group' => 'ucty', 'module' => 'auth', 'template' => 'auth/admin/admin-role'],
                'obsluha' => ['title' => 'Obsluha veletrhu', 'section' => 'role', 'group' => 'ucty', 'url' => 'auth/v1/admin/staff',
                    'roles' => StaffAdminControler::ADMIN_ROLES, 'feature' => 'vp.obsluha'],
                // Administrace obsahu (fáze 2)
                'registr-statickych' => ['title' => 'Registr statických stránek', 'section' => 'red', 'group' => 'staticke', 'module' => 'red', 'template' => 'red/admin/static-registry'],
                // Administrace veletrhu – Program (G0, #116)
                'eventy' => ['title' => 'Eventy (rozpis programu)', 'section' => 'events', 'group' => 'program', 'module' => 'events', 'template' => 'vp/event'],
                'obsahy' => ['title' => 'Obsahy eventů', 'section' => 'events', 'group' => 'program', 'module' => 'events', 'template' => 'vp/event-content'],
                'typy-obsahu' => ['title' => 'Typy obsahu', 'section' => 'events', 'group' => 'program', 'module' => 'events', 'template' => 'vp/event-content-type'],
                'odkazy-eventu' => ['title' => 'Odkazy eventů', 'section' => 'events', 'group' => 'program', 'module' => 'events', 'template' => 'vp/event-link'],
                'faze-odkazu' => ['title' => 'Fáze odkazů', 'section' => 'events', 'group' => 'program', 'module' => 'events', 'template' => 'vp/event-link-phase'],
                'instituce' => ['title' => 'Instituce', 'section' => 'events', 'group' => 'program', 'module' => 'events', 'template' => 'vp/institution'],
                'typy-instituci' => ['title' => 'Typy institucí', 'section' => 'events', 'group' => 'program', 'module' => 'events', 'template' => 'vp/institution-type'],
                // Administrace veletrhu – Firmy a zástupci
                'firmy' => ['title' => 'Firmy', 'section' => 'events', 'group' => 'firmy', 'module' => 'events', 'template' => 'events/admin/admin-company'],
                'zastupci' => ['title' => 'Zástupci firem', 'section' => 'events', 'group' => 'firmy', 'module' => 'events', 'template' => 'events/admin/admin-representative'],
                'vzdelani' => ['title' => 'Požadované vzdělání', 'section' => 'events', 'group' => 'firmy', 'module' => 'events', 'template' => 'events/admin/admin-pozadovane-vzdelani'],
                // Administrace veletrhu – hotové stránky s vlastním kontrolérem
                'losovani' => ['title' => 'Losování', 'section' => 'events', 'group' => 'veletrh', 'url' => 'events/v1/lottery', 'feature' => 'vp.losovani'],
                'rezervace' => ['title' => 'Rezervace pro školy', 'section' => 'events', 'group' => 'veletrh', 'url' => 'events/v1/reservation', 'feature' => 'vp.rezervace'],
                'souhlasy' => ['title' => 'Souhlasy návštěvníků', 'section' => 'events', 'group' => 'veletrh', 'url' => 'auth/v1/admin/consents',
                    'roles' => StaffAdminControler::ADMIN_ROLES, 'feature' => 'vp.souhlasy'],
                'odkazy' => ['title' => 'Odkazy a zdroje registrací', 'section' => 'events', 'group' => 'veletrh', 'url' => 'events/v1/promo',
                    'roles' => PromoControlerAbstract::ADMIN_ROLES, 'feature' => 'vp.odkazy'],
            ],
        ];
    }
}
