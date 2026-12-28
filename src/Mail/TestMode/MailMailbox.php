<?php

namespace Mail\TestMode;

/**
 * Schránka jednoho příjemce zachycených zpráv. Adresa null = zprávy, které žádného příjemce nemají.
 */
final class MailMailbox {

    public const NO_RECIPIENT_KEY = 'bez-prijemce';
    public const NO_RECIPIENT_LABEL = 'Zprávy bez příjemce';

    /**
     * @param list<array<string, mixed>> $messages metadata zpráv, nejnovější první, s klíčem 'read' (bool) pro tuto schránku
     */
    public function __construct(
        public readonly string $key,
        public readonly ?string $address,
        public readonly array $messages,
    ) {
    }

    /** Klíč do URL a do stavu přečtení. Otisk, aby adresa nebyla v URL ani v access logu a prošla routerem. */
    public static function keyFor(?string $address): string {
        return $address === null ? self::NO_RECIPIENT_KEY : substr(hash('sha256', self::normalize($address)), 0, 32);
    }

    public static function normalize(string $address): string {
        return mb_strtolower(trim($address), 'UTF-8');
    }

    public function label(): string {
        return $this->address ?? self::NO_RECIPIENT_LABEL;
    }

    public function count(): int {
        return count($this->messages);
    }

    public function unreadCount(): int {
        return count(array_filter($this->messages, static fn(array $message): bool => !$message['read']));
    }

    /** @return array<string, mixed>|null */
    public function message(string $id): ?array {
        foreach ($this->messages as $message) {
            if (($message['id'] ?? null) === $id) {
                return $message;
            }
        }
        return null;
    }
}
