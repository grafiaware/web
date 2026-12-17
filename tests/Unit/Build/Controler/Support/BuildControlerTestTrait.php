<?php

declare(strict_types=1);

namespace Test\Unit\Build\Controler\Support;

use Application\Api\RouteDefinition;
use FrontControler\Response\MutationResponseMode;
use Pes\Http\Helper\UriInfoInterface;
use Pes\Http\Request;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Status\Model\Entity\PresentationInterface;
use Status\Model\Repository\StatusFlashRepo;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Model\Repository\StatusSecurityRepo;

/**
 * Společné stuby pro unit testy Build kontrolerů (bez DB, bez session).
 *
 * @mixin TestCase
 */
trait BuildControlerTestTrait
{
    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    protected function makeBuildControler(string $class, ?ContainerInterface $container = null): object
    {
        $presentation = $this->createStub(PresentationInterface::class);
        $presentation->method('getLanguageCode')->willReturn('cs');

        $presentationRepo = $this->createStub(StatusPresentationRepo::class);
        $presentationRepo->method('getClone')->willReturn($presentation);

        $ctrl = new $class(
            $this->createStub(StatusSecurityRepo::class),
            $this->createStub(StatusFlashRepo::class),
            $presentationRepo,
        );
        if ($container !== null) {
            $ctrl->injectContainer($container);
        }

        return $ctrl;
    }

    /**
     * @param array<string, mixed>|null $parsedBody
     */
    protected function buildRequest(?array $parsedBody = null, string $basePath = '/'): ServerRequestInterface
    {
        $info = $this->createStub(UriInfoInterface::class);
        $info->method('getSubdomainPath')->willReturn($basePath);

        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getParsedBody')->willReturn($parsedBody);
        $request->method('getAttribute')->willReturnCallback(
            static fn ($name) => $name === Request::URI_INFO_ATTRIBUTE_NAME ? $info : null
        );

        return $request;
    }

    protected function bindHtmlReport(object $ctrl, string $method, string $pattern): void
    {
        $ctrl->bindRouteResponse(new RouteDefinition(
            $method,
            $pattern,
            $ctrl::class,
            'x',
            MutationResponseMode::HTML_REPORT,
        ));
    }

    protected function responseBody(ResponseInterface $response): string
    {
        $response->getBody()->rewind();

        return (string) $response->getBody();
    }

    /**
     * @param array<string, mixed> $map
     */
    protected function mapContainer(array $map): ContainerInterface
    {
        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')->willReturnCallback(
            static function (string $id) use ($map) {
                if (!array_key_exists($id, $map)) {
                    throw new \RuntimeException("Testovací kontejner nemá klíč: {$id}");
                }

                return $map[$id];
            }
        );
        $container->method('has')->willReturnCallback(
            static fn (string $id): bool => array_key_exists($id, $map)
        );

        return $container;
    }
}
