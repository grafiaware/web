<?php

namespace Application\Api\Catalog;

use Application\Api\ModuleRouteCatalogInterface;
use Application\Api\RouteDefinition;
use Auth\Middleware\Login\Controler\AuthControler;
use Auth\Middleware\Login\Controler\ComponentAuthControler;
use Auth\Middleware\Login\Controler\ComponentStaticControler;
use Auth\Middleware\Login\Controler\ConfirmControler;
use Auth\Middleware\Login\Controler\LoginLinkControler;
use Auth\Middleware\Login\Controler\ConsentControler;
use Auth\Middleware\Login\Controler\ConsentAdminControler;
use Auth\Middleware\Login\Controler\DisplayNameControler;
use Auth\Middleware\Login\Controler\AccountControler;
use Auth\Middleware\Login\Controler\AdminPageControler;
use Auth\Middleware\Login\Controler\SetPasswordControler;
use Auth\Middleware\Login\Controler\UnconfirmedRegistrationControler;
use Auth\Middleware\Login\Controler\LoginLogoutControler;
use Auth\Middleware\Login\Controler\PasswordControler;
use Auth\Middleware\Login\Controler\QrImageControler;
use Auth\Middleware\Login\Controler\StaffAdminControler;
use Auth\Middleware\Login\Controler\StaffControler;
use Auth\Middleware\Login\Controler\RegistrationControler;
use Auth\Middleware\Login\Controler\SynchroControler;
use FrontControler\Response\MutationResponseMode;
use StaticRegistry\Middleware\Controler\StaticRegistryControler;

/**
 * Modulový katalog API rout — jediné místo deklarace pro tento modul.
 */
final class AuthRouteCatalog implements ModuleRouteCatalogInterface {

