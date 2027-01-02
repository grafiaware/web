<?php
declare(strict_types=1);

namespace Test\Unit\Firewall;

use Access\Enum\RoleEnum;
use Firewall\Middleware\OperatorAccess\OperatorAccessPolicy;
use Firewall\Middleware\OperatorAccess\OperatorArea;
use Build\Service\Access\GlobalBuildOperator;
use Configuration\RootLocalConfiguration;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;

/**
 * ADR 003: přístup k oblastem operátora (/build, /authmail) – účet z konfigurace, režim B1/B2, Basic auth, původ POST,
 * cesty oblasti, akce zakázané na produkci, formát konfigurace.
 */
final class OperatorAccessTest extends TestCase {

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

    private const MODIFIED = 1_800_000_000;

    private function config(array $override = []): array {
        return $override + ['enabled' => true, 'loginName' => 'global_build_operator',
            'passwordHash' => password_hash('heslo-pro-build-123', PASSWORD_DEFAULT),
            'valid' => '02:00', GlobalBuildOperator::FILE_MODIFIED => self::MODIFIED];
    }

    public function testOperatorFromConfiguration(): void {
        $hash = password_hash('heslo-pro-build-123', PASSWORD_DEFAULT);
        $operator = new GlobalBuildOperator($this->config(['passwordHash' => $hash]), self::MODIFIED + 60);
        $this->assertTrue($operator->verify('Global_Build_Operator', 'heslo-pro-build-123'));
        $this->assertFalse($operator->verify('global_build_operator', 'spatne'));
        $this->assertFalse($operator->verify('jiny', 'heslo-pro-build-123'));
        $this->assertFalse((new GlobalBuildOperator($this->config(['enabled' => false]), self::MODIFIED))->verify('global_build_operator', 'heslo-pro-build-123'));
        $this->assertFalse((new GlobalBuildOperator($this->config(['passwordHash' => '']), self::MODIFIED))->isActive());
        $this->assertFalse((new GlobalBuildOperator(null))->isActive());
        $this->assertSame(RoleEnum::BUILD_OPERATOR, $operator->loginAggregate()->getCredentials()->getRoleFk());
    }

    /** 'valid' => 'hh:mm' od poslední změny souboru. */
    public function testValidity(): void {
        $this->assertTrue((new GlobalBuildOperator($this->config(), self::MODIFIED + 7200))->isActive(), 'přesně 2 h – ještě platí');
        $expired = new GlobalBuildOperator($this->config(), self::MODIFIED + 7201);
        $this->assertFalse($expired->isActive());
        $this->assertTrue($expired->isConfigured());
        $this->assertTrue($expired->isExpired());
        $this->assertFalse($expired->verify('global_build_operator', 'heslo-pro-build-123'));
        $this->assertSame(self::MODIFIED + 5400, (new GlobalBuildOperator($this->config(['valid' => '1:30'])))->validUntil());
        $this->assertFalse((new GlobalBuildOperator($this->config(['valid' => null]), self::MODIFIED))->isActive(), 'bez valid se nepřihlásí');
        $this->assertFalse((new GlobalBuildOperator($this->config([GlobalBuildOperator::FILE_MODIFIED => null]), self::MODIFIED))->isActive());
        $this->assertNull(GlobalBuildOperator::parseValid('2h'));
        $this->assertNull(GlobalBuildOperator::parseValid('00:00'));
        $this->assertNull(GlobalBuildOperator::parseValid('01:75'));
        $this->assertSame(600, GlobalBuildOperator::parseValid('00:10'));
    }

    public function testLoadConfigFileAddsModifiedTime(): void {
        $file = tempnam(sys_get_temp_dir(), 'root') . '.php';
        file_put_contents($file, "<?php return ['buildOperator' => ['enabled' => true, 'valid' => '01:00']];");
        touch($file, self::MODIFIED);
        $section = GlobalBuildOperator::loadConfigFile($file);
        unlink($file);
        $this->assertSame(self::MODIFIED, $section[GlobalBuildOperator::FILE_MODIFIED]);
    }

    public function testModeAndSessionRoles(): void {
        $policy = new OperatorAccessPolicy(OperatorArea::build());
        $this->assertSame(OperatorAccessPolicy::MODE_BASIC, $policy->mode(true, false), 'produkce vždy Basic');
        $this->assertSame(OperatorAccessPolicy::MODE_BASIC, $policy->mode(false, true), 'HTTPS = Basic');
        $this->assertSame(OperatorAccessPolicy::MODE_FORM, $policy->mode(false, false), 'WAMP bez HTTPS = formulář');
        $this->assertTrue($policy->isAllowedSessionRole(RoleEnum::BUILD_OPERATOR));
        $this->assertFalse($policy->isAllowedSessionRole('global_build_operator'), 'jen jedna role build_operator');
        $this->assertFalse($policy->isAllowedSessionRole(RoleEnum::SUPERVISOR), 'supervisor už ne');
        $this->assertFalse($policy->isAllowedSessionRole(null));
        $this->assertTrue($policy->isHttps($this->request('GET', [], [], 'https')));
        $this->assertTrue($policy->isHttps($this->request('GET', [], ['HTTPS' => 'on'])));
        $this->assertFalse($policy->isHttps($this->request('GET', [], ['HTTPS' => 'off'])));
    }

