<?php

namespace Mail\TestMode;

/**
 * Rozdělí zachycené zprávy do schránek podle původních příjemců (To, CC, BCC).
 * Zpráva je v úložišti jednou; ve schránce každého příjemce má vlastní stav přečtení.
 */
final class MailMailboxes {

    public function __construct(private readonly MailCaptureStore $store) {
    }

    /** @return list<MailMailbox> podle adresy, zprávy bez příjemce poslední */
    public function all(): array {
        $addresses = [];
        $messages = [];
        foreach ($this->store->list() as $meta) {
            $readKeys = $this->store->readMailboxKeys((string) ($meta['id'] ?? ''));
            foreach (self::recipients($meta) as $address) {
                $key = MailMailbox::keyFor($address);
                $addresses[$key] = $address;
                $messages[$key][] = $meta + ['read' => in_array($key, $readKeys, true)];
            }
        }
        $mailboxes = [];
        foreach ($addresses as $key => $address) {
            $mailboxes[] = new MailMailbox((string) $key, $address, $messages[$key]);
        }
        usort($mailboxes, static fn(MailMailbox $a, MailMailbox $b): int
            => [$a->address === null, (string) $a->address] <=> [$b->address === null, (string) $b->address]);
        return $mailboxes;
    }

    public function get(string $key): ?MailMailbox {
        foreach ($this->all() as $mailbox) {
            if ($mailbox->key === $key) {
                return $mailbox;
            }
        }
        return null;
    }

    /** @return bool false = zpráva v této schránce není */
    public function setRead(string $key, string $id, bool $read): bool {
        if ($this->get($key)?->message($id) === null) {
            return false;
        }
        return $this->store->setRead($id, $key, $read);
    }

    /**
     * @param array<string, mixed> $meta
     * @return non-empty-list<string|null> adresy bez opakování; [null] = zpráva bez příjemce
     */
    public static function recipients(array $meta): array {
        $addresses = [];
        foreach (['to', 'cc', 'bcc'] as $list) {
            foreach ((array) ($meta[$list] ?? []) as $pair) {
                $address = MailMailbox::normalize((string) (is_array($pair) ? ($pair[0] ?? '') : ''));
                if ($address !== '' && !in_array($address, $addresses, true)) {
                    $addresses[] = $address;
                }
            }
        }
        return $addresses === [] ? [null] : $addresses;
    }
}
