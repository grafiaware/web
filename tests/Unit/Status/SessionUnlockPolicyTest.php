<?php
declare(strict_types=1);

namespace Test\Unit\Status;

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use Status\Session\SessionUnlockPolicy;

final class SessionUnlockPolicyTest extends TestCase
{
    private SessionUnlockPolicy $policy;

    protected function setUp(): void
    {
        $this->policy = new SessionUnlockPolicy();
    }

    public function testIsCascadeGetRequiresGetAndHeader(): void
    {
        $this->assertTrue(
            $this->policy->isCascadeGet($this->request('GET', '/page', [SessionUnlockPolicy::CASCADE_HEADER => '1']))
        );
        $this->assertFalse(
            $this->policy->isCascadeGet($this->request('POST', '/page', [SessionUnlockPolicy::CASCADE_HEADER => '1']))
        );
        $this->assertFalse(
            $this->policy->isCascadeGet($this->request('GET', '/page', []))
        );
    }

    public function testShouldFinishIsFalseForNewSessionCascade(): void
    {
        $request = $this->request('GET', '/page', [SessionUnlockPolicy::CASCADE_HEADER => '1']);

        $this->assertTrue($this->policy->isNewSessionCascadeAnomaly($request, true));
        $this->assertFalse($this->policy->shouldFinish($request, true));
    }

    public function testShouldFinishIsTrueForExistingSessionCascade(): void
    {
        $request = $this->request('GET', '/page', [SessionUnlockPolicy::CASCADE_HEADER => '1']);

        $this->assertTrue($this->policy->shouldFinish($request, false));
    }

    public function testNeedsReopenForFlashAndPresentedDriverPaths(): void
    {
        $headers = [SessionUnlockPolicy::CASCADE_HEADER => '1'];

        $this->assertTrue(
            $this->policy->needsReopen($this->request('GET', '/web/v1/component/flash', $headers))
        );
        $this->assertTrue(
            $this->policy->needsReopen($this->request('GET', '/web/v1/flash', $headers))
        );
        $this->assertTrue(
            $this->policy->needsReopen($this->request('GET', '/red/v1/presenteddriver/abc', $headers))
        );
        $this->assertFalse(
            $this->policy->needsReopen($this->request('GET', '/web/v1/page/home', $headers))
        );
    }

    public function testShouldRecordLastGetOnlyForPlainGet(): void
    {
        $this->assertTrue($this->policy->shouldRecordLastGet($this->request('GET', '/home', [])));
        $this->assertFalse(
            $this->policy->shouldRecordLastGet(
                $this->request('GET', '/home', [SessionUnlockPolicy::CASCADE_HEADER => '1'])
            )
        );
        $this->assertFalse($this->policy->shouldRecordLastGet($this->request('POST', '/home', [])));
    }

    /** lastGet jen pro stránky: soubory, obrázky, JSON, JS, přesměrování a chyby ne (rozhoduje odpověď, ne routa). */
    public function testIsPageResponse(): void
    {
        $r = new \Pes\Http\Response();
        $this->assertTrue($this->policy->isPageResponse($r->withHeader('Content-Type', 'text/html; charset=utf-8')));
        $this->assertTrue($this->policy->isPageResponse($r), 'bez Content-Type = HTML výstup PHP');
        $this->assertFalse($this->policy->isPageResponse($r->withHeader('Content-Type', 'application/pdf')
                ->withHeader('Content-Disposition', 'inline; filename="cv.pdf"')), 'dokument (H2c)');
        $this->assertFalse($this->policy->isPageResponse($r->withHeader('Content-Type', 'text/csv; charset=utf-8')), 'CSV export');
        $this->assertFalse($this->policy->isPageResponse($r->withHeader('Content-Type', 'image/png')), 'QR kód, ikona');
        $this->assertFalse($this->policy->isPageResponse($r->withHeader('Content-Type', 'application/json')));
        $this->assertFalse($this->policy->isPageResponse($r->withHeader('Content-Type', 'application/javascript')), 'service worker');
        $this->assertFalse($this->policy->isPageResponse($r->withHeader('Content-Type', 'text/html')
                ->withHeader('Content-Disposition', 'attachment; filename="export.html"')), 'stažení HTML');
        $this->assertFalse($this->policy->isPageResponse($r->withStatus(303)), 'přesměrování');
        $this->assertFalse($this->policy->isPageResponse($r->withStatus(404)->withHeader('Content-Type', 'text/html')), 'chybová stránka');
    }

    /** F1: fetch events/v1/source (Accept: application/json) nesmí přepsat lastGet po loginu. */
    public function testShouldNotRecordLastGetForJsonAcceptFetch(): void
    {
        $this->assertFalse(
            $this->policy->shouldRecordLastGet(
                $this->request('GET', '/events/v1/source', ['Accept' => 'application/json'])
            )
        );
        // navigace prohlížeče (HTML) se stále ukládá
        $this->assertTrue(
            $this->policy->shouldRecordLastGet(
                $this->request(
                    'GET',
                    '/events/v1/source',
                    ['Accept' => 'text/html,application/xhtml+xml,application/json;q=0.9,*/*;q=0.8']
                )
            )
        );
    }

    public function testPresentedDriverUri(): void
    {
        $this->assertSame(
            'red/v1/presenteddriver/menu-42',
            SessionUnlockPolicy::presentedDriverUri('menu-42')
        );
    }

    public function testFollowUpFromAttributeAfterMarkRequest(): void
    {
        $cascade = $this->request('GET', '/page', [SessionUnlockPolicy::CASCADE_HEADER => '1']);
        $this->assertTrue($this->policy->isFollowUpRequest($cascade), 'bez atributu podle hlavičky');

        $marked = $this->createMock(ServerRequestInterface::class);
        $marked->method('getAttribute')->willReturnCallback(
            static fn(string $name) => $name === SessionUnlockPolicy::ATTR_FOLLOW_UP ? false : null
        );
        $marked->method('getMethod')->willReturn('GET');
        $marked->method('hasHeader')->willReturn(true);
        $this->assertFalse($this->policy->isFollowUpRequest($marked), 'atribut z UnlockStatus má přednost');

        $request = $this->createMock(ServerRequestInterface::class);
        $request->method('getMethod')->willReturn('GET');
        $request->method('hasHeader')->willReturn(true);
        $request->expects($this->once())->method('withAttribute')
            ->with(SessionUnlockPolicy::ATTR_FOLLOW_UP, true)->willReturn($request);
        $this->policy->markRequest($request);
    }

    private function request(string $method, string $path, array $headers): ServerRequestInterface
    {
        $uri = $this->createMock(UriInterface::class);
        $uri->method('getPath')->willReturn($path);

        $request = $this->createMock(ServerRequestInterface::class);
        $request->method('getMethod')->willReturn($method);
        $request->method('getUri')->willReturn($uri);
        $request->method('hasHeader')->willReturnCallback(
            static fn(string $name): bool => array_key_exists($name, $headers)
        );
        $request->method('getHeaderLine')->willReturnCallback(
            static fn(string $name): string => isset($headers[$name]) ? (string) $headers[$name] : ''
        );

        return $request;
    }
}
