<?php
declare(strict_types=1);

namespace Test\Unit\Access;

use Access\AuthSync\AuthSyncKey;
use PHPUnit\Framework\TestCase;

/** Z1b (#249): sdílené tajemství pro volání auth z events. */
final class AuthSyncKeyTest extends TestCase {

    public function testConfiguredSecretMustMatch(): void {
        $k = new AuthSyncKey(' tajne ');
        $this->assertSame('tajne', $k->secret());
        $this->assertTrue($k->accepts('tajne', false));
        $this->assertTrue($k->accepts('tajne', true));
        $this->assertFalse($k->accepts('jine', false));
        $this->assertFalse($k->accepts(null, false));
        $this->assertFalse($k->accepts('', true));
    }

    public function testWithoutSecretOnlyOutsideRequiredProduction(): void {
        $dev = AuthSyncKey::fromConfig(['secret' => '', 'requiredOnProduction' => true]);
        $this->assertFalse($dev->isConfigured());
        $this->assertTrue($dev->accepts(null, false), 'vývoj / Docker bez tajemství projde');
        $this->assertFalse($dev->accepts(null, true), 'produkce NajdiSi bez tajemství odmítne');
        $other = AuthSyncKey::fromConfig(null);
        $this->assertTrue($other->accepts(null, true), 'site bez požadavku na tajemství beze změny');
    }

    public function testLoadSecretFromMissingFile(): void {
        $this->assertNull(AuthSyncKey::loadSecret('/neexistuje/ConfigurationRoot.local.php'));
    }
}
