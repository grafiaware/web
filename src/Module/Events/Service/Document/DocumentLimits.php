<?php
namespace Events\Service\Document;

/**
 * H2c (#332): pravidla počtu dokumentů – celkový limit (upload.events.maxdocuments) a max_count typu.
 * Typ s max_count = 1 (životopis, dopis) se při dalším nahrání vymění, jiný překročený limit nahrání odmítne.
 */
final class DocumentLimits {

    public const ADD = 'add';
    public const REPLACE = 'replace';
    public const DENY = 'deny';

    /**
     * @param string[] $existingTypes typy už uložených dokumentů (jeden prvek = jeden dokument)
     * @return array{action: string, message: ?string}
     */
    public static function check(array $existingTypes, string $type, string $typeTitle, ?int $typeMax, int $total): array {
        $ofType = count(array_filter($existingTypes, fn($t) => $t === $type));
        if ($typeMax !== null && $ofType >= $typeMax) {
            if ($typeMax === 1) {
                return ['action' => self::REPLACE, 'message' => null];
            }
            return ['action' => self::DENY, 'message' => "$typeTitle: nejvýše $typeMax " . self::files($typeMax) . '.'];
        }
        if (count($existingTypes) >= $total) {
            return ['action' => self::DENY, 'message' => "Nejvýše $total " . self::files($total) . ' celkem. Nejdříve některý smažte.'];
        }
        return ['action' => self::ADD, 'message' => null];
    }

    /** Lze přidat další dokument (nabídnout „Přidat dokument“)? */
    public static function canAddMore(int $count, int $total): bool {
        return $count < $total;
    }

    /**
     * Typy, které profil nabízí: místo pro nahrání vždy (offer_always), výběr v „Přidat dokument“ (selectable).
     *
     * @param array<string, array<string, mixed>> $types code => řádek document_type
     * @return array{always: string[], selectable: string[]}
     */
    public static function offeredTypes(array $types): array {
        $always = $selectable = [];
        foreach ($types as $code => $row) {
            if ((int) ($row['offer_always'] ?? 0) === 1) {
                $always[] = (string) $code;
            } elseif ((int) ($row['selectable'] ?? 0) === 1) {
                $selectable[] = (string) $code;
            }
        }
        return ['always' => $always, 'selectable' => $selectable];
    }

    private static function files(int $n): string {
        return $n === 1 ? 'soubor' : ($n >= 2 && $n <= 4 ? 'soubory' : 'souborů');
    }
}
