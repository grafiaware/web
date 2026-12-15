<?php
namespace Site\NajdiSi;

use Access\Enum\RoleEnum;
use Auth\Middleware\Login\Controler\StaffAdminControler;
use Auth\Service\RoleGrantPolicy;
use Events\Middleware\Events\Controler\Lottery\LotteryControlerAbstract;
use Events\Middleware\Events\Controler\Promo\PromoControlerAbstract;
use Events\Middleware\Events\Controler\Reservation\ReservationControlerAbstract;

/**
 * #170 (ADR 004): katalog administrace – stránky mimo menu Red, ve vlastním layoutu administrace.
 * Zapíná se přepínačem vp.administrace (ConfigurationFeatures).
 *
 * Stránka:
 *  - šablonová: 'module' (events|auth) + 'template' (cesta ve static, jako u položky menu, bez template.php),
 *    otevře se na {module}/v1/administrace/{klíč},
 *  - odkaz: 'url' – hotová stránka s vlastním kontrolérem (oprávnění hlídá ten kontrolér),
 *  - 'roles' – kdo stránku vidí (pole, nebo funkce vracející pole), 'feature' – volitelný přepínač stránky,
 *  - 'editToggle' – v hlavičce přepínač „Editace údajů“ (stránky s komponentami firem).
 * Pořadí = pořadí v navigaci a v rozcestníku.
 */
class ConfigurationAdmin {

    public static function admin(): array {
        $eventsAdmin = [RoleEnum::EVENTS_ADMINISTRATOR];
        return [
            'groups' => [
                'program' => 'Program',
                'firmy' => 'Firmy a zástupci',
                'veletrh' => 'Veletrh',
                'ucty' => 'Účty a role',
            ],
            'pages' => [
                // Program (G0, #116)
                'eventy' => ['title' => 'Eventy (rozpis programu)', 'group' => 'program', 'module' => 'events', 'template' => 'vp/event', 'roles' => $eventsAdmin],
                'obsahy' => ['title' => 'Obsahy eventů', 'group' => 'program', 'module' => 'events', 'template' => 'vp/event-content', 'roles' => $eventsAdmin],
                'typy-obsahu' => ['title' => 'Typy obsahu', 'group' => 'program', 'module' => 'events', 'template' => 'vp/event-content-type', 'roles' => $eventsAdmin],
                'odkazy-eventu' => ['title' => 'Odkazy eventů', 'group' => 'program', 'module' => 'events', 'template' => 'vp/event-link', 'roles' => $eventsAdmin],
                'faze-odkazu' => ['title' => 'Fáze odkazů', 'group' => 'program', 'module' => 'events', 'template' => 'vp/event-link-phase', 'roles' => $eventsAdmin],
                'instituce' => ['title' => 'Instituce', 'group' => 'program', 'module' => 'events', 'template' => 'vp/institution', 'roles' => $eventsAdmin],
                'typy-instituci' => ['title' => 'Typy institucí', 'group' => 'program', 'module' => 'events', 'template' => 'vp/institution-type', 'roles' => $eventsAdmin],
                // Firmy a zástupci
                'firmy' => ['title' => 'Firmy', 'group' => 'firmy', 'module' => 'events', 'template' => 'events/admin/admin-company', 'roles' => $eventsAdmin, 'editToggle' => true],
                'zastupci' => ['title' => 'Zástupci firem', 'group' => 'firmy', 'module' => 'events', 'template' => 'events/admin/admin-representative', 'roles' => $eventsAdmin],
                'vzdelani' => ['title' => 'Požadované vzdělání', 'group' => 'firmy', 'module' => 'events', 'template' => 'events/admin/admin-pozadovane-vzdelani', 'roles' => $eventsAdmin, 'editToggle' => true],
                // Veletrh – hotové stránky s vlastním kontrolérem
                'losovani' => ['title' => 'Losování', 'group' => 'veletrh', 'url' => 'events/v1/lottery', 'roles' => LotteryControlerAbstract::ADMIN_ROLES, 'feature' => 'vp.losovani'],
                'rezervace' => ['title' => 'Rezervace pro školy', 'group' => 'veletrh', 'url' => 'events/v1/reservation', 'roles' => ReservationControlerAbstract::ADMIN_ROLES, 'feature' => 'vp.rezervace'],
                'odkazy' => ['title' => 'Odkazy a zdroje registrací', 'group' => 'veletrh', 'url' => 'events/v1/promo', 'roles' => PromoControlerAbstract::ADMIN_ROLES, 'feature' => 'vp.odkazy'],
                // Účty a role (auth, A6/A9 – role podle RoleGrantPolicy)
                'ucty' => ['title' => 'Účty', 'group' => 'ucty', 'module' => 'auth', 'template' => 'auth/admin/admin-credentials',
                    'roles' => fn() => RoleGrantPolicy::fromConfiguration()->accountPageRoles()],
                'role' => ['title' => 'Role', 'group' => 'ucty', 'module' => 'auth', 'template' => 'auth/admin/admin-role',
                    'roles' => fn() => RoleGrantPolicy::fromConfiguration()->roleTablePageRoles()],
                // hotové stránky auth s vlastním kontrolérem (B1 obsluha, C1 souhlasy)
                'obsluha' => ['title' => 'Obsluha veletrhu', 'group' => 'ucty', 'url' => 'auth/v1/admin/staff', 'roles' => StaffAdminControler::ADMIN_ROLES, 'feature' => 'vp.obsluha'],
                'souhlasy' => ['title' => 'Souhlasy návštěvníků', 'group' => 'ucty', 'url' => 'auth/v1/admin/consents', 'roles' => StaffAdminControler::ADMIN_ROLES, 'feature' => 'vp.souhlasy'],
            ],
        ];
    }
}
