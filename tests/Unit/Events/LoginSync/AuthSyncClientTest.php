<?php
declare(strict_types=1);

namespace Test\Unit\Events\LoginSync;

use Events\Service\ConnectionException;
use Events\Service\LoginSync\AuthSyncClient;
use Events\Service\LoginSync\LoginSyncConfig;
use Pes\Http\Helper\UriInfoInterface;
use Pes\Http\Request;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;

/** Z1b (#249): volání auth z events – adresa, odpovědi, odmítnutí. */
final class AuthSyncClientTest extends TestCase {

    private function request(?int $port = null): ServerRequestInterface {
        $uri = $this->createStub(UriInterface::class);
        $uri->method('getScheme')->willReturn('https');
        $uri->method('getHost')->willReturn('vs.dev.local');
        $uri->method('getPort')->willReturn($port);
        $info = $this->createStub(UriInfoInterface::class);
        $info->method('getSubdomainPath')->willReturn('/');
        $r = $this->createStub(ServerRequestInterface::class);
        $r->method('getUri')->willReturn($uri);
        $r->method('getAttribute')->willReturnCallback(fn($n) => $n === Request::URI_INFO_ATTRIBUTE_NAME ? $info : null);
        return $r;
    }

    private function client(?int $status, ?string $body, array &$calls, ?LoginSyncConfig $config = null): AuthSyncClient {
        return new class($config ?? new LoginSyncConfig([], 60, 'tajne'), $status, $body, $calls) extends AuthSyncClient {
            public function __construct(LoginSyncConfig $c, private ?int $status, private ?string $body, private array &$calls) {
                parent::__construct($c);
            }
            protected function post(string $url, string $json): array {
                $this->calls[] = [$url, $json];
                return [$this->status, $this->body];
            }
        };
    }

    public function testLoginsAndAddress(): void {
        $calls = [];
        $c = $this->client(200, '{"logins":{"a":"visitor","b":null}}', $calls);
        $this->assertSame(['a' => 'visitor', 'b' => null], $c->logins($this->request(8443)));
        $this->assertSame('https://vs.dev.local:8443/auth/v1/synchro', $calls[0][0]);
    }

    public function testValidUserWithRole(): void {
        $calls = [];
        $c = $this->client(200, '{"validFromAuth":"validUser","role":"representative"}', $calls);
        $this->assertSame(['valid' => true, 'role' => 'representative'], $c->validUser($this->request(), 'p1_zastupce'));
        $this->assertSame('https://vs.dev.local/auth/v1/validuser', $calls[0][0]);
        $this->assertSame('["p1_zastupce"]', $calls[0][1]);
        $this->assertSame(['valid' => false, 'role' => null],
            $this->client(200, '{"validFromAuth":"invalidUser","role":null}', $calls)->validUser($this->request(), 'x'));
    }

    public function testConfiguredAuthAddress(): void {
        $calls = [];
        $c = $this->client(200, '{"validFromAuth":"validUser","role":"visitor"}', $calls,
            new LoginSyncConfig([], 60, 'tajne', 3, 60, 'http://127.0.0.1/', 'revoluce.org'));
        $c->validUser($this->request(8443), 'x');
        $this->assertSame('http://127.0.0.1/auth/v1/validuser', $calls[0][0], 'adresa z konfigurace má přednost před požadavkem');
    }

    public function testForbiddenAndFailuresAreConnectionErrors(): void {
        $calls = [];
        foreach ([[403, '{"error":"forbidden"}'], [null, null], [500, 'x'], [200, 'neni json'], [200, '{"neco":1}']] as [$st, $body]) {
            try {
                $this->client($st, $body, $calls)->logins($this->request());
                $this->fail("bez výjimky pro $st");
            } catch (ConnectionException $e) {
                $this->assertStringNotContainsString('tajne', $e->getMessage(), 'tajemství nikdy do zprávy');
            }
        }
    }
}
