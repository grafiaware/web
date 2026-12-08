<?php

namespace Application\Api\Catalog;

use Application\Api\ModuleRouteCatalogInterface;
use Application\Api\RouteDefinition;
use Auth\Middleware\AuthMail\Controler\AuthMailControler;
use Auth\Middleware\Login\Controler\RegistrationControler;
use FrontControler\Response\MutationResponseMode;
use Sendmail\Middleware\Sendmail\Controler\MailControler;

/**
 * #201: e-maily – stack /authmail, přístup OperatorAccess (OperatorArea::authMail, role build_operator) jako /build.
 * Testovací e-mail šablon auth (dřív /auth/v1/testmail) a kampaně (dřív /sendmail/v1/...).
 */
final class AuthMailRouteCatalog implements ModuleRouteCatalogInterface {

    public static function definitions(): array {
        return [
            new RouteDefinition('GET', '/authmail', AuthMailControler::class, 'panel', null),
            new RouteDefinition('POST', '/authmail/v1/testmail', RegistrationControler::class, 'testMail', MutationResponseMode::BROWSER_FORM),
            new RouteDefinition('POST', '/authmail/v1/validate/:campaign', MailControler::class, 'validate', MutationResponseMode::HTML_REPORT),
            new RouteDefinition('POST', '/authmail/v1/campaign/:campaign', MailControler::class, 'send', MutationResponseMode::HTML_REPORT),
            new RouteDefinition('POST', '/authmail/v1/send/:campaign', MailControler::class, 'sendCampaign', MutationResponseMode::HTML_REPORT),
        ];
    }
}
