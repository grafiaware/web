<?php

namespace Auth\Middleware\AuthMail;

use Application\Api\Catalog\AuthMailRouteCatalog;
use Application\Api\RouteCatalogWiring;
use Container\AuthContainerConfigurator;
use Container\AuthDbContainerConfigurator;
use Container\MailContainerConfigurator;
use Pes\Application\Middleware\AppMiddlewareAbstract;
use Pes\Container\Container;
use Pes\Router\RouteSegmentGenerator;
use Pes\Router\RouterInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Stack /authmail – testovací e-mail šablon auth a schránky zachycených zpráv.
 * Kampaně jsou na stacku /sendmail. Přístup hlídá AuthMailAccess před tímto middleware.
 * Kontejner mail + auth, bez statických šablon.
 */
class AuthMail extends AppMiddlewareAbstract implements MiddlewareInterface {

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface {
        $container =
            (new MailContainerConfigurator())->configure(        // pořadí jako dřívější Sendmail (MailControler)
                (new AuthContainerConfigurator())->configure(
                    (new AuthDbContainerConfigurator())->configure(
                        new Container($this->getApp()->getAppContainer())
                    )
                )
            );
        /** @var RouteSegmentGenerator $routeGenerator */
        $routeGenerator = $container->get(RouteSegmentGenerator::class);
        RouteCatalogWiring::wire($routeGenerator, $container, AuthMailRouteCatalog::definitions(), ['GET', 'POST']);
        /** @var RouterInterface $router */
        $router = $container->get(RouterInterface::class);
        $router->exchangeRoutes($routeGenerator);
        return $router->process($request, $handler);
    }
}
