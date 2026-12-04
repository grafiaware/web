<?php

namespace Events\Service\Company;

/**
 * I0 (#181): pravidla ročníků firem bez přístupu k DB (unit testy).
 *
 * Ročník = verze `company.version_fk`. Číselná verze (`2026`) je ročník veletrhu; `archive_<rok>` je dočasně starý
 * způsob archivu (do úklidu, issue „úklid archive_2025“) – patří ke stejnému roku. Ostatní verze (`test`) nejsou ročník.
 */
final class CompanyYearRules {

    /** Rok ročníku z verze, nebo null pro verzi, která není ročník (`test`). */
    public static function yearOf(string $version): ?int {
        if (preg_match('/^(?:archive_)?(\d{4})$/', $version, $m)) {
            return (int) $m[1];
        }
        return null;
    }

    public static function isYearVersion(string $version): bool {
        return self::yearOf($version) !== null;
    }

    /** IČ: odstraní mezery; prázdné = null. Kontrolu tvaru dělá normalizeRegistrationNumber(). */
    public static function normalizeRegistrationNumber(?string $value): ?string {
        $v = preg_replace('/\s+/u', '', (string) $value);
        return $v === '' ? null : $v;
    }

    /** IČ (IČO 8 číslic, zahraniční identifikátory): písmena, číslice, pomlčka, nejvýš 20 znaků. */
    public static function isValidRegistrationNumber(?string $value): bool {
        $v = self::normalizeRegistrationNumber($value);
        return $v !== null && (bool) preg_match('/^[A-Za-z0-9-]{1,20}$/', $v);
    }

    /**
     * Seřadí verze firmy od nejnovějšího ročníku; ve stejném roce dá přednost `archive_<rok>` (původní řádek
     * s celým stromem dat) před kopií `<rok>` bez pozic, sítí a zástupců. Verze, které nejsou ročník, vynechá.
     *
     * @param list<array{version_fk:string}> $rows
     * @return list<array{version_fk:string}>
     */
    public static function sortNewestFirst(array $rows): array {
        $rows = array_values(array_filter($rows, fn($r) => self::isYearVersion((string) $r['version_fk'])));
        usort($rows, function ($a, $b) {
            $ya = self::yearOf((string) $a['version_fk']);
            $yb = self::yearOf((string) $b['version_fk']);
            if ($ya !== $yb) {
                return $yb <=> $ya;
            }
            return (int) str_starts_with((string) $b['version_fk'], 'archive_') <=> (int) str_starts_with((string) $a['version_fk'], 'archive_');
        });
        return $rows;
    }
}
