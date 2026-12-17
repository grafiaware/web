<?php
declare(strict_types=1);

namespace Test\Unit\Web;

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use Web\Service\PublicBaseUrl;

final class PublicBaseUrlTest extends TestCase
{
    protected function setUp(): void
    {
        $this->isolatePublicUrlEnv();
        parent::setUp();
    }

    protected function tearDown(): void
    {
        $this->isolatePublicUrlEnv();
        $this->setFileEnv(null);
        parent::tearDown();
    }

    public function testUsesRequestHostWhenPublicHostEmpty(): void
    {
        $request = $this->request('http', 'localhost:8080');
        $url = PublicBaseUrl::absolute($request, '/', 'events/v1/scan/L1');
        $this->assertSame('http://localhost:8080/events/v1/scan/L1', $url);
    }

    public function testOverridesHostFromEnv(): void
    {
        putenv('WEB_PUBLIC_HOST=ps.dev.local');
        putenv('WEB_PUBLIC_SCHEME=https');
        $request = $this->request('http', 'localhost:8080');
        $url = PublicBaseUrl::absolute($request, '/', 'events/v1/scan/L1');
        $this->assertSame('https://ps.dev.local/events/v1/scan/L1', $url);
    }

    public function testDefaultDevHosts(): void
    {
        $this->assertSame(
            ['ps.dev.local', 'vs.dev.local', 'ks.dev.local'],
            PublicBaseUrl::devHosts()
        );
    }

    public function testCustomDevHosts(): void
    {
        putenv('WEB_DEV_HOSTS=ps.dev.local, vs.dev.local ,ks.dev.local');
        $this->assertSame(
            ['ps.dev.local', 'vs.dev.local', 'ks.dev.local'],
            PublicBaseUrl::devHosts()
        );
    }

    private function request(string $scheme, string $host): ServerRequestInterface
    {
        $uri = $this->createMock(UriInterface::class);
        $uri->method('getScheme')->willReturn($scheme);
        $uri->method('getHost')->willReturn(explode(':', $host)[0]);

        $request = $this->createMock(ServerRequestInterface::class);
        $request->method('getUri')->willReturn($uri);
        $request->method('getServerParams')->willReturn(['HTTP_HOST' => $host]);
        return $request;
    }

    /**
     * PublicBaseUrl čte getenv, $_SERVER/$_ENV i `.env` v kořeni repo.
     * Lokální Docker `.env` (WEB_PUBLIC_HOST=ps.dev.local) nesmí přepsat očekávání testu.
     */
    private function isolatePublicUrlEnv(): void
    {
        foreach (['WEB_PUBLIC_HOST', 'WEB_PUBLIC_SCHEME', 'WEB_DEV_HOSTS'] as $name) {
            putenv($name);
            unset($_SERVER[$name], $_ENV[$name]);
        }
        $this->setFileEnv([]);
    }

    /** @param array<string, string>|null $values */
    private function setFileEnv(?array $values): void
    {
        $ref = new \ReflectionClass(PublicBaseUrl::class);
        $prop = $ref->getProperty('fileEnv');
        $prop->setAccessible(true);
        $prop->setValue(null, $values);
    }
}