    public static function definitions(): array {
        return [
            // #201: testovací e-mail přesunut do AuthMailRouteCatalog – POST /authmail/v1/testmail (přístup role build_operator, OperatorAccess)
            // #188: '/auth/v1/mailCompletRegistrationRepre' zrušena – bez přihlášení posílala e-mail na adresu libovolného loginu;
            // e-mail po přiřazení zástupce posílá Events\Service\Company\RepresentativeMailer
            // #170 (ADR 004): administrace – obsah šablonových stránek auth (kaskáda v layoutu web/v1/administrace/:page)
            new RouteDefinition('GET', '/auth/v1/administrace/:page', AdminPageControler::class, 'page', null, 'vp.administrace'),
            new RouteDefinition('GET', '/auth/v1/static/registry', StaticRegistryControler::class, 'list', null),
            new RouteDefinition('GET', '/auth/v1/static/registry/:menuItemId', StaticRegistryControler::class, 'get', null),
            new RouteDefinition('GET', '/auth/v1/static/templates', StaticRegistryControler::class, 'templates', null),
            new RouteDefinition('GET', '/auth/v1/static/:staticName', ComponentStaticControler::class, 'static', null),
            new RouteDefinition('PUT', '/auth/v1/static/registry/:menuItemId', StaticRegistryControler::class, 'upsert', MutationResponseMode::MACHINE_API),
            new RouteDefinition('DELETE', '/auth/v1/static/registry/:menuItemId', StaticRegistryControler::class, 'delete', MutationResponseMode::MACHINE_API),
            new RouteDefinition('GET', '/auth/v1/component/:name', ComponentAuthControler::class, 'component', null),
            new RouteDefinition('POST', '/auth/v1/logout', LoginLogoutControler::class, 'logout', MutationResponseMode::BROWSER_FORM),
            new RouteDefinition('POST', '/auth/v1/login', LoginLogoutControler::class, 'login', MutationResponseMode::BROWSER_FORM),
            new RouteDefinition('POST', '/auth/v1/register', RegistrationControler::class, 'register', MutationResponseMode::BROWSER_FORM),
            new RouteDefinition('GET', '/auth/v1/registerapplication/:loginname', RegistrationControler::class, 'registerapplication', null),
            new RouteDefinition('GET', '/auth/v1/confirm/:uid', ConfirmControler::class, 'confirm', null),
            new RouteDefinition('POST', '/auth/v1/confirm/:uid', ConfirmControler::class, 'confirmAndLogin', MutationResponseMode::BROWSER_FORM, 'vp.registrace-emailem'),
            // C1 souhlasy (#263)
            new RouteDefinition('GET', '/auth/v1/consent', ConsentControler::class, 'page', null, 'vp.souhlasy'),
            new RouteDefinition('POST', '/auth/v1/consent', ConsentControler::class, 'grant', MutationResponseMode::BROWSER_FORM, 'vp.souhlasy'),
            new RouteDefinition('GET', '/auth/v1/consent/revoke', ConsentControler::class, 'revokePage', null, 'vp.souhlasy'),
            new RouteDefinition('POST', '/auth/v1/consent/revoke', ConsentControler::class, 'revoke', MutationResponseMode::BROWSER_FORM, 'vp.souhlasy'),
            new RouteDefinition('GET', '/auth/v1/admin/consents', ConsentAdminControler::class, 'page', null, 'vp.souhlasy'),
            new RouteDefinition('POST', '/auth/v1/admin/consents/newterms', ConsentAdminControler::class, 'newTerms', MutationResponseMode::BROWSER_FORM, 'vp.souhlasy'),
            new RouteDefinition('POST', '/auth/v1/admin/consents/deletions', ConsentAdminControler::class, 'deletions', MutationResponseMode::BROWSER_FORM, 'vp.souhlasy'),
            new RouteDefinition('POST', '/auth/v1/loginlink', LoginLinkControler::class, 'send', MutationResponseMode::BROWSER_FORM, 'vp.prihlaseni-odkazem'),
            new RouteDefinition('GET', '/auth/v1/loginlink/:token', LoginLinkControler::class, 'page', null, 'vp.prihlaseni-odkazem'),
            new RouteDefinition('POST', '/auth/v1/loginlink/:token', LoginLinkControler::class, 'login', MutationResponseMode::BROWSER_FORM, 'vp.prihlaseni-odkazem'),
            new RouteDefinition('POST', '/auth/v1/account', AccountControler::class, 'create', MutationResponseMode::BROWSER_FORM, 'vp.zakladani-uctu'),
            new RouteDefinition('POST', '/auth/v1/api/account', AccountControler::class, 'createJson', MutationResponseMode::MACHINE_API, 'vp.zakladani-uctu'),
            new RouteDefinition('POST', '/auth/v1/account/:loginname/setpasswordlink', AccountControler::class, 'sendSetPasswordLink', MutationResponseMode::BROWSER_FORM, 'vp.zakladani-uctu'),
            // A9 správa účtů a rolí (docs/vp/zadani/A9.md)
            new RouteDefinition('POST', '/auth/v1/account/:loginname/update', AccountControler::class, 'update', MutationResponseMode::BROWSER_FORM, 'vp.sprava-roli'),
            new RouteDefinition('GET', '/auth/v1/setpassword/:token', SetPasswordControler::class, 'page', null, 'vp.zakladani-uctu'),
            new RouteDefinition('POST', '/auth/v1/setpassword/:token', SetPasswordControler::class, 'save', MutationResponseMode::BROWSER_FORM, 'vp.zakladani-uctu'),
            new RouteDefinition('POST', '/auth/v1/admin/unconfirmed/clean', UnconfirmedRegistrationControler::class, 'clean', MutationResponseMode::BROWSER_FORM, 'vp.uklid-registraci'),
            new RouteDefinition('POST', '/auth/v1/displayname', DisplayNameControler::class, 'change', MutationResponseMode::BROWSER_FORM, 'vp.osobni-jmeno'),
            new RouteDefinition('POST', '/auth/v1/forgottenpassword', PasswordControler::class, 'forgottenPassword', MutationResponseMode::BROWSER_FORM),
            new RouteDefinition('POST', '/auth/v1/changepassword', PasswordControler::class, 'changePassword', MutationResponseMode::BROWSER_FORM),
            new RouteDefinition('POST', '/auth/v1/credentials/:loginnamefk', AuthControler::class, 'updateCredentials', MutationResponseMode::BROWSER_FORM),
            new RouteDefinition('POST', '/auth/v1/role', AuthControler::class, 'addRole', MutationResponseMode::BROWSER_FORM),
            new RouteDefinition('POST', '/auth/v1/role/:role', AuthControler::class, 'updateRole', MutationResponseMode::BROWSER_FORM),
            new RouteDefinition('POST', '/auth/v1/role/:role/remove', AuthControler::class, 'removeRole', MutationResponseMode::BROWSER_FORM),
            // B1 (#234): obsluha veletrhu – přihlášení kartičkou stanoviště / jménem + PINem, administrace obsluhy
            new RouteDefinition('GET', '/auth/v1/staff', StaffControler::class, 'home', null, 'vp.obsluha'),
            new RouteDefinition('POST', '/auth/v1/staff', StaffControler::class, 'pinLogin', MutationResponseMode::BROWSER_FORM, 'vp.obsluha'),
            new RouteDefinition('POST', '/auth/v1/staff/person', StaffControler::class, 'setPerson', MutationResponseMode::BROWSER_FORM, 'vp.obsluha'),
            new RouteDefinition('GET', '/auth/v1/staff/card/:token', StaffControler::class, 'cardPage', null, 'vp.obsluha'),
            new RouteDefinition('POST', '/auth/v1/staff/card/:token', StaffControler::class, 'cardLogin', MutationResponseMode::BROWSER_FORM, 'vp.obsluha'),
            new RouteDefinition('GET', '/auth/v1/admin/staff', StaffAdminControler::class, 'page', null, 'vp.obsluha'),
            new RouteDefinition('POST', '/auth/v1/admin/remember/revokeall', StaffAdminControler::class, 'revokeRemembered', MutationResponseMode::BROWSER_FORM, 'vp.zustat-prihlasen'),   // A10
            new RouteDefinition('POST', '/auth/v1/admin/staff/station', StaffAdminControler::class, 'createStation', MutationResponseMode::BROWSER_FORM, 'vp.obsluha'),
            new RouteDefinition('POST', '/auth/v1/admin/staff/station/:login/rename', StaffAdminControler::class, 'renameStation', MutationResponseMode::BROWSER_FORM, 'vp.obsluha'),
            new RouteDefinition('POST', '/auth/v1/admin/staff/station/:login/activate', StaffAdminControler::class, 'activateStation', MutationResponseMode::BROWSER_FORM, 'vp.obsluha'),
            new RouteDefinition('POST', '/auth/v1/admin/staff/station/:login/deactivate', StaffAdminControler::class, 'deactivateStation', MutationResponseMode::BROWSER_FORM, 'vp.obsluha'),
            new RouteDefinition('POST', '/auth/v1/admin/staff/station/:login/card', StaffAdminControler::class, 'issueCard', MutationResponseMode::HTML_REPORT, 'vp.obsluha'),
            new RouteDefinition('POST', '/auth/v1/admin/staff/cards', StaffAdminControler::class, 'issueCardSet', MutationResponseMode::HTML_REPORT, 'vp.obsluha'),
            new RouteDefinition('POST', '/auth/v1/admin/staff/person', StaffAdminControler::class, 'createPerson', MutationResponseMode::BROWSER_FORM, 'vp.obsluha'),
            new RouteDefinition('POST', '/auth/v1/admin/staff/person/:id/rename', StaffAdminControler::class, 'renamePerson', MutationResponseMode::BROWSER_FORM, 'vp.obsluha'),
            new RouteDefinition('POST', '/auth/v1/admin/staff/person/:id/pin', StaffAdminControler::class, 'setPin', MutationResponseMode::BROWSER_FORM, 'vp.obsluha'),
            new RouteDefinition('POST', '/auth/v1/admin/staff/person/:id/activate', StaffAdminControler::class, 'activatePerson', MutationResponseMode::BROWSER_FORM, 'vp.obsluha'),
            new RouteDefinition('POST', '/auth/v1/admin/staff/person/:id/deactivate', StaffAdminControler::class, 'deactivatePerson', MutationResponseMode::BROWSER_FORM, 'vp.obsluha'),
            new RouteDefinition('GET', '/auth/v1/qrimage/:qr', QrImageControler::class, 'qrImage', null),
            new RouteDefinition('POST', '/auth/v1/synchro', SynchroControler::class, 'synchro', MutationResponseMode::MACHINE_API),
            new RouteDefinition('POST', '/auth/v1/validuser', SynchroControler::class, 'validUser', MutationResponseMode::MACHINE_API),
        ];
    }
}
