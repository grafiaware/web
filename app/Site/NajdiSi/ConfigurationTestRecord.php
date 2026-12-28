<?php

namespace Site\NajdiSi;

/**
 * T3 (docs/vp/zadani/T3.md): scénáře simulace veletrhu pro záznam průchodu testu – číslo kroku a krátký název
 * do výběru v tlačítku „Záznam testu“, oblast pro celkový pohled. Texty kroků (cíl, nápovědy, kontrola) jsou
 * ve scénářích docs/vp/testy/simulace/ – číslování kroků musí souhlasit.
 *
 * U kroku volitelně:
 * - 'limit' – sekundy, nad které je krok „dlouhý“ (návrh hodnocení B); výchozí TestRecordReport::DEFAULT_LIMIT (300),
 * - 'paths' – části adres očekávané cesty; stránka (GET) mimo ně = „mimo cestu“ (návrh B). Jen u kroků, které běží
 *   na stránkách s vlastní adresou (skener, obsluha, losování, vstupenka, administrace). Stránky webu z menu Red
 *   (nabídka pozic, program) a přihlášení přesměrovávají přes obecné adresy – tam se cesta nehlídá.
 */
class ConfigurationTestRecord {

    private const ADMIN = 'web/v1/administrace';
    private const PROFILE = 'web/v1/navstevnik';
    private const EXHIBITOR = 'web/v1/vystavovatel';
    private const STAFF = 'auth/v1/staff';
    private const SCANNER = 'events/v1/scanner';
    private const TICKET = 'events/v1/ticket';
    private const LOTTERY = 'events/v1/lottery';
    private const STAND = 'events/v1/stand';
    private const MAIL = 'authmail/schranky';

