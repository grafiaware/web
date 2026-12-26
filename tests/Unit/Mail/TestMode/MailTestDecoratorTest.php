<?php
declare(strict_types=1);

namespace Test\Unit\Mail\TestMode;

use Mail\TestMode\MailCaptureStore;
use Mail\TestMode\MailTestConfig;
use Mail\TestMode\MailTestDecorator;
use Mail\TestMode\MailTestException;
use Pes\Mail\Assembly;
use Pes\Mail\Assembly\Content;
use Pes\Mail\Assembly\Party;
use Pes\Mail\Assembly\StringAttachment;
use PHPUnit\Framework\TestCase;
use Test\Integration\Mail\Support\MailSpy;

final class MailTestDecoratorTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/mail-capture-test-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->dir);
    }

    public function testCaptureStoresMessageAndDoesNotCallInnerSend(): void
    {
        $spy = new MailSpy();
        $store = new MailCaptureStore($this->dir);
        $decorator = new MailTestDecorator($spy, $this->config(['enabled' => true, 'mode' => 'capture']), $store);

        $party = (new Party())
            ->setFrom('info@najdisi.cz', 'info')
            ->addTo('jan@firma.cz', 'Jan')
            ->addCc('cc@firma.cz', 'Kopie')
            ->addBcc('bcc@firma.cz', 'Skryta')
            ->addReplyTo('odpoved@firma.cz', 'Odpoved');
        $content = (new Content())
            ->setSubject('Registrace')
            ->setHtml('<p>Tělo s tokenem</p>')
            ->setAttachments([
                (new StringAttachment())->setStringAttachment('PDFDATA')->setAltText('zivotopis.pdf'),
            ]);
        $assembly = (new Assembly())->setParty($party)->setContent($content);

        $this->assertTrue($decorator->mail($assembly));
        $this->assertSame([], $spy->sent);

        $list = $store->list();
        $this->assertCount(1, $list);
        $meta = $list[0];
        $this->assertSame('jan@firma.cz', $meta['to'][0][0]);
        $this->assertSame('cc@firma.cz', $meta['cc'][0][0]);
        $this->assertSame('bcc@firma.cz', $meta['bcc'][0][0]);
        $this->assertSame('odpoved@firma.cz', $meta['replyTo'][0][0]);
        $this->assertSame('Registrace', $meta['subject']);
        $this->assertSame('<p>Tělo s tokenem</p>', $store->html($meta['id']));
        $attachment = $store->attachment($meta['id'], 0);
        $this->assertNotNull($attachment);
        $this->assertSame('zivotopis.pdf', $attachment['name']);
        $this->assertSame('PDFDATA', $attachment['bytes']);
        $this->assertSame(['jan@firma.cz', 'Jan'], $party->getToArray()[0]);
    }

    public function testCaptureSaveFailureFailsTheSend(): void
    {
        $spy = new MailSpy();
        file_put_contents($this->dir, 'not-a-directory');
        $store = new MailCaptureStore($this->dir);
        $decorator = new MailTestDecorator($spy, $this->config(['enabled' => true, 'mode' => 'capture']), $store);

        $this->expectException(MailTestException::class);
        try {
            $decorator->mail($this->sampleAssembly());
        } finally {
            $this->assertSame([], $spy->sent);
        }
    }

    public function testRewriteCSetsFixedToClearsCopiesAndDoesNotMutateOriginalParty(): void
    {
        $spy = new MailSpy();
        $store = new MailCaptureStore($this->dir);
        $decorator = new MailTestDecorator($spy, $this->config([
            'enabled' => true,
            'mode' => 'rewrite-c',
            'fixedTo' => 'webtest@digikurzy.cz',
        ]), $store);

        $assembly = $this->sampleAssembly();
        $originalParty = $assembly->getParty();
        $this->assertTrue($decorator->mail($assembly));
        $this->assertCount(1, $spy->sent);

        $sent = $spy->sent[0];
        $this->assertNotSame($originalParty, $sent->getParty());
        $this->assertSame(['webtest@digikurzy.cz'], array_column($sent->getParty()->getToArray(), 0));
        $this->assertSame([], $sent->getParty()->getCcArray());
        $this->assertSame([], $sent->getParty()->getBccArray());
        $this->assertSame(['webtest@digikurzy.cz'], array_column($sent->getParty()->getReplyToArray(), 0));
        $this->assertSame('jan@firma.cz', $originalParty->getToArray()[0][0]);
        $this->assertSame('cc@firma.cz', $originalParty->getCcArray()[0][0]);
        $this->assertSame('bcc@firma.cz', $originalParty->getBccArray()[0][0]);
        $this->assertSame('odpoved@firma.cz', $originalParty->getReplyToArray()[0][0]);
        $this->assertStringContainsString('[TEST pro jan@firma.cz]', $sent->getContent()->getSubjectRaw());
        $this->assertStringContainsString('zpráva nešla příjemci z databáze', $sent->getContent()->getHtml());
        $this->assertStringContainsString('jan@firma.cz', $sent->getContent()->getHtml());
        $this->assertSame([], $store->list());
    }

    public function testRewriteBMapsEveryAddress(): void
    {
        $spy = new MailSpy();
        $store = new MailCaptureStore($this->dir);
        $decorator = new MailTestDecorator($spy, $this->config([
            'enabled' => true,
            'mode' => 'rewrite-b',
            'rewriteDomain' => 'digikurzy.cz',
        ]), $store);

        $this->assertTrue($decorator->mail($this->sampleAssembly()));
        $sent = $spy->sent[0]->getParty();
        $this->assertSame(['jan.at.firma.cz@digikurzy.cz'], array_column($sent->getToArray(), 0));
        $this->assertSame(['cc.at.firma.cz@digikurzy.cz'], array_column($sent->getCcArray(), 0));
        $this->assertSame(['bcc.at.firma.cz@digikurzy.cz'], array_column($sent->getBccArray(), 0));
        $this->assertSame(['odpoved.at.firma.cz@digikurzy.cz'], array_column($sent->getReplyToArray(), 0));
    }

    public function testAllowlistRejectsRewrittenCcBccAndReplyTo(): void
    {
        $spy = new MailSpy();
        $store = new MailCaptureStore($this->dir);
        $decorator = new MailTestDecorator($spy, $this->config([
            'enabled' => true,
            'mode' => 'rewrite-b',
            'rewriteDomain' => 'digikurzy.cz',
            'allowlist' => ['only-this@digikurzy.cz'],
        ]), $store);

        try {
            $decorator->mail($this->sampleAssembly());
            $this->fail('Allowlist měl odeslání odmítnout.');
        } catch (MailTestException $e) {
            $this->assertStringContainsString('Allowlist', $e->getMessage());
        }
        $this->assertSame([], $spy->sent);
        $list = $store->list();
        $this->assertCount(1, $list);
        $this->assertSame('refused', $list[0]['status']);
        $this->assertSame('cc@firma.cz', $list[0]['cc'][0][0]);
        $this->assertSame('bcc@firma.cz', $list[0]['bcc'][0][0]);
        $this->assertSame('odpoved@firma.cz', $list[0]['replyTo'][0][0]);
    }

    public function testAllowlistRejectsReplyToWhenToWouldPass(): void
    {
        $spy = new MailSpy();
        $store = new MailCaptureStore($this->dir);
        $config = MailTestConfig::fromArray([
            'enabled' => true,
            'mode' => 'rewrite-c',
            'fixedTo' => 'webtest@digikurzy.cz',
            'replyTo' => 'rewrite',
            'allowlist' => [],
        ]);
        $decorator = new MailTestDecorator($spy, $config, $store);

        $assembly = $this->sampleAssembly();
        $rewriter = new \Mail\TestMode\MailAddressRewriter($config);
        $rewritten = $rewriter->rewrite($assembly);
        $party = $rewritten['assembly']->getParty();
        $this->assertSame(['webtest@digikurzy.cz'], array_column($party->getToArray(), 0));

        $blocked = MailTestConfig::fromArray([
            'enabled' => true,
            'mode' => 'rewrite-c',
            'fixedTo' => 'jina@digikurzy.cz',
        ]);
        $rejected = (new \Mail\TestMode\MailAllowlist($blocked))->rejectedAddresses($party);
        $this->assertContains('webtest@digikurzy.cz', $rejected);

        $partyWithReply = (new Party())
            ->setFrom('info@najdisi.cz', 'info')
            ->addTo('webtest@digikurzy.cz', 'test')
            ->addCc('cc-mimo@firma.cz', 'cc')
            ->addBcc('bcc-mimo@firma.cz', 'bcc')
            ->addReplyTo('reply-mimo@firma.cz', 'reply');
        $allow = new \Mail\TestMode\MailAllowlist($config);
        $rejectedLists = $allow->rejectedAddresses($partyWithReply);
        $this->assertContains('cc-mimo@firma.cz', $rejectedLists);
        $this->assertContains('bcc-mimo@firma.cz', $rejectedLists);
        $this->assertContains('reply-mimo@firma.cz', $rejectedLists);
        $this->assertNotContains('webtest@digikurzy.cz', $rejectedLists);
    }

    public function testFlagOffPassesAssemblyUnchangedAndSkipsAllowlist(): void
    {
        $spy = new MailSpy();
        $store = new MailCaptureStore($this->dir);
        $decorator = new MailTestDecorator($spy, MailTestConfig::disabled(), $store);
        $assembly = $this->sampleAssembly();

        $this->assertTrue($decorator->mail($assembly));
        $this->assertCount(1, $spy->sent);
        $this->assertSame($assembly, $spy->sent[0]);
        $this->assertSame('jan@firma.cz', $spy->sent[0]->getParty()->getToArray()[0][0]);
        $this->assertSame('cc@firma.cz', $spy->sent[0]->getParty()->getCcArray()[0][0]);
        $this->assertSame([], $store->list());
    }

    public function testStoreRejectsPathFromUrl(): void
    {
        $store = new MailCaptureStore($this->dir);
        $this->assertNull($store->get('../etc/passwd'));
        $this->assertNull($store->html('aabb'));
        $this->assertFalse($store->isSafeId('..%2f'));
        $this->assertSame('tajne.pdf', MailCaptureStore::sanitizeFilename('../../tajne.pdf/'));
        $this->assertSame('tajne.pdf', MailCaptureStore::sanitizeFilename('tajne.pdf'));
        $this->assertSame('priloha', MailCaptureStore::sanitizeFilename('..'));
    }

    /** @param array<string, mixed> $raw */
    private function config(array $raw): MailTestConfig
    {
        $raw['captureDirectory'] = $this->dir;
        return MailTestConfig::fromArray($raw);
    }

    private function sampleAssembly(): Assembly
    {
        $party = (new Party())
            ->setFrom('info@najdisi.cz', 'info')
            ->addTo('jan@firma.cz', 'Jan')
            ->addCc('cc@firma.cz', 'Kopie')
            ->addBcc('bcc@firma.cz', 'Skryta')
            ->addReplyTo('odpoved@firma.cz', 'Odpoved');
        $content = (new Content())
            ->setSubject('Předmět')
            ->setHtml('<p>HTML</p>');
        return (new Assembly())->setParty($party)->setContent($content);
    }

    private function removeDir(string $dir): void
    {
        if (is_file($dir)) {
            @unlink($dir);
            return;
        }
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $path = $dir . '/' . $name;
            if (is_dir($path)) {
                $this->removeDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
