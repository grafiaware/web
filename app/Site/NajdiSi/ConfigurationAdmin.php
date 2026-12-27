<?php
namespace Site\NajdiSi;

use Access\Enum\RoleEnum;
use Auth\Service\RoleGrantPolicy;
use Auth\Middleware\Login\Controler\StaffAdminControler;
use Events\Middleware\Events\Controler\Promo\PromoControlerAbstract;

/**
 * #170 (ADR 004): katalog administrace a profilů – stránky mimo menu Red, v layoutu webu s menu oblasti.
 * Oblasti: administrace (vp.administrace), profil návštěvníka a profil vystavovatele (vp.profily).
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
            // oblasti – vlastní stránka webu web/v1/{oblast}, tlačítko v panelu přihlášeného, přepínač
            'areas' => [
                'administrace' => ['title' => 'Administrace', 'button' => 'Administrace', 'feature' => 'vp.administrace'],
                'navstevnik' => ['title' => 'Můj profil', 'button' => 'Můj profil', 'feature' => 'vp.profily'],
                'vystavovatel' => ['title' => 'Profil vystavovatele', 'button' => 'Profil vystavovatele', 'feature' => 'vp.profily'],
            ],
            'sections' => [
                // profil návštěvníka (místo položek menu Red „menu visitor“)
                'navstevnik' => [
                    'title' => 'Můj profil',
                    'area' => 'navstevnik',
                    'roles' => [RoleEnum::VISITOR],
                    'groups' => ['profil' => 'Profil', 'veletrh' => 'Na veletrhu'],
                ],
                // profil vystavovatele (místo položek menu Red „menu representative“)
                'vystavovatel' => [
                    'title' => 'Profil vystavovatele',
                    'area' => 'vystavovatel',
                    'roles' => [RoleEnum::REPRESENTATIVE],
                    'groups' => ['firma' => 'Firma', 'pozice' => 'Pracovní pozice', 'veletrh' => 'Na veletrhu'],
                ],
                // místo menu Red „menu role grantor“
                'role' => [
                    'title' => 'Přidělování rolí',
                    'roles' => [RoleEnum::GLOBAL_ROLE_GRANTOR, RoleEnum::AUTH_ROLE_GRANTOR, RoleEnum::EVENTS_ROLE_GRANTOR, RoleEnum::RED_ROLE_GRANTOR],
                    'groups' => ['ucty' => 'Účty a role'],
                ],
                // místo menu Red „menu events admin“
                'events' => [
                    'title' => 'Administrace veletrhu',
                    'roles' => [RoleEnum::EVENTS_ADMINISTRATOR],
                    'groups' => ['program' => 'Program', 'firmy' => 'Firmy a zástupci', 'veletrh' => 'Veletrh', 'udrzba' => 'Údržba'],
                ],
                // místo menu Red „menu red admin“
                'red' => [
                    'title' => 'Administrace obsahu',
                    'roles' => [RoleEnum::RED_ADMINISTRATOR],
                    'groups' => ['staticke' => 'Statické stránky', 'role' => 'Role obsahu'],
                ],
            ],
            'pages' => [
                // Můj profil (návštěvník)
                'pracovni-udaje' => ['title' => 'Pracovní údaje a dokumenty', 'section' => 'navstevnik', 'group' => 'profil', 'module' => 'events', 'template' => 'events/pracovni-udaje-navstevnika'],
                'profil' => ['title' => 'Souhlas, stánky a losování', 'section' => 'navstevnik', 'group' => 'profil', 'module' => 'events', 'template' => 'events/profil-navstevnika'],
                'program-a-losovani' => ['title' => 'Program a rezervace', 'section' => 'navstevnik', 'group' => 'profil', 'module' => 'events', 'template' => 'vp/vp-profil-navstevnika'],
                'zajmy-o-pozice' => ['title' => 'Zájmy o pozice', 'section' => 'navstevnik', 'group' => 'profil', 'module' => 'events', 'template' => 'events/zajmy-navstevnika'],
                'vstupenka' => ['title' => 'Moje vstupenka', 'section' => 'navstevnik', 'group' => 'veletrh', 'url' => 'events/v1/ticket/page', 'feature' => 'vp.vstupenka'],
                'muj-kod' => ['title' => 'Můj kód pro losování', 'section' => 'navstevnik', 'group' => 'veletrh', 'url' => 'events/v1/mycode/page', 'feature' => 'vp.losovani'],
                'navstivene-stanky' => ['title' => 'Navštívené stánky', 'section' => 'navstevnik', 'group' => 'veletrh', 'url' => 'events/v1/visitor/stands', 'feature' => 'vp.stanek'],
                // Profil vystavovatele (zástupce firmy)
                'firma' => ['title' => 'Profil firmy', 'section' => 'vystavovatel', 'group' => 'firma', 'module' => 'events', 'template' => 'events/profil-firmy'],
                'prezentace' => ['title' => 'Prezentace a odkazy', 'section' => 'vystavovatel', 'group' => 'firma', 'module' => 'events', 'template' => 'vp/vp-profil-vystavovatele'],
                'adresa-firmy' => ['title' => 'Adresa firmy', 'section' => 'vystavovatel', 'group' => 'firma', 'module' => 'events', 'template' => 'events/company-address'],
                'kontakty-firmy' => ['title' => 'Kontakty firmy', 'section' => 'vystavovatel', 'group' => 'firma', 'module' => 'events', 'template' => 'events/company-contacts'],
                'zastupci-firmy' => ['title' => 'Zástupci firmy', 'section' => 'vystavovatel', 'group' => 'firma', 'module' => 'events', 'template' => 'events/admin/admin-representative'],
                'pozice-firmy' => ['title' => 'Pozice firmy', 'section' => 'vystavovatel', 'group' => 'pozice', 'module' => 'events', 'template' => 'events/company-jobs'],
                'zarazeni-pozic' => ['title' => 'Zařazení pozic (tagy)', 'section' => 'vystavovatel', 'group' => 'pozice', 'module' => 'events', 'template' => 'events/job-to-tag'],
                'skener-stanku' => ['title' => 'Skener na stánku', 'section' => 'vystavovatel', 'group' => 'veletrh', 'url' => 'events/v1/scanner', 'feature' => 'vp.vstupenka'],
                'kontakty-ze-stanku' => ['title' => 'Kontakty ze stánku', 'section' => 'vystavovatel', 'group' => 'veletrh', 'url' => 'events/v1/stand/contacts', 'feature' => 'vp.stanek'],
                // Přidělování rolí (A9 – které role smí uživatel přidělit, rozhoduje formulář a kontrolér podle RoleGrantPolicy)
                'ucty' => ['title' => 'Účty', 'section' => 'role', 'group' => 'ucty', 'module' => 'auth', 'template' => 'auth/admin/admin-credentials'],
                'role' => ['title' => 'Role', 'section' => 'role', 'group' => 'ucty', 'module' => 'auth', 'template' => 'auth/admin/admin-role'],
                'obsluha' => ['title' => 'Obsluha veletrhu', 'section' => 'role', 'group' => 'ucty', 'url' => 'auth/v1/admin/staff',
                    'roles' => StaffAdminControler::ADMIN_ROLES, 'feature' => 'vp.obsluha'],
                // Administrace obsahu (fáze 2)
                'registr-statickych' => ['title' => 'Registr statických stránek', 'section' => 'red', 'group' => 'staticke', 'module' => 'red', 'template' => 'red/admin/static-registry'],
                // přidělování rolí editor a supervisor (RoleGrantPolicy, A9) – náhrada položek menu Red „menu red admin“
                'role-obsahu' => ['title' => 'Role editor a supervisor', 'section' => 'red', 'group' => 'role', 'module' => 'auth',
                    'template' => 'auth/admin/admin-credentials', 'feature' => RoleGrantPolicy::FEATURE],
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
                // dříve jen v menu Red „menu events admin“ (zrušeno 27. 12. 2026)
                'udrzba-firem' => ['title' => 'Údržba firem', 'section' => 'events', 'group' => 'udrzba', 'module' => 'events', 'template' => 'events/admin/maintenance/edit companies'],
                'synchronizace' => ['title' => 'Synchronizace', 'section' => 'events', 'group' => 'udrzba', 'module' => 'events', 'template' => 'events/synchro'],
                // Administrace veletrhu – hotové stránky s vlastním kontrolérem
                'losovani' => ['title' => 'Losování', 'section' => 'events', 'group' => 'veletrh', 'url' => 'events/v1/lottery', 'feature' => 'vp.losovani'],
                'rezervace' => ['title' => 'Rezervace pro školy', 'section' => 'events', 'group' => 'veletrh', 'url' => 'events/v1/reservation', 'feature' => 'vp.rezervace'],
                'prehled-skenu' => ['title' => 'Přehled skenů', 'section' => 'events', 'group' => 'veletrh', 'url' => 'events/v1/admin/scans', 'feature' => 'vp.vstupenka'],
                'kontakty-stanku' => ['title' => 'Kontakty ze stánků', 'section' => 'events', 'group' => 'veletrh', 'url' => 'events/v1/admin/stand-contacts', 'feature' => 'vp.stanek'],
                'souhlasy' => ['title' => 'Souhlasy návštěvníků', 'section' => 'events', 'group' => 'veletrh', 'url' => 'auth/v1/admin/consents',
                    'roles' => StaffAdminControler::ADMIN_ROLES, 'feature' => 'vp.souhlasy'],
                'odkazy' => ['title' => 'Odkazy a zdroje registrací', 'section' => 'events', 'group' => 'veletrh', 'url' => 'events/v1/promo',
                    'roles' => PromoControlerAbstract::ADMIN_ROLES, 'feature' => 'vp.odkazy'],
            ],
        ];
    }
}
