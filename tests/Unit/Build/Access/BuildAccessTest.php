<?php
declare(strict_types=1);

namespace Test\Unit\Build\Access;

use Access\Enum\RoleEnum;
use Build\Service\Access\BuildAccessPolicy;
use Build\Service\Access\GlobalBuildOperator;
use Configuration\RootLocalConfiguration;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;

/**
 * ADR 003: přístup k Build panelu – účet z konfigurace, režim B1/B2, Basic auth, původ POST, formát konfigurace.
 */
final class BuildAccessTest extends TestCase {

    private function request(string $method = 'GET', array $headers = [], array $server = [],
            string $scheme = 'http', string $host = 'web.test'): ServerRequestInterface {
        $uri = $this->createMock(UriInterface::class);
        $uri->method('getScheme')->willReturn($scheme);
        $uri->method('getHost')->willReturn($host);
        $request = $this->createMock(ServerRequestInterface::class);
        $request->method('getMethod')->willReturn($method);
        $request->method('getUri')->willReturn($uri);
        $request->method('getServerParams')->willReturn($server);
        $lower = array_change_key_case($headers, CASE_LOWER);
        $request->method('getHeaderLine')->willReturnCallback(fn($name) => (string) ($lower[strtolower($name)] ?? ''));
        return $request;
    }

    public function testOperatorFromConfiguration(): void {
        $hash = password_hash('heslo-pro-build-123', PASSWORD_DEFAULT);
        $operator = new GlobalBuildOperator(['enabled' => true, 'loginName' => 'global_build_operator', 'passwordHash' => $hash]);
        $this->assertTrue($operator->verify('Global_Build_Operator', 'heslo-pro-build-123'));
        $this->assertFalse($operator->verify('global_build_operator', 'spatne'));
        $this->assertFalse($operator->verify('jiny', 'heslo-pro-build-123'));
        $this->assertFalse((new GlobalBuildOperator(['enabled' => false, 'passwordHash' => $hash]))->verify('global_build_operator', 'heslo-pro-build-123'));
        $this->assertFalse((new GlobalBuildOperator(['enabled' => true, 'passwordHash' => '']))->isActive());
        $this->assertFalse((new GlobalBuildOperator(null))->isActive());
        $this->assertSame(RoleEnum::GLOBAL_BUILD_OPERATOR, $operator->loginAggregate()->getCredentials()->getRoleFk());
    }

    public function testModeAndSessionRoles(): void {
        $policy = new BuildAccessPolicy();
        $this->assertSame(BuildAccessPolicy::MODE_BASIC, $policy->mode(true, false), 'produkce vždy Basic');
        $this->assertSame(BuildAccessPolicy::MODE_BASIC, $policy->mode(false, true), 'HTTPS = Basic');
        $this->assertSame(BuildAccessPolicy::MODE_FORM, $policy->mode(false, false), 'WAMP bez HTTPS = formulář');
        $this->assertTrue($policy->isAllowedSessionRole(RoleEnum::BUILD_OPERATOR));
        $this->assertTrue($policy->isAllowedSessionRole(RoleEnum::GLOBAL_BUILD_OPERATOR));
        $this->assertFalse($policy->isAllowedSessionRole(RoleEnum::SUPERVISOR), 'supervisor už ne');
        $this->assertFalse($policy->isAllowedSessionRole(null));
        $this->assertTrue($policy->isHttps($this->request('GET', [], [], 'https')));
        $this->assertTrue($policy->isHttps($this->request('GET', [], ['HTTPS' => 'on'])));
        $this->assertFalse($policy->isHttps($this->request('GET', [], ['HTTPS' => 'off'])));
    }

    public function testBasicCredentials(): void {
        $policy = new BuildAccessPolicy();
        $this->assertSame(['op', 'p:w'], $policy->basicCredentials($this->request('GET', [], ['PHP_AUTH_USER' => 'op', 'PHP_AUTH_PW' => 'p:w'])));
        $this->assertSame(['op', 'p:w'], $policy->basicCredentials($this->request('GET', ['Authorization' => 'Basic ' . base64_encode('op:p:w')])));
        $this->assertSame(['op', 'x'], $policy->basicCredentials($this->request('GET', [], ['REDIRECT_HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('op:x')])));
        $this->assertNull($policy->basicCredentials($this->request('GET', ['Authorization' => 'Bearer abc'])));
        $this->assertNull($policy->basicCredentials($this->request()));
    }

    public function testSameOriginPost(): void {
        $policy = new BuildAccessPolicy();
        $this->assertTrue($policy->isSameOriginPost($this->request('GET', ['Origin' => 'https://zly.example'])), 'GET se nekontroluje');
        $this->assertTrue($policy->isSameOriginPost($this->request('POST', ['Sec-Fetch-Site' => 'same-origin'])));
        $this->assertFalse($policy->isSameOriginPost($this->request('POST', ['Sec-Fetch-Site' => 'cross-site'])));
        $this->assertTrue($policy->isSameOriginPost($this->request('POST', ['Origin' => 'http://web.test'])));
        $this->assertFalse($policy->isSameOriginPost($this->request('POST', ['Origin' => 'https://zly.example'])));
        $this->assertFalse($policy->isSameOriginPost($this->request('POST', ['Referer' => 'https://zly.example/stranka'])));
        $this->assertTrue($policy->isSameOriginPost($this->request('POST')), 'bez hlaviček (curl) povoleno');
    }

    public function testPaths(): void {
        $policy = new BuildAccessPolicy();
        $this->assertSame('/web/build', $policy->buildBasePath('/web/build/migrations/migrate'));
        $this->assertSame('/build', $policy->buildBasePath('/build'));
        $this->assertTrue($policy->isLoginPath('/web/build/login'));
        $this->assertFalse($policy->isLoginPath('/build/migrations/status'));
        $this->assertTrue($policy->isLogoutPath('/build/logout'));
    }

    public function testRootLocalConfigurationFormats(): void {
        $new = RootLocalConfiguration::normalize([
            'roleGrantor' => ['enabled' => true, 'passwordHash' => 'a'],
            'buildOperator' => ['enabled' => true, 'passwordHash' => 'b'],
        ]);
        $this->assertSame('a', $new['roleGrantor']['passwordHash']);
        $this->assertSame('b', $new['buildOperator']['passwordHash']);
        $old = RootLocalConfiguration::normalize(['enabled' => true, 'loginName' => 'global_role_grantor', 'passwordHash' => 'a']);
        $this->assertSame('a', $old['roleGrantor']['passwordHash'], 'starší formát A9 = roleGrantor');
        $this->assertNull($old['buildOperator']);
        $this->assertSame(['roleGrantor' => null, 'buildOperator' => null], RootLocalConfiguration::normalize(null));
        $this->assertNull(RootLocalConfiguration::section('/neexistuje/ConfigurationRoot.local.php', 'buildOperator'));
    }
}
