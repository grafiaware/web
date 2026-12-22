<?php
namespace Access\User;

/**
 * A11 (#107): iniciály a barva kolečka v panelu přihlášeného uživatele („Můj účet“).
 *
 * Iniciály: první písmeno každého slova zobrazovaného jména (osobní jméno, bez něj přihlašovací jméno);
 * slova = části oddělené mezerou a podtržítkem; nejvýš 3 písmena, velká. Barva: podle přihlašovacího jména
 * z pevné palety barev Fomantic – stejný uživatel má vždy stejnou barvu, změna osobního jména ji nemění.
 */
final class UserInitials {

    public const MAX_LETTERS = 3;

    /** Barvy Fomantic UI (ui circular label <barva>). */
    public const COLORS = ['red', 'orange', 'olive', 'green', 'teal', 'blue', 'violet', 'purple', 'pink', 'brown'];

    /** Iniciály ze jména; prázdný řetězec = jméno bez písmen (šablona ukáže ikonu user). */
    public static function initials(?string $name): string {
        $words = preg_split('/[\s_]+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = '';
        foreach ($words as $word) {
            if (mb_strlen($letters) >= self::MAX_LETTERS) {
                break;
            }
            $letters .= mb_substr($word, 0, 1);
        }
        return mb_strtoupper($letters);
    }

    /** Barva kolečka podle přihlašovacího jména (stálá). */
    public static function color(?string $loginName): string {
        $key = (string) $loginName;
        if ($key === '') {
            return 'grey';
        }
        return self::COLORS[crc32($key) % count(self::COLORS)];
    }
}
