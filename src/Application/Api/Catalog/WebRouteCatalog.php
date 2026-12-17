<?php

namespace Application\Api\Catalog;

use Application\Api\ModuleRouteCatalogInterface;
use Application\Api\RouteDefinition;
use Web\Middleware\Page\Controler\ComponentControler;
use Web\Middleware\Page\Controler\FlashControler;
use Web\Middleware\Page\Controler\PageControler;

/**
 * Modulový katalog API rout — jediné místo deklarace pro tento modul.
 */
final class WebRouteCatalog implements ModuleRouteCatalogInterface {

    public static function definitions(): array {
        return [
            new RouteDefinition('GET', '/web/v1/flash', FlashControler::class, 'flash', null),
            new RouteDefinition('GET', '/web/v1/component/:name', ComponentControler::class, 'component', null),
            new RouteDefinition('GET', '/web/v1/page/block/:name', PageControler::class, 'block', null),
            new RouteDefinition('GET', '/web/v1/page/item/:uid', PageControler::class, 'item', null),
            new RouteDefinition('GET', '/web/v1/page/searchresult', PageControler::class, 'searchResult', null),
            // #170 (ADR 004): administrace v layoutu webu bez menu Red (katalog ConfigurationAdmin)
            new RouteDefinition('GET', '/web/v1/administrace', PageControler::class, 'administrace', null, 'vp.administrace'),
            new RouteDefinition('GET', '/web/v1/administrace/:page', PageControler::class, 'administracePage', null, 'vp.administrace'),
            // profil návštěvníka a vystavovatele mimo menu Red (stejný systém jako administrace, oblasti katalogu)
            new RouteDefinition('GET', '/web/v1/navstevnik', PageControler::class, 'navstevnik', null, 'vp.profily'),
            new RouteDefinition('GET', '/web/v1/navstevnik/:page', PageControler::class, 'navstevnikPage', null, 'vp.profily'),
            new RouteDefinition('GET', '/web/v1/vystavovatel', PageControler::class, 'vystavovatel', null, 'vp.profily'),
            new RouteDefinition('GET', '/web/v1/vystavovatel/:page', PageControler::class, 'vystavovatelPage', null, 'vp.profily'),
            new RouteDefinition('GET', '/', PageControler::class, 'home', null),
        ];
    }
}
