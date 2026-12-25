<?php
declare(strict_types=1);

namespace Test\Unit\Status;

use Pes\Application\AppInterface;
use Pes\Http\Helper\UriInfoInterface;
use Pes\Http\Request;
use Pes\Http\Response;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Status\Middleware\PresentationStatus;
use Status\Model\Entity\Presentation;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Session\SessionUnlockPolicy;

/**
 * #338: last GET se uloží předběžně (čte ho Transform), po ne-stránkové odpovědi se vrátí předchozí hodnota.
 */
final class PresentationStatusLastGetTest extends TestCase
{
    public function testHtmlGetBecomesLastGet(): void
    {
        $presentation = $this->presentation('/puvodni');
        $this->process($presentation, $this->getRequest('/web/v1/page/item/abc'), $this->htmlResponse());

        $this->assertSame('/web/v1/page/item/abc', $presentation->getLastGetResourcePath());
    }

    public function testImageGetRestoresPreviousLastGet(): void
    {
        $presentation = $this->presentation('/web/v1/page/item/abc');
        $png = (new Response())
            ->withHeader('Content-Type', 'image/png');

        $this->process($presentation, $this->getRequest('/events/v1/ticket/icon/192'), $png);

        $this->assertSame('/web/v1/page/item/abc', $presentation->getLastGetResourcePath());
    }

    public function testJsonGetRestoresPreviousLastGet(): void
    {
        $presentation = $this->presentation('/web/v1/page/item/abc');
        $json = (new Response())
            ->withHeader('Content-Type', 'application/json');

        $this->process($presentation, $this->getRequest('/events/v1/source'), $json);

        $this->assertSame('/web/v1/page/item/abc', $presentation->getLastGetResourcePath());
    }

    public function testCascadeGetDoesNotChangeLastGet(): void
    {
        $presentation = $this->presentation('/web/v1/page/item/abc');
        $this->process(
            $presentation,
            $this->getRequest('/web/v1/component/flash', cascade: true),
            $this->htmlResponse()
        );

        $this->assertSame('/web/v1/page/item/abc', $presentation->getLastGetResourcePath());
    }

    private function presentation(string $lastGet): Presentation
    {
        $presentation = new Presentation();
        $presentation->setLanguageCode('cs');
        $presentation->setLastGetResourcePath($lastGet);
        return $presentation;
    }

    private function htmlResponse(): Response
    {
        return (new Response())->withHeader('Content-Type', 'text/html; charset=utf-8');
    }

    private function getRequest(string $restUri, bool $cascade = false): ServerRequestInterface
    {
        $uriInfo = $this->createStub(UriInfoInterface::class);
        $uriInfo->method('getRestUri')->willReturn($restUri);

        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getMethod')->willReturn('GET');
        $request->method('hasHeader')->willReturnCallback(
            static fn(string $name): bool => $cascade && $name === SessionUnlockPolicy::CASCADE_HEADER
        );
        $request->method('getHeaderLine')->willReturn('');
        $request->method('getAttribute')->willReturnCallback(
            static fn(string $name) => $name === Request::URI_INFO_ATTRIBUTE_NAME ? $uriInfo : null
        );

        return $request;
    }

    private function process(
        Presentation $presentation,
        ServerRequestInterface $request,
        Response $response
    ): void {
        $repo = $this->createStub(StatusPresentationRepo::class);
        $repo->method('get')->willReturn($presentation);
        $repo->method('isFinished')->willReturn(false);

        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')->willReturnCallback(
            static function (string $id) use ($repo) {
                return match ($id) {
                    SessionUnlockPolicy::class => new SessionUnlockPolicy(),
                    StatusPresentationRepo::class => $repo,
                    default => throw new \RuntimeException($id),
                };
            }
        );

        $app = $this->createStub(AppInterface::class);
        $app->method('getAppContainer')->willReturn($container);

        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn($response);

        $middleware = new PresentationStatus();
        $middleware->setApp($app);
        $middleware->process($request, $handler);
    }
}
