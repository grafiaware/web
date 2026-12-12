<?php
declare(strict_types=1);

namespace Test\Unit\Auth\Remember;

use Auth\Model\Dao\LoginTokenDao;
use Auth\Service\LoginTokenService;
use Auth\Service\Remember\RememberLoginService;
use PHPUnit\Framework\TestCase;

/**
 * A10 Zůstat přihlášen: role, platnost, cookie.
 */
final class RememberLoginServiceTest extends TestCase {

    private function service(?string $until, int $days = 30, ?LoginTokenService $tokens = null, ?LoginTokenDao $dao = null): RememberLoginService {
        $now = new \DateTimeImmutable('2027-01-20 10:00:00');
        return new RememberLoginService(
            $tokens ?? $this->createMock(LoginTokenService::class),
            $dao ?? $this->createMock(LoginTokenDao::class),
            'vp_remember', $days, $until, ['visitor', 'representative'], fn() => $now);
    }

    public function testRoles(): void {
        $s = $this->service(null);
        $this->assertTrue($s->allowsRole('visitor'));
        $this->assertTrue($s->allowsRole('representative'));
        $this->assertFalse($s->allowsRole('events_administrator'));
        $this->assertFalse($s->allowsRole('staff'));
        $this->assertFalse($s->allowsRole(null));
    }

    public function testExpiresCappedByUntil(): void {
        $this->assertSame('2027-01-28 23:59:59', $this->service('2027-01-28')->expiresAt()->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-23 10:00:00', $this->service('2027-01-28', 3)->expiresAt()->format('Y-m-d H:i:s'));
        $this->assertSame('2027-02-19 10:00:00', $this->service(null)->expiresAt()->format('Y-m-d H:i:s'));
        $this->assertNull($this->service('2027-01-19')->expiresAt());
    }

    public function testIssueOnlyForAllowedRole(): void {
        $tokens = $this->createMock(LoginTokenService::class);
        $tokens->expects($this->once())->method('issue')
            ->with('navstevnik', RememberLoginService::PURPOSE, $this->greaterThan(0))
            ->willReturn(str_repeat('a', 43));
        $s = $this->service('2027-01-28', 30, $tokens);
        $this->assertNull($s->issue('spravce', 'events_administrator'));
        $issued = $s->issue('navstevnik', 'visitor');
        $this->assertSame(str_repeat('a', 43), $issued[0]);
    }

    public function testCookieHeader(): void {
        $s = $this->service(null);
        $set = $s->setCookieHeader('tok', new \DateTimeImmutable('2027-01-21 10:00:00'), '/', true);
        $this->assertStringStartsWith('vp_remember=tok; Expires=', $set);
        $this->assertStringContainsString('Max-Age=86400', $set);
        $this->assertStringContainsString('; Path=/; Secure; HttpOnly; SameSite=Lax', $set);
        $clear = $s->setCookieHeader(null, null, '/web/', false);
        $this->assertStringContainsString('Max-Age=0', $clear);
        $this->assertStringContainsString('Path=/web/', $clear);
        $this->assertStringNotContainsString('Secure', $clear);
    }

    public function testRevokeIgnoresMalformedToken(): void {
        $dao = $this->createMock(LoginTokenDao::class);
        $dao->expects($this->never())->method('markUsed');
        $this->service(null, 30, null, $dao)->revoke('nesmysl');
    }
}
