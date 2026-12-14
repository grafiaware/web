<?php
declare(strict_types=1);

namespace Test\Unit\Events\LoginSync;

use Events\Service\LoginSync\LoginSyncConfig;
use PHPUnit\Framework\TestCase;

/** Z1b (#249): kdo a jak často spouští úplnou synchronizaci účtů. */
final class LoginSyncConfigTest extends TestCase {

    public function testAdminRolesAndInterval(): void {
        $c = LoginSyncConfig::fromArray(['adminRoles' => ['events_administrator', ''], 'intervalSeconds' => 60, 'secret' => ' x ']);
        $this->assertSame(['events_administrator'], $c->adminRoles);
        $this->assertTrue($c->isAdminRole('events_administrator'));
        $this->assertFalse($c->isAdminRole('supervisor'));
        $this->assertFalse($c->isAdminRole(null));
        $this->assertSame('x', $c->secret);
        $this->assertTrue($c->isDue(null, 1000), 'v session ještě neproběhla');
        $this->assertFalse($c->isDue(950, 1000));
        $this->assertTrue($c->isDue(940, 1000));
    }

    public function testDefaults(): void {
        $c = LoginSyncConfig::fromArray([]);
        $this->assertSame([], $c->adminRoles, 'site bez konfigurace = bez automatické synchronizace');
        $this->assertNull($c->secret);
        $this->assertSame(60, $c->intervalSeconds);
        $this->assertSame(10, $c->timeoutSeconds);
        $this->assertSame(0, $c->validateIntervalSeconds, 'site bez konfigurace ověřuje jako dřív – každý požadavek');
        $this->assertTrue($c->isValidationDue(999, 1000));
        $this->assertNull($c->authBaseUrl);
        $this->assertNull($c->authHost);
    }

    public function testValidationIntervalAndAuthAddress(): void {
        $c = LoginSyncConfig::fromArray(['validateIntervalSeconds' => 60, 'timeoutSeconds' => 3,
            'authBaseUrl' => 'http://127.0.0.1', 'authHost' => ' revoluce.org ']);
        $this->assertTrue($c->isValidationDue(null, 1000), 'v session ještě neověřeno');
        $this->assertFalse($c->isValidationDue(950, 1000));
        $this->assertTrue($c->isValidationDue(940, 1000));
        $this->assertSame(3, $c->timeoutSeconds);
        $this->assertSame('http://127.0.0.1/', $c->authBaseUrl);
        $this->assertSame('revoluce.org', $c->authHost);
        $this->assertNull(LoginSyncConfig::fromArray(['authBaseUrl' => '  '])->authBaseUrl);
    }
}
