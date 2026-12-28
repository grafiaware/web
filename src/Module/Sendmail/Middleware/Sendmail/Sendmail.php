<?php

namespace Sendmail\Middleware\Sendmail;

use Application\Api\Catalog\SendmailRouteCatalog;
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
 * Stack /sendmail – kampaně (validate, campaign, send).
 * Přístup hlídá OperatorAccess před tímto middleware. Kontejner mail + auth.
 */
class Sendmail extends AppMiddlewareAbstract implements MiddlewareInterface {

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface {
        $container =
            (new MailContainerConfigurator())->configure(
                (new AuthContainerConfigurator())->configure(
                    (new AuthDbContainerConfigurator())->configure(
                        new Container($this->getApp()->getAppContainer())
                    )
                )
            );
        /** @var RouteSegmentGenerator $routeGenerator */
        $routeGenerator = $container->get(RouteSegmentGenerator::class);
        RouteCatalogWiring::wire($routeGenerator, $container, SendmailRouteCatalog::definitions(), ['POST']);
        /** @var RouterInterface $router */
        $router = $container->get(RouterInterface::class);
        $router->exchangeRoutes($routeGenerator);
        return $router->process($request, $handler);
    }
}
