<?php

namespace Application\TestRecord;

/**
 * T3: cesta požadavku do záznamu testu bez tajných údajů – bez query stringu, segmenty s tokeny nahrazené `:token`
 * (přihlašovací odkaz, potvrzení registrace, nastavení hesla, kartička stanoviště, promítání losování s klíčem,
 * správa rezervace odkazem). Kód vstupenky (scan) a odkazy F1 nejsou tajné (rozhodnutí 16. 11. 2026) a zůstávají.
 */
final class TestRecordPath {

    private const SECRET = '~(^|/)(auth/v1/(?:confirm|loginlink|setpassword)|auth/v1/staff/card|events/v1/lottery/display|events/v1/reservation/manage)/[^/?#]+~';

    public static function mask(string $pathOrUrl): string {
        $path = (string) (parse_url($pathOrUrl, PHP_URL_PATH) ?? '');
        return (string) preg_replace(self::SECRET, '$1$2/:token', $path);
    }
}
