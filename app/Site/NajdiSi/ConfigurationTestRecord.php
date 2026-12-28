<?php

namespace Site\NajdiSi;

/**
 * T3 (docs/vp/zadani/T3.md): scénáře simulace veletrhu pro záznam průchodu testu – číslo kroku a krátký název
 * do výběru v tlačítku „Záznam testu“, oblast pro celkový pohled. Texty kroků (cíl, nápovědy, kontrola) jsou
 * ve scénářích docs/vp/testy/simulace/.
 *
 * Volitelně u kroku: 'paths' – části adres očekávané cesty (stránka mimo ně = „mimo cestu“, návrh hodnocení B),
 * 'limit' – sekundy, nad které je krok „dlouhý“ (výchozí TestRecordReport::DEFAULT_LIMIT). Doplní se s texty scénářů.
 */
class ConfigurationTestRecord {

    public static function scenarios(): array {
        $steps = function (string $code, array $groups): array {
            $ret = [];
            $n = 1;
            foreach ($groups as [$area, $titles]) {
                foreach ($titles as $t) {
                    $ret[$code . '.' . $n++] = ['title' => $t, 'area' => $area];
                }
            }
            return $ret;
        };
        return [
            'S0' => ['title' => 'Organizátor připraví veletrh', 'steps' => $steps('S0', [
                ['administrace', ['Najít administraci veletrhu', 'Firmy v ročníku a jejich zástupci']],
                ['obsluha', ['Stanoviště a osoby obsluhy', 'Kartičky stanovišť (více na A4)']],
                ['losování', ['Losování, kola a ceny', 'Papírové lístky ankety']],
                ['program', ['Program v den simulace']],
                ['losování', ['Promítání losování']],
                ['registrace', ['QR na registraci na monitoru']],
            ])],
            'S1' => ['title' => 'Návštěvník před veletrhem', 'steps' => $steps('S1', [
                ['registrace', ['Registrace z plakátu (QR)', 'Přihlášení „Zůstat přihlášen“', 'Souhlas se zpracováním údajů']],
                ['profil', ['Vyplnit profil']],
                ['dokumenty', ['Nahrát životopis a další dokument', 'Dokumenty k zájmu a pro firmu u stánku']],
                ['zájem', ['Zájem o pozici', 'Potvrzení zájmu v e-mailu', 'Doplnit dokument k zájmu']],
                ['program', ['Přednáška a Můj harmonogram']],
                ['losování', ['Zapojit se do losování']],
                ['vstupenka', ['Vstupenka i bez internetu']],
            ])],
            'S2' => ['title' => 'Zástupce firmy před veletrhem', 'steps' => $steps('S2', [
                ['firma', ['Najít profil vystavovatele', 'Převzít údaje z minulého ročníku', 'Upravit údaje firmy',
                    'Pozice: převzít / založit a zveřejnit', 'Jak firmu vidí návštěvník']],
                ['zájem', ['Zájemci o pozici', 'Poslat si zájem e-mailem']],
                ['stánek', ['Kde se skenuje na stánku']],
            ])],
            'S3' => ['title' => 'Obsluha vchodu a infostánku', 'steps' => $steps('S3', [
                ['obsluha', ['Přihlášení kartičkou Vchod', 'Vybrat své jméno', 'Stanoviště na plochu telefonu']],
                ['vstupenka', ['Sken vstupenky příchozího', 'Návštěvník bez telefonu: papírový lístek']],
                ['losování', ['Vydat / prodloužit los']],
                ['obsluha', ['Výměna obsluhy PINem']],
                ['losování', ['Infostánek: ověřit los skenem']],
            ])],
            'S4' => ['title' => 'Návštěvník na veletrhu (s S5)', 'steps' => $steps('S4', [
                ['vstupenka', ['Vstupenka u vchodu (i bez internetu)']],
                ['stánek', ['Sken u stánku a co firma vidí', 'Další stánky a los za stánky', 'Navštívené stánky v profilu']],
                ['losování', ['Ověřit los na infostánku', 'Sledovat losování', 'Vyzvednout výhru']],
                ['zájem', ['Po veletrhu: zájem o pozici navštívené firmy']],
            ])],
            'S5' => ['title' => 'Zástupce firmy na stánku (s S4)', 'steps' => $steps('S5', [
                ['stánek', ['Přihlášení na celý den', 'Otevřít skener stánku', 'Karta kontaktu: hodnocení, pozice, poznámka',
                    'Papírový útržek / bez souhlasu', 'Kontakt s životopisem e-mailem', 'Kontakty ze stánku, upravit poznámku',
                    'Stáhnout kontakty (CSV)', 'Kdo projevil zájem o pozici']],
            ])],
            'S6' => ['title' => 'Jedno kolo losování (3 role)', 'steps' => $steps('S6', [
                ['losování', ['Moderátor: kartička a dnešní kolo', 'Promítání na projektoru', 'Vylosovat a ohlásit výherce',
                    'Náhradník za nepřítomného', 'Výherce: přihlášení odkazem a vstupenka', 'Výdej výhry skenem',
                    'Výherce lístek: vyvolat číslo', 'Výdej výhry na útržek', 'Historie vylosovaných', 'Všechna kola, další kolo']],
            ])],
            'S7' => ['title' => 'Organizátor během a po veletrhu', 'steps' => $steps('S7', [
                ['administrace', ['Přehled skenů', 'Kontakty ze stánků všech firem', 'Výsledky losování a nevyzvednuté výhry',
                    'Souhlasy: smazat / poslat údaje', 'Odkazy a zdroje registrací']],
                ['obsluha', ['Zneplatnit kartičky stanovišť']],
            ])],
            'S8' => ['title' => 'Návštěvník bez mobilu (útržek)', 'steps' => $steps('S8', [
                ['obsluha', ['Vchod: anketní lístek, sken útržku', 'Vchod: číslo lístku ručně']],
                ['stánek', ['Stánek: sken útržku, karta lístku']],
                ['obsluha', ['Infostánek: hraje můj lístek?']],
                ['obsluha', ['Výdej: útržek bez výhry', 'Výdej: útržek už převzaté výhry (po S6)']],
            ])],
        ];
    }
}
