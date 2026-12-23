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

    /** H2c: zobrazení / stažení dokumentu a CSV export nesmí přepsat lastGet (po smazání dokumentu redirect na 404). */
    public function testShouldNotRecordLastGetForFileDownloads(): void
    {
        foreach (['/events/v1/visitorprofile/visitor/document/164/file', '/events/v1/job/5/jobrequest/visitor/document/7/file',
                  '/events/v1/admin/scans/csv', '/events/v1/promo-csv'] as $path) {
            $this->assertFalse($this->policy->shouldRecordLastGet($this->request('GET', $path, [])), $path);
        }
        $this->assertTrue($this->policy->shouldRecordLastGet($this->request('GET', '/web/v1/navstevnik/pracovni-udaje', [])));
        $this->assertTrue($this->policy->shouldRecordLastGet($this->request('GET', '/web/v1/page/profile', [])));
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