    public function testBasicCredentials(): void {
        $policy = new OperatorAccessPolicy(OperatorArea::build());
        $this->assertSame(['op', 'p:w'], $policy->basicCredentials($this->request('GET', [], ['PHP_AUTH_USER' => 'op', 'PHP_AUTH_PW' => 'p:w'])));
        $this->assertSame(['op', 'p:w'], $policy->basicCredentials($this->request('GET', ['Authorization' => 'Basic ' . base64_encode('op:p:w')])));
        $this->assertSame(['op', 'x'], $policy->basicCredentials($this->request('GET', [], ['REDIRECT_HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('op:x')])));
        $this->assertNull($policy->basicCredentials($this->request('GET', ['Authorization' => 'Bearer abc'])));
        $this->assertNull($policy->basicCredentials($this->request()));
    }

    public function testSameOriginPost(): void {
        $policy = new OperatorAccessPolicy(OperatorArea::build());
        $this->assertTrue($policy->isSameOriginPost($this->request('GET', ['Origin' => 'https://zly.example'])), 'GET se nekontroluje');
        $this->assertTrue($policy->isSameOriginPost($this->request('POST', ['Sec-Fetch-Site' => 'same-origin'])));
        $this->assertFalse($policy->isSameOriginPost($this->request('POST', ['Sec-Fetch-Site' => 'cross-site'])));
        $this->assertTrue($policy->isSameOriginPost($this->request('POST', ['Origin' => 'http://web.test'])));
        $this->assertFalse($policy->isSameOriginPost($this->request('POST', ['Origin' => 'https://zly.example'])));
        $this->assertFalse($policy->isSameOriginPost($this->request('POST', ['Referer' => 'https://zly.example/stranka'])));
        $this->assertTrue($policy->isSameOriginPost($this->request('POST')), 'bez hlaviček (curl) povoleno');
    }

    public function testPaths(): void {
        $policy = new OperatorAccessPolicy(OperatorArea::build());
        $this->assertSame('/web/build', $policy->basePath('/web/build/migrations/migrate'));
        $this->assertSame('/build', $policy->basePath('/build'));
        $this->assertTrue($policy->isLoginPath('/web/build/login'));
        $this->assertFalse($policy->isLoginPath('/build/migrations/status'));
        $this->assertTrue($policy->isLogoutPath('/build/logout'));
        $this->assertFalse($policy->isLogoutPath('/authmail/logout'), 'logout jiné oblasti');

        $mail = new OperatorAccessPolicy(OperatorArea::authMail());
        $this->assertSame('/web/authmail', $mail->basePath('/web/authmail/v1/testmail'));
        $this->assertSame('/authmail', $mail->basePath('/authmail'));
        $this->assertTrue($mail->isLoginPath('/authmail/login'));
        $this->assertTrue($mail->isLogoutPath('/web/authmail/logout/'));
        $this->assertTrue($mail->isAllowedSessionRole(RoleEnum::BUILD_OPERATOR));
        $this->assertFalse($mail->isAllowedSessionRole(RoleEnum::SUPERVISOR));
    }

    public function testForbiddenOnProduction(): void {
        $policy = new OperatorAccessPolicy(OperatorArea::build());
        // Celý blok „Panel“ (až po „Migrace databází“): listconfig, create/drop DB a users, droptables, convert, make, import
        foreach (['listconfig', 'createdb', 'dropdb', 'createusers', 'dropusers', 'droptables',
                'import', 'make', 'convert'] as $action) {
            $this->assertTrue($policy->isForbiddenOnProduction('/web/build/' . $action), $action);
            $this->assertTrue($policy->isForbiddenOnProduction('/build/' . $action . '/'), $action);
        }
        foreach (['/build', '/build/migrations/status', '/build/migrations/migrate', '/build/migrations/baseline',
                '/build/login', '/build/makeover', '/build/import/x'] as $path) {
            $this->assertFalse($policy->isForbiddenOnProduction($path), $path);
        }
        $mail = new OperatorAccessPolicy(OperatorArea::authMail());
        $this->assertFalse($mail->isForbiddenOnProduction('/authmail/v1/testmail'));
        $this->assertFalse($mail->isForbiddenOnProduction('/authmail/make'), 'jen akce /build');

        $send = new OperatorAccessPolicy(OperatorArea::sendMail());
        $this->assertSame('/sendmail', $send->basePath('/sendmail/v1/send/kampan'));
        $this->assertTrue($send->isAllowedSessionRole(RoleEnum::BUILD_OPERATOR));
        $this->assertFalse($send->isAllowedSessionRole(RoleEnum::SUPERVISOR), 'kampaně bez supervisora');
        $this->assertSame('Kampaně e-mailů', OperatorArea::sendMail()->title);
        $this->assertNotSame(OperatorArea::authMail()->title, OperatorArea::sendMail()->title);
    }

    public function testRootLocalConfigurationFormats(): void {
        $new = RootLocalConfiguration::normalize([
            'roleGrantor' => ['enabled' => true, 'passwordHash' => 'a'],
            'buildOperator' => ['enabled' => true, 'passwordHash' => 'b'],
        ]);
        $this->assertSame('a', $new['roleGrantor']['passwordHash']);
        $this->assertSame('b', $new['buildOperator']['passwordHash']);
        $flat = RootLocalConfiguration::normalize(['enabled' => true, 'loginName' => 'global_role_grantor', 'passwordHash' => 'a']);
        $this->assertNull($flat['roleGrantor'], 'jen formát se sekcemi');
        $this->assertSame(['roleGrantor' => null, 'buildOperator' => null, 'authSync' => null, 'simulace' => null], RootLocalConfiguration::normalize(null));
        $this->assertNull(RootLocalConfiguration::section('/neexistuje/ConfigurationRoot.local.php', 'buildOperator'));
    }
}
