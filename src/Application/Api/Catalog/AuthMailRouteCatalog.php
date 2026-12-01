<?php

namespace Application\Api\Catalog;

use Application\Api\ModuleRouteCatalogInterface;
use Application\Api\RouteDefinition;
use Auth\Middleware\AuthMail\Controler\AuthMailControler;
use Auth\Middleware\Login\Controler\RegistrationControler;
use FrontControler\Response\MutationResponseMode;

/**
 * #201: testovací e-maily auth – stack /authmail, přístup OperatorAccess (OperatorArea::authMail), jako /build.
 */
final class AuthMailRouteCatalog implements ModuleRouteCatalogInterface {

    public static function definitions(): array {
        return [
            new RouteDefinition('GET', '/authmail', AuthMailControler::class, 'panel', null),
            new RouteDefinition('POST', '/authmail/v1/testmail', RegistrationControler::class, 'testMail', MutationResponseMode::BROWSER_FORM),
        ];
    }
}
