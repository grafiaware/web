<?php
declare(strict_types=1);

namespace Test\Unit\Firewall;

use Access\Enum\RoleEnum;
use Application\Api\Catalog\AuthMailRouteCatalog;
use Application\Api\Catalog\SendmailRouteCatalog;
use Build\Service\Access\GlobalBuildOperator;
use Firewall\Middleware\AuthMailAccess\AuthMailAccessPolicy;
use Firewall\Middleware\OperatorAccess\OperatorAccessPolicy;
use Firewall\Middleware\OperatorAccess\OperatorArea;
use Mail\TestMode\MailTesterAccount;
use PHPUnit\Framework\TestCase;

/**
 * Přístup ke kampaním /sendmail a ke schránkám /authmail:
 * operátor, tester Basic jen při zapnutém testovacím režimu, anonym odmítnut.
 */
final class AuthMailAccessPolicyTest extends TestCase
{
    private const MODIFIED = 1_800_000_000;

    public function testCampaignsLiveUnderSendmail(): void
    {
        $paths = [];
        foreach (SendmailRouteCatalog::definitions() as $definition) {
            $paths[] = $definition->httpMethod . ' ' . $definition->urlPattern;
        }
        $this->assertSame([
            'POST /sendmail/v1/validate/:campaign',
            'POST /sendmail/v1/campaign/:campaign',
            'POST /sendmail/v1/send/:campaign',
        ], $paths);

        foreach (AuthMailRouteCatalog::definitions() as $definition) {
            $this->assertStringNotContainsString('/sendmail/', $definition->urlPattern);
            $this->assertDoesNotMatchRegularExpression('#/authmail/v1/(validate|campaign|send)/#', $definition->urlPattern);
        }
    }

    public function testCampaignsDeniedWithoutOperatorAccess(): void
    {
        $policy = new OperatorAccessPolicy(OperatorArea::sendMail());
        $this->assertFalse($policy->isAllowedSessionRole(null), 'anonymní požadavek');
        $this->assertFalse($policy->isAllowedSessionRole(RoleEnum::SUPERVISOR));
        $this->assertFalse($policy->isAllowedSessionRole('visitor'));
        $this->assertTrue($policy->isAllowedSessionRole(RoleEnum::BUILD_OPERATOR));

        $tester = $this->tester(true);
        $authmail = new AuthMailAccessPolicy();
        $this->assertFalse(
            $authmail->testerBasic(['mail_tester', 'heslo-testera-123'], $tester, true)
            && $policy->isAllowedSessionRole(null),
            'tester Basic na kampaně nestačí'
        );
        $this->assertFalse($authmail->testerMay('POST', '/sendmail/v1/send/kampan'));
        $this->assertFalse($authmail->testerMay('POST', '/sendmail/v1/validate/kampan'));
        $this->assertFalse($authmail->testerMay('POST', '/sendmail/v1/campaign/kampan'));
    }

    public function testTesterBasicAllowedOnlyWhenTestModeOn(): void
    {
        $policy = new AuthMailAccessPolicy();
        $credentials = ['mail_tester', 'heslo-testera-123'];

        $this->assertTrue($policy->testerBasic($credentials, $this->tester(true), true));
        $this->assertFalse($policy->testerBasic($credentials, $this->tester(false), false), 'vypnutý režim');
        $this->assertFalse($policy->testerBasic($credentials, $this->tester(true), false), 'příznak vypnutý i při platném účtu');
        $this->assertFalse($policy->testerBasic(['mail_tester', 'spatne'], $this->tester(true), true));
        $this->assertFalse($policy->testerBasic(null, $this->tester(true), true), 'anonym bez Basic');
    }

    public function testTesterCannotDeleteOrSendTestMail(): void
    {
        $policy = new AuthMailAccessPolicy();
        $this->assertTrue($policy->testerMay('GET', '/authmail'));
        $this->assertTrue($policy->testerMay('GET', '/authmail/schranky'));
        $this->assertTrue($policy->testerMay('GET', '/web/authmail/schranky/abc'));
        $this->assertTrue($policy->testerMay('GET', '/authmail/schranky/abc/msgid'));
        $this->assertTrue($policy->testerMay('GET', '/authmail/schranka/msgid/html'));
        $this->assertTrue($policy->testerMay('GET', '/authmail/schranka/msgid/priloha/0'));
        $this->assertTrue($policy->testerMay('POST', '/authmail/v1/schranky/abc/msgid/precteno'));

        $this->assertFalse($policy->testerMay('POST', '/authmail/v1/schranka/msgid/smazat'));
        $this->assertFalse($policy->testerMay('POST', '/authmail/v1/schranka/smazat-vse'));
        $this->assertFalse($policy->testerMay('POST', '/authmail/v1/testmail'));
        $this->assertFalse($policy->testerMay('POST', '/authmail/logout'));
    }

    public function testOperatorAccessUnchangedWhenTestModeOff(): void
    {
        $policy = new AuthMailAccessPolicy();
        $operatorPolicy = new OperatorAccessPolicy(OperatorArea::authMail());
        $this->assertTrue($operatorPolicy->isAllowedSessionRole(RoleEnum::BUILD_OPERATOR));
        $this->assertFalse($operatorPolicy->isAllowedSessionRole(null));
        $this->assertFalse($operatorPolicy->isAllowedSessionRole(RoleEnum::SUPERVISOR));

        $operator = $this->operator();
        $this->assertTrue($policy->operatorBasic(['global_build_operator', 'heslo-pro-build-123'], $operator));
        $this->assertFalse($policy->operatorBasic(['mail_tester', 'heslo-testera-123'], $operator));
        $this->assertFalse($policy->testerBasic(['mail_tester', 'heslo-testera-123'], $this->tester(false), false));
        $this->assertSame(OperatorAccessPolicy::MODE_BASIC, $operatorPolicy->mode(true, false));
        $this->assertSame(OperatorAccessPolicy::MODE_FORM, $operatorPolicy->mode(false, false));
        $this->assertSame('E-maily', $policy->operatorRealm());
        $this->assertSame(MailTesterAccount::BASIC_REALM, $policy->testerRealm());
        $this->assertNotSame($policy->operatorRealm(), $policy->testerRealm());
    }

    public function testAnonymousRequestDenied(): void
    {
        $policy = new AuthMailAccessPolicy();
        $this->assertFalse($policy->isOperatorSessionRole(null));
        $this->assertFalse($policy->operatorBasic(null, $this->operator()));
        $this->assertFalse($policy->testerBasic(null, $this->tester(true), true));
        $this->assertFalse($policy->testerBasic(null, $this->tester(false), false));
    }

    private function tester(bool $enabled): MailTesterAccount
    {
        return MailTesterAccount::fromArray([
            'enabled' => $enabled,
            'testerLoginName' => 'mail_tester',
            'testerPasswordHash' => password_hash('heslo-testera-123', PASSWORD_DEFAULT),
        ]);
    }

    private function operator(): GlobalBuildOperator
    {
        return new GlobalBuildOperator([
            'enabled' => true,
            'loginName' => 'global_build_operator',
            'passwordHash' => password_hash('heslo-pro-build-123', PASSWORD_DEFAULT),
            'valid' => '02:00',
            GlobalBuildOperator::FILE_MODIFIED => self::MODIFIED,
        ], self::MODIFIED + 60);
    }
}
