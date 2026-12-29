<?php
declare(strict_types=1);

namespace Test\Unit\Mail\TestMode;

use Mail\TestMode\MailTesterAccount;
use PHPUnit\Framework\TestCase;

final class MailTesterAccountTest extends TestCase
{
    public function testInactiveWhenTestModeOffEvenWithHash(): void
    {
        $hash = password_hash('heslo-testera-123', PASSWORD_DEFAULT);
        $account = MailTesterAccount::fromArray([
            'enabled' => false,
            'testerLoginName' => 'mail_tester',
            'testerPasswordHash' => $hash,
        ]);
        $this->assertFalse($account->isActive());
        $this->assertFalse($account->verify('mail_tester', 'heslo-testera-123'));
    }

    public function testActiveOnlyWithEnabledFlagAndHash(): void
    {
        $hash = password_hash('heslo-testera-123', PASSWORD_DEFAULT);
        $account = MailTesterAccount::fromArray([
            'enabled' => true,
            'testerLoginName' => 'mail_tester',
            'testerPasswordHash' => $hash,
        ]);
        $this->assertTrue($account->isActive());
        $this->assertTrue($account->verify('Mail_Tester', 'heslo-testera-123'));
        $this->assertFalse($account->verify('mail_tester', 'spatne'));
        $this->assertFalse($account->verify('jiny', 'heslo-testera-123'));
    }

    public function testEmptyHashKeepsAccountOff(): void
    {
        $account = MailTesterAccount::fromArray([
            'enabled' => true,
            'testerLoginName' => 'mail_tester',
            'testerPasswordHash' => '',
        ]);
        $this->assertFalse($account->isActive());
    }

    public function testMissingFileIsInactive(): void
    {
        $account = MailTesterAccount::fromLocalFile(sys_get_temp_dir() . '/missing-mail-tester-' . bin2hex(random_bytes(4)) . '.php');
        $this->assertFalse($account->isActive());
    }

    public function testRealmDiffersFromOperatorMailRealm(): void
    {
        $this->assertSame('Schránky testovací pošty', MailTesterAccount::BASIC_REALM);
        $this->assertNotSame('E-maily', MailTesterAccount::BASIC_REALM);
        $this->assertNotSame('Build panel', MailTesterAccount::BASIC_REALM);
    }
}