    public static function scenarios(): array {
        // [oblast, [[název, limit, cesty], …]] → 'Sx.n' => [title, area, limit?, paths?]
        $steps = function (string $code, array $groups): array {
            $ret = [];
            $n = 1;
            foreach ($groups as [$area, $items]) {
                foreach ($items as $item) {
                    [$title, $limit, $paths] = array_pad((array) $item, 3, null);
                    $step = ['title' => $title, 'area' => $area];
                    if ($limit !== null) {
                        $step['limit'] = (int) $limit;
                    }
                    if ($paths) {
                        $step['paths'] = (array) $paths;
                    }
                    $ret[$code . '.' . $n++] = $step;
                }
            }
            return $ret;
        };
        $staffScan = [self::STAFF, self::SCANNER];
        return [
            'S0' => ['title' => 'Organizátor připraví veletrh', 'steps' => $steps('S0', [
                ['administrace', [['Najít administraci veletrhu', 120],
                    ['Firmy v ročníku a jejich zástupci', 300]]],
                ['obsluha', [['Stanoviště a osoby obsluhy', 600, [self::ADMIN, 'auth/v1/admin/staff']],
                    ['Kartičky stanovišť (více na A4)', 300, [self::ADMIN, 'auth/v1/admin/staff']]]],
                ['losování', [['Losování, kola a ceny', 1200, [self::ADMIN, self::LOTTERY]],
                    ['Papírové lístky ankety', 600, [self::ADMIN, self::LOTTERY]]]],
                ['program', [['Program v den simulace', 300]]],
                ['losování', [['Promítání losování', 300, [self::ADMIN, self::LOTTERY]]]],
                ['registrace', [['QR na registraci na monitoru', 180, ['auth/v1/qrimage']]]],
            ])],
            'S1' => ['title' => 'Návštěvník před veletrhem', 'steps' => $steps('S1', [
                ['registrace', [['Registrace z plakátu (QR)', 600], ['Zůstat přihlášen', 180],
                    ['Souhlas se zpracováním údajů', 180]]],
                ['profil', [['Vyplnit profil', 600, [self::PROFILE]]]],
                ['dokumenty', [['Nahrát životopis a další dokument', 600, [self::PROFILE]],
                    ['Životopis přikládat k zájmu a na stánku', 180, [self::PROFILE]]]],
                ['zájem', [['Zájem o pozici', 600], ['Potvrzení zájmu v e-mailu', 180, [self::MAIL]],
                    ['Doplnit dokument k zájmu', 300, [self::PROFILE]]]],
                ['program', [['Přednáška a Můj harmonogram', 420]]],
                ['losování', [['Zapojit se do losování', 300, [self::PROFILE]]]],
                ['vstupenka', [['Vstupenka i bez internetu', 300, [self::PROFILE, self::TICKET]]]],
            ])],
            'S2' => ['title' => 'Zástupce firmy před veletrhem', 'steps' => $steps('S2', [
                ['firma', [['Najít profil vystavovatele', 180], ['Převzít údaje z minulého ročníku', 300, [self::EXHIBITOR]],
                    ['Upravit údaje firmy', 900, [self::EXHIBITOR]],
                    ['Pozice: převzít a založit, zveřejnit i firmu', 900, [self::EXHIBITOR]],
                    ['Jak firmu vidí návštěvník', 300]]],
                ['zájem', [['Zájemci o pozici a jejich dokumenty', 420], ['Poslat si zájem e-mailem', 240]]],
                ['stánek', [['Kde se skenuje na stánku', 180, [self::EXHIBITOR, self::SCANNER]]]],
            ])],
            'S3' => ['title' => 'Obsluha vchodu a infostánku', 'steps' => $steps('S3', [
                ['obsluha', [['Přihlášení kartičkou Vchod', 120, $staffScan], ['Vybrat své jméno', 90, $staffScan],
                    ['Otevřít skener a kameru', 90, $staffScan]]],
                ['vstupenka', [['Sken vstupenky příchozího', 60, $staffScan],
                    ['Registrovaný bez telefonu: vyhledat', 180, $staffScan],
                    ['Opakovaný příchod: los prodloužen', 60, $staffScan],
                    ['Útržek papírového lístku', 120, $staffScan]]],
                ['obsluha', [['Infostánek: přihlášení PINem', 240, $staffScan]]],
                ['losování', [['Infostánek: platí los?', 90, $staffScan]]],
            ])],
            'S4' => ['title' => 'Návštěvník na veletrhu (s S5)', 'steps' => $steps('S4', [
                ['vstupenka', [['Vstupenka u vchodu (i bez internetu)', 180, [self::TICKET, self::PROFILE]]]],
                ['stánek', [['Sken u stánku', 60, [self::TICKET, self::PROFILE]],
                    ['Los za stánek', 180, [self::PROFILE, 'events/v1/visitor/stands']],
                    ['Navštívené stánky a pozice', 180, [self::PROFILE, 'events/v1/visitor/stands']]]],
                ['losování', [['Ověřit los na infostánku', 120, [self::TICKET, self::PROFILE]],
                    ['Vyhrál(a) jsem?', 180, [self::PROFILE]], ['Vyzvednout výhru', 120, [self::TICKET, self::PROFILE]]]],
                ['zájem', [['Po veletrhu: zájem o jinou pozici', 300, [self::PROFILE, 'events/v1/visitor/stands']]]],
            ])],
            'S5' => ['title' => 'Zástupce firmy na stánku (s S4)', 'steps' => $steps('S5', [
                ['stánek', [['Přihlášení na celý den', 240], ['Otevřít skener stánku', 120, [self::EXHIBITOR, self::SCANNER]],
                    ['Karta kontaktu: hodnocení, pozice, poznámka', 240, [self::SCANNER, self::STAND]],
                    ['Útržek papírového lístku', 120, [self::SCANNER, self::STAND]],
                    ['Kontakt s životopisem e-mailem', 180, [self::STAND, self::MAIL]],
                    ['Kontakty ze stánku, upravit poznámku', 240, [self::EXHIBITOR, self::STAND]],
                    ['Seznam kontaktů (CSV) e-mailem', 240, [self::STAND, self::MAIL]],
                    ['Kdo projevil zájem o pozici', 180, [self::EXHIBITOR, self::STAND]]]],
            ])],
            'S6' => ['title' => 'Jedno kolo losování (3 role)', 'steps' => $steps('S6', [
                ['losování', [['Moderátor: kartička a dnešní kolo', 180, [self::STAFF, self::LOTTERY]],
                    ['Promítání na projektoru', 240], ['Vylosovat a ohlásit výherce', 90, [self::LOTTERY]],
                    ['Náhradník za nepřítomného', 90, [self::LOTTERY]],
                    ['Výherce: přihlášení odkazem a vstupenka', 600],
                    ['Výdej výhry skenem', 180, $staffScan],
                    ['Výherce lístek: vyvolat číslo', 180, [self::LOTTERY]],
                    ['Výdej výhry na útržek', 180, $staffScan],
                    ['Historie vylosovaných', 120, [self::LOTTERY, self::SCANNER]],
                    ['Všechna kola, další kolo', 120, [self::LOTTERY]]]],
            ])],
            'S7' => ['title' => 'Organizátor během a po veletrhu', 'steps' => $steps('S7', [
                ['administrace', [['Přehled skenů', 240, [self::ADMIN, 'events/v1/admin/scans']],
                    ['Kontakty ze stánků všech firem', 240, [self::ADMIN, 'events/v1/admin/stand-contacts', self::STAND]],
                    ['Nevyzvednuté výhry (CSV)', 300, [self::ADMIN, self::LOTTERY]],
                    ['Souhlasy: platné a čekající na smazání', 180, [self::ADMIN, 'auth/v1/admin/consents']],
                    ['Odkazy a zdroje registrací', 300, [self::ADMIN, 'events/v1/promo']]]],
                ['obsluha', [['Zneplatnit kartičku stanoviště', 240, [self::ADMIN, 'auth/v1/admin/staff', 'auth/v1/staff']]]],
            ])],
            'S8' => ['title' => 'Návštěvník bez mobilu (útržek)', 'steps' => $steps('S8', [
                ['obsluha', [['Vchod: anketní lístek, sken útržku', 180, $staffScan], ['Vchod: číslo lístku ručně', 120, $staffScan]]],
                ['stánek', [['Stánek: sken útržku, karta lístku', 180, [self::SCANNER, self::STAND]]]],
                ['obsluha', [['Infostánek: hraje můj lístek?', 180, $staffScan]]],
                ['obsluha', [['Výdej: útržek bez výhry', 180, $staffScan],
                    ['Výdej: útržek už převzaté výhry (po S6)', 180, $staffScan]]],
            ])],
        ];
    }
}
