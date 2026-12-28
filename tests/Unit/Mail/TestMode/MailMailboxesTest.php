<?php
declare(strict_types=1);

namespace Test\Unit\Mail\TestMode;

use Mail\TestMode\MailCaptureStore;
use Mail\TestMode\MailMailbox;
use Mail\TestMode\MailMailboxes;
use PHPUnit\Framework\TestCase;

final class MailMailboxesTest extends TestCase
{
    private string $dir;
    private MailCaptureStore $store;
    private MailMailboxes $mailboxes;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/mail-mailboxes-test-' . bin2hex(random_bytes(4));
        $this->store = new MailCaptureStore($this->dir);
        $this->mailboxes = new MailMailboxes($this->store);
    }

    protected function tearDown(): void
    {
        $this->store->deleteAll();
        foreach (['.htaccess', 'index.html'] as $file) {
            @unlink($this->dir . '/' . $file);
        }
        @rmdir($this->dir);
    }

    public function testEmptyStoreHasNoMailboxes(): void
    {
        $this->assertSame([], $this->mailboxes->all());
        $this->assertNull($this->mailboxes->get(MailMailbox::NO_RECIPIENT_KEY));
    }

    public function testMessageIsInMailboxOfEveryToCcBccRecipient(): void
    {
        $id = $this->save(['jan@firma.cz', 'eva@firma.cz'], ['cc@firma.cz'], ['bcc@firma.cz']);
        $other = $this->save(['eva@firma.cz']);

        $this->assertSame(
            ['bcc@firma.cz', 'cc@firma.cz', 'eva@firma.cz', 'jan@firma.cz'],
            array_map(static fn(MailMailbox $m): string => $m->label(), $this->mailboxes->all())
        );
        foreach (['jan@firma.cz', 'cc@firma.cz', 'bcc@firma.cz'] as $address) {
            $this->assertSame([$id], $this->ids($address));
        }
        $this->assertEqualsCanonicalizing([$id, $other], $this->ids('eva@firma.cz'));
    }

    public function testAddressIsOneMailboxRegardlessOfCaseAndRepetition(): void
    {
        $this->save(['Jan@Firma.cz'], [' jan@firma.cz ']);

        $all = $this->mailboxes->all();
        $this->assertCount(1, $all);
        $this->assertSame('jan@firma.cz', $all[0]->address);
        $this->assertSame(1, $all[0]->count());
    }

    public function testMessageWithoutRecipientIsInLabeledMailboxListedLast(): void
    {
        $id = $this->save([]);
        $blank = $this->save(['  ']);
        $this->save(['zuzana@firma.cz']);

        $all = $this->mailboxes->all();
        $this->assertCount(2, $all);
        $this->assertSame('zuzana@firma.cz', $all[0]->address);
        $this->assertNull($all[1]->address);
        $this->assertSame('Zprávy bez příjemce', $all[1]->label());
        $this->assertSame(MailMailbox::NO_RECIPIENT_KEY, $all[1]->key);
        $this->assertEqualsCanonicalizing([$id, $blank], array_column($all[1]->messages, 'id'));
    }

    public function testMailboxKeyPassesRouterAndDoesNotContainAddress(): void
    {
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', MailMailbox::keyFor('jan+test@firma.cz'));
        $this->assertNotSame(MailMailbox::keyFor(null), MailMailbox::keyFor(MailMailbox::NO_RECIPIENT_KEY));
    }

    public function testNewMessageIsUnreadAndDisplayingDoesNotChangeIt(): void
    {
        $id = $this->save(['jan@firma.cz']);

        $this->store->get($id);
        $this->store->html($id);
        $this->mailboxes->get(MailMailbox::keyFor('jan@firma.cz'))?->message($id);

        $this->assertSame(1, $this->unread('jan@firma.cz'));
        $this->assertFileDoesNotExist($this->dir . '/' . $id . '/read.json');
    }

    public function testReadStateIsStoredPerMailbox(): void
    {
        $id = $this->save(['jan@firma.cz'], ['cc@firma.cz']);
        $this->save(['jan@firma.cz']);
        $jan = MailMailbox::keyFor('jan@firma.cz');

        $this->assertTrue($this->mailboxes->setRead($jan, $id, true));
        $this->assertTrue($this->mailboxes->setRead($jan, $id, true), 'opakované označení nic nemění');

        $this->assertSame(1, $this->unread('jan@firma.cz'));
        $this->assertSame(1, $this->unread('cc@firma.cz'), 'schránka jiného příjemce zůstává nepřečtená');
        $this->assertSame([$jan], (new MailCaptureStore($this->dir))->readMailboxKeys($id), 'stav je v úložišti');

        $this->mailboxes->setRead(MailMailbox::keyFor('cc@firma.cz'), $id, true);
        $this->mailboxes->setRead($jan, $id, false);

        $this->assertSame(2, $this->unread('jan@firma.cz'));
        $this->assertSame(0, $this->unread('cc@firma.cz'));
    }

    public function testReadStateInMailboxWithoutRecipient(): void
    {
        $id = $this->save([]);

        $this->assertTrue($this->mailboxes->setRead(MailMailbox::NO_RECIPIENT_KEY, $id, true));
        $this->assertSame(0, $this->mailboxes->get(MailMailbox::NO_RECIPIENT_KEY)?->unreadCount());
    }

    public function testSetReadRefusesForeignMailboxAndUnknownMessage(): void
    {
        $id = $this->save(['jan@firma.cz']);
        $this->save(['eva@firma.cz']);

        $this->assertFalse($this->mailboxes->setRead(MailMailbox::keyFor('eva@firma.cz'), $id, true));
        $this->assertFalse($this->mailboxes->setRead(MailMailbox::keyFor('jan@firma.cz'), str_repeat('a', 32), true));
        $this->assertFalse($this->store->setRead('../' . $id, 'x', true));
        $this->assertSame([], $this->store->readMailboxKeys($id));
    }

    public function testDamagedReadStateMeansUnread(): void
    {
        $id = $this->save(['jan@firma.cz']);
        file_put_contents($this->dir . '/' . $id . '/read.json', '{poškozeno');

        $this->assertSame(1, $this->unread('jan@firma.cz'));
        $this->assertTrue($this->mailboxes->setRead(MailMailbox::keyFor('jan@firma.cz'), $id, true));
        $this->assertSame(0, $this->unread('jan@firma.cz'));
    }

    public function testDeleteRemovesMessageWithReadStateFromAllMailboxes(): void
    {
        $id = $this->save(['jan@firma.cz'], ['cc@firma.cz']);
        $this->mailboxes->setRead(MailMailbox::keyFor('jan@firma.cz'), $id, true);

        $this->assertTrue($this->store->delete($id));
        $this->assertSame([], $this->mailboxes->all());
        $this->assertDirectoryDoesNotExist($this->dir . '/' . $id);
    }

    /**
     * @param list<string> $to
     * @param list<string> $cc
     * @param list<string> $bcc
     */
    private function save(array $to, array $cc = [], array $bcc = []): string
    {
        $pairs = static fn(array $list): array => array_map(static fn(string $a): array => [$a, ''], $list);
        return $this->store->save([
            'to' => $pairs($to), 'cc' => $pairs($cc), 'bcc' => $pairs($bcc),
            'subject' => 'Předmět', 'html' => '<p>Tělo</p>',
        ]);
    }

    /** @return list<string> */
    private function ids(string $address): array
    {
        return array_column($this->mailboxes->get(MailMailbox::keyFor($address))?->messages ?? [], 'id');
    }

    private function unread(string $address): ?int
    {
        return $this->mailboxes->get(MailMailbox::keyFor($address))?->unreadCount();
    }
}
