<?php
declare(strict_types=1);

namespace Test\Unit\Auth\AuthMail;

use Auth\Middleware\AuthMail\Controler\AuthMailControler;
use Mail\TestMode\MailCaptureStore;
use Mail\TestMode\MailMailbox;
use Mail\TestMode\MailMailboxes;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Status\Model\Entity\FlashInterface;
use Status\Model\Entity\PresentationInterface;
use Status\Model\Repository\StatusFlashRepo;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Model\Repository\StatusSecurityRepo;
use Test\Unit\Build\Controler\Support\BuildControlerTestTrait;

/** Schránky zachycených zpráv na /authmail/schranky: počty nepřečtených a checkbox „zpráva přečtena“. */
final class AuthMailControlerMailboxTest extends TestCase
{
    use BuildControlerTestTrait;

    private string $dir;
    private MailCaptureStore $store;
    private string $id;
    private string $jan;
    private string $eva;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/authmail-mailbox-test-' . bin2hex(random_bytes(4));
        $this->store = new MailCaptureStore($this->dir);
        $this->id = $this->store->save([
            'to' => [['jan@firma.cz', 'Jan']],
            'cc' => [['eva@firma.cz', 'Eva']],
            'subject' => 'Registrace <b>',
            'html' => '<p>Tělo</p>',
        ]);
        $this->jan = MailMailbox::keyFor('jan@firma.cz');
        $this->eva = MailMailbox::keyFor('eva@firma.cz');
    }

    protected function tearDown(): void
    {
        $this->store->deleteAll();
        foreach (['.htaccess', 'index.html'] as $file) {
            @unlink($this->dir . '/' . $file);
        }
        @rmdir($this->dir);
    }

    public function testHubListsMailboxesWithUnreadCounts(): void
    {
        $this->store->setRead($this->id, $this->eva, true);

        $html = $this->responseBody($this->controler()->mailboxes($this->buildRequest()));

        $this->assertStringContainsString(
            '<td><a href="authmail/schranky/' . $this->eva . '">eva@firma.cz</a></td><td>0</td><td>1</td>',
            $html
        );
        $this->assertStringContainsString(
            '<a href="authmail/schranky/' . $this->jan . '">jan@firma.cz</a></strong></td><td><strong>1</strong></td><td>1</td>',
            $html
        );
    }

    public function testOpeningMessageLeavesItUnread(): void
    {
        $html = $this->responseBody($this->controler()->mailboxMessage($this->buildRequest(), $this->jan, $this->id));

        $this->assertStringContainsString('Registrace &lt;b&gt;', $html);
        $this->assertStringContainsString('zpráva přečtena</label>', $html);
        $this->assertDoesNotMatchRegularExpression('/name="precteno"[^>]* checked/', $html);
        $this->assertSame(1, $this->unread($this->jan));
    }

    public function testCheckboxStoresAndClearsReadState(): void
    {
        $response = $this->controler()->mailboxRead(
            $this->buildRequest(['precteno' => '1', 'zpet' => 'seznam']), $this->jan, $this->id
        );
        $this->assertRedirect('authmail/schranky/' . $this->jan, $response);
        $this->assertSame(0, $this->unread($this->jan));
        $this->assertSame(1, $this->unread($this->eva));
        $html = $this->responseBody($this->controler()->mailbox($this->buildRequest(), $this->jan));
        $this->assertMatchesRegularExpression('/name="precteno"[^>]* checked/', $html);

        $response = $this->controler()->mailboxRead($this->buildRequest(['zpet' => 'zprava']), $this->jan, $this->id);
        $this->assertRedirect('authmail/schranky/' . $this->jan . '/' . $this->id, $response);
        $this->assertSame(1, $this->unread($this->jan));
    }

    public function testUnknownMailboxAndMessage(): void
    {
        $foreign = MailMailbox::keyFor('nikdo@firma.cz');

        $this->assertSame(404, $this->controler()->mailbox($this->buildRequest(), $foreign)->getStatusCode());
        $this->assertSame(404, $this->controler()->mailboxMessage($this->buildRequest(), $foreign, $this->id)->getStatusCode());
        $this->assertRedirect(
            'authmail/schranky',
            $this->controler()->mailboxRead($this->buildRequest(['precteno' => '1']), $foreign, $this->id)
        );
        $this->assertSame([], $this->store->readMailboxKeys($this->id));
    }

    public function testDeleteReturnsToMailboxOnlyWhileItHasMessages(): void
    {
        $second = $this->store->save(['to' => [['jan@firma.cz', '']], 'subject' => 'Druhá', 'html' => '']);

        $this->assertRedirect(
            'authmail/schranky/' . $this->jan,
            $this->controler()->mailboxDelete($this->buildRequest(['schranka' => $this->jan]), $this->id)
        );
        $this->assertRedirect(
            'authmail/schranky',
            $this->controler()->mailboxDelete($this->buildRequest(['schranka' => $this->jan]), $second)
        );
    }

    private function assertRedirect(string $expected, ResponseInterface $response): void
    {
        $this->assertSame(303, $response->getStatusCode());
        $this->assertSame($expected, $response->getHeaderLine('Location'));
    }

    private function unread(string $key): ?int
    {
        return (new MailMailboxes($this->store))->get($key)?->unreadCount();
    }

    private function controler(): AuthMailControler
    {
        $presentation = $this->createStub(PresentationInterface::class);
        $presentation->method('getLanguageCode')->willReturn('cs');
        $presentationRepo = $this->createStub(StatusPresentationRepo::class);
        $presentationRepo->method('getClone')->willReturn($presentation);
        $flashRepo = $this->createStub(StatusFlashRepo::class);
        $flashRepo->method('get')->willReturn($this->createStub(FlashInterface::class));

        $controler = new class($this->createStub(StatusSecurityRepo::class), $flashRepo, $presentationRepo) extends AuthMailControler {
            public MailCaptureStore $testStore;

            protected function store(): MailCaptureStore
            {
                return $this->testStore;
            }
        };
        $controler->testStore = $this->store;
        return $controler;
    }
}
