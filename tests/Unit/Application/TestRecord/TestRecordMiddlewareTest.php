<?php
declare(strict_types=1);

namespace Test\Unit\Application\TestRecord;

use Application\TestRecord\TestRecordContext;
use Application\TestRecord\TestRecordMiddleware;
use Application\TestRecord\TestRecordStorage;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UriInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** T3: middleware zapisuje jen s přepínačem a cookie, bez tokenů; kaskády jen jako hlášky z web/v1/flash. */
final class TestRecordMiddlewareTest extends TestCase
{
    private string $file;
    private TestRecordStorage $storage;
    private int $run;

    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite chybí');
        }
        $this->file = sys_get_temp_dir() . '/t3m-' . uniqid() . '/r.sqlite';
        $this->storage = new TestRecordStorage($this->file);
        $this->run = $this->storage->startRun('T1', 'S1', 'Návštěvník', '', '');
        TestRecordContext::useStorage($this->storage);
        TestRecordContext::forceEnabled(true);
    }

    protected function tearDown(): void
    {
        TestRecordContext::useStorage(null);
        TestRecordContext::forceEnabled(null);
        if (is_file($this->file)) {
            unlink($this->file);
            unlink(dirname($this->file) . '/.htaccess');
            rmdir(dirname($this->file));
        }
    }

    private function request(string $method, string $path, array $cookies, bool $cascade = false): ServerRequestInterface
    {
        $uri = $this->createMock(UriInterface::class);
        $uri->method('getPath')->willReturn($path);
        $r = $this->createMock(ServerRequestInterface::class);
        $r->method('getMethod')->willReturn($method);
        $r->method('getUri')->willReturn($uri);
        $r->method('getCookieParams')->willReturn($cookies);
        $r->method('hasHeader')->willReturnCallback(fn($h) => $cascade && $h === 'X-Cascade');
        return $r;
    }

    private function handler(int $status, string $location = '', string $body = ''): RequestHandlerInterface
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('__toString')->willReturn($body);
        $stream->method('isSeekable')->willReturn(true);
        $response = $this->createMock(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn($status);
        $response->method('getHeaderLine')->willReturnCallback(fn($h) => $h === 'Location' ? $location : '');
        $response->method('getBody')->willReturn($stream);
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn($response);
        return $handler;
    }

    public function testRecordsMaskedRequestsAndFlash(): void
    {
        $m = new TestRecordMiddleware();
        $cookie = [TestRecordContext::COOKIE => (string) $this->run];
        $m->process($this->request('GET', '/auth/v1/loginlink/abcdef0123456789', $cookie), $this->handler(303, 'https://x.cz/web/v1/navstevnik?a=1'));
        $m->process($this->request('GET', '/web/v1/navstevnik', $cookie), $this->handler(200));
        $m->process($this->request('GET', '/red/v1/component/menu', $cookie, true), $this->handler(200, '', '<div>menu</div>'));
        $m->process($this->request('GET', '/web/v1/flash', $cookie, true), $this->handler(200, '', '<div class="msg">Jste přihlášeni.</div>'));
        $m->process($this->request('GET', '/web/v1/flash', $cookie, true), $this->handler(200, '', '  '));
        $m->process($this->request('POST', '/events/v1/zaznam-testu/udalost', $cookie), $this->handler(204));
        $m->process($this->request('GET', '/web/v1/x', []), $this->handler(200));                              // bez cookie
        $events = $this->storage->events($this->run);
        $this->assertSame(['request', 'request', 'flash'], array_column($events, 'type'));
        $this->assertSame('/auth/v1/loginlink/:token', $events[0]['path']);
        $this->assertSame('→ /web/v1/navstevnik', $events[0]['text']);
        $this->assertSame(303, (int) $events[0]['status']);
        $this->assertSame('Jste přihlášeni.', $events[2]['text']);
    }

    public function testDisabledOrEndedRunRecordsNothing(): void
    {
        $m = new TestRecordMiddleware();
        $cookie = [TestRecordContext::COOKIE => (string) $this->run];
        TestRecordContext::forceEnabled(false);
        $m->process($this->request('GET', '/web/v1/a', $cookie), $this->handler(200));
        TestRecordContext::forceEnabled(true);
        $this->storage->endRun($this->run);
        $m->process($this->request('GET', '/web/v1/b', $cookie), $this->handler(200));
        $this->assertSame([], $this->storage->events($this->run));
    }
}
