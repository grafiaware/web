<?php
declare(strict_types=1);

namespace Test\Unit\Events\Lottery;

use Events\Service\Lottery\LotteryConfig;
use Events\Service\Lottery\LotteryMailer;
use Mail\MailSettings;
use Mail\MessageFactory\HtmlMessage;
use PHPUnit\Framework\TestCase;
use Test\Integration\Mail\Support\MailSpy;

/**
 * T1: LotteryMailer – odeslání e-mailu po zapojení (předmět, příjemce, QR příloha).
 */
final class LotteryMailerTest extends TestCase
{
    public function testSendJoinedUsesTemplateSenderAndAttachment(): void
    {
        $mail = new MailSpy();
        $mailer = new LotteryMailer(
            $mail,
            new HtmlMessage(),
            new MailSettings([]),
            LotteryConfig::fromArray([]),
        );

        $png = 'PNG-FAKE-BYTES';
        $mailer->sendJoined('jana@example.test', 'Jana <b>Test</b>', 'Veletrh 2027', $png, 'https://example.test/mycode');

        $this->assertCount(1, $mail->sent);
        $assembly = $mail->sent[0];
        $this->assertNotNull($assembly);
        $content = $assembly->getContent();
        $this->assertSame('Veletrh práce a vzdělávání - Zapojení do losování.', $content->getSubjectRaw());
        $html = $content->getHtml();
        $this->assertStringContainsString('Jana &lt;b&gt;Test&lt;/b&gt;', $html);
        $this->assertStringContainsString('Veletrh 2027', $html);
        $this->assertStringContainsString('data:image/png;base64,' . base64_encode($png), $html);
        $this->assertStringContainsString('https://example.test/mycode', $html);

        $attachments = iterator_to_array($content->getAttachments());
        $this->assertCount(1, $attachments);
        $party = $assembly->getParty();
        $this->assertSame('info@najdisi.cz', $party->getFromArray()[0]);
        $to = $party->getToArray();
        $this->assertSame('jana@example.test', $to[0][0]);
        $this->assertSame('Jana <b>Test</b>', $to[0][1]);
    }

    public function testJoinedMailSenderOverrideFromConfig(): void
    {
        $mail = new MailSpy();
        $mailer = new LotteryMailer(
            $mail,
            new HtmlMessage(),
            new MailSettings([
                'mail.from' => ['noreply' => ['noreply@example.test', 'Noreply']],
            ]),
            LotteryConfig::fromArray(['mail' => ['sender' => 'noreply']]),
        );
        $mailer->sendJoined('a@b.test', 'A', 'L', 'x', 'https://x.test');
        $this->assertSame('noreply@example.test', $mail->sent[0]->getParty()->getFromArray()[0]);
    }
}
