<?php

namespace Auth\Service\Staff;

/**
 * B1 (#234): pravidla obsluhy bez DB (unit testy) – PIN, názvy, přihlašovací jméno účtu stanoviště, zpomalení po chybách.
 */
final class StaffRules {

    public const NAME_MAX = 100;

    /** PIN: přesně 4 číslice (Petr, 6. 12. 2026). */
    public static function isValidPin(string $pin): bool {
        return (bool) preg_match('/^\d{4}$/', $pin);
    }

    /** Název stanoviště nebo jméno obsluhy: 1–100 znaků po oříznutí mezer. */
    public static function normalizeName(string $name): ?string {
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        return ($name === '' || mb_strlen($name) > self::NAME_MAX) ? null : $name;
    }

    /**
     * Přihlašovací jméno účtu stanoviště: `st_` + název bez diakritiky (písmena, číslice, podtržítko) + náhodná přípona,
     * 5–50 znaků (vzor AccountService::LOGIN_NAME_PATTERN).
     */
    public static function stationLoginName(string $stationName, string $suffix): string {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $stationName);
        $slug = strtolower(preg_replace('/[^A-Za-z0-9]+/', '_', (string) $ascii));
        $slug = trim(substr($slug, 0, 30), '_');
        return 'st_' . ($slug !== '' ? $slug . '_' : '') . preg_replace('/[^a-z0-9]/', '', strtolower($suffix));
    }

    /**
     * Zpomalení po chybném PINu: prvních $free chyb bez čekání, pak $base s, každá další chyba dvojnásobek, nejvýš $max s.
     */
    public static function lockSeconds(int $failures, int $free = 5, int $base = 30, int $max = 900): int {
        if ($failures < $free) {
            return 0;
        }
        return (int) min($max, $base * (2 ** min(10, $failures - $free)));
    }
}
