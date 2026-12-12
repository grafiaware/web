<?php
declare(strict_types=1);

namespace Test\Unit\Access;

use Access\Consent\ConsentConfig;
use Access\Consent\ConsentState;
use Application\Feature\FeatureFlags;
use PHPUnit\Framework\TestCase;
use Status\Model\Entity\SecurityInterface;

/** C1 (#263): konfigurace textů souhlasů a pravidlo „bez souhlasu nic do profilu“. */
final class ConsentConfigTest extends TestCase {

    public function testTextsAndVersions(): void {
        $c = new ConsentConfig(['revokeDays' => 7, 'existingDataDeadline' => '2027-02-28 23:59:59', 'purposes' => [
            ConsentConfig::VISITOR_DATA => ['version' => 'v1', 'provisional' => true, 'text' => 'A'],
            ConsentConfig::REVOKE => ['version' => 'v1', 'text' => 'Smazání za {days} dní', 'provisional' => false],
        ]]);
        $this->assertTrue($c->isConfigured());
        $this->assertSame('v1', $c->version(ConsentConfig::VISITOR_DATA));
        $this->assertSame('Smazání za 7 dní', $c->text(ConsentConfig::REVOKE, 'text', ['days' => $c->revokeDays()]));
        $this->assertTrue($c->isProvisional(ConsentConfig::VISITOR_DATA));
        $this->assertFalse($c->isProvisional(ConsentConfig::REVOKE));
        $this->assertSame('2027-02-28', $c->existingDataDeadline()->format('Y-m-d'));
        $this->assertFalse((new ConsentConfig([]))->isConfigured(), 'site bez C1');
    }

    private function security(?string $role, ?array $consent): SecurityInterface {
        $credentials = $this->createMock(\Auth\Model\Entity\CredentialsInterface::class);
        $credentials->method('getRoleFk')->willReturn($role);
        $login = $this->createMock(\Auth\Model\Entity\LoginAggregateFullInterface::class);
        $login->method('getCredentials')->willReturn($credentials);
        $security = $this->createMock(SecurityInterface::class);
        $security->method('getLoginAggregate')->willReturn($login);
        $security->method('getInfo')->willReturn($consent);
        return $security;
    }

    public function testMayUsePersonalData(): void {
        $on = new FeatureFlags(['vp.souhlasy' => true]);
        $off = new FeatureFlags(['vp.souhlasy' => false]);
        $without = ['granted' => false, 'version' => null, 'deletionDue' => null];
        $with = ['granted' => true, 'version' => 'v1', 'deletionDue' => null];
        $this->assertTrue(ConsentState::mayUsePersonalData($this->security('visitor', $without), $off), 'vypnutý přepínač');
        $this->assertFalse(ConsentState::mayUsePersonalData($this->security('visitor', $without), $on));
        $this->assertFalse(ConsentState::mayUsePersonalData($this->security('visitor', null), $on), 'stav nenačten = bez souhlasu');
        $this->assertTrue(ConsentState::mayUsePersonalData($this->security('visitor', $with), $on));
        $this->assertTrue(ConsentState::mayUsePersonalData($this->security('representative', $without), $on), 'zástupci bez souhlasu');
    }
}
