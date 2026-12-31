<?php

namespace Site\NajdiSi;

/**
 * Přepínače funkcí site NajdiSi (Veletrh práce).
 *
 * Každá nová viditelná funkce VP má zde klíč s výchozí hodnotou false (balík Z8, docs/vp/README.md).
 * Klíč: 'vp.<kód balíku nebo funkce>', např. 'vp.losovani'. Zapíná se změnou na true při vydání.
 * Site bez této třídy má všechny funkce vypnuté (ConfigurationCache::features()).
 */
class ConfigurationFeatures {

    /**
     * @return array<string, bool>
     */
    public static function features(): array {
        return [
            'vp.registrace-emailem' => false,   // A1 – registrace e-mailem (heslo volitelné), přihlášení e-mailem nebo jménem
            'vp.prihlaseni-odkazem' => false,   // A2 – jednorázový přihlašovací odkaz e-mailem místo zapomenutého hesla
            'vp.zakladani-uctu' => false,       // A6 – zakládání účtů administrátorem (formulář v admin-credentials, heslo mailem)
            'vp.uklid-registraci' => false,     // A3 – úklid nepotvrzených registrací a výpis čekajících zástupců v administraci účtů
            'vp.osobni-jmeno' => false,         // A8 – osobní jméno uživatele (zadání při registraci, změna v okně odhlášení)
            'vp.sprava-roli' => false,          // A9 – správa účtů a rolí (role *_role_grantor, global_role_grantor, logy, zpomalené přihlašování)
            'vp.program' => false,              // G0 – program z DB (stránka programu, přihlášení na event, Můj harmonogram)
            'vp.rezervace' => false,            // R1 – rezervace míst na přednáškách pro školy (formulář, správa odkazem, administrace)
            'vp.odkazy' => false,               // F1 + F2 – trvalé odkazy /events/v1/r/<kód>, zdroj registrace, přehled, promo kit
            'vp.qr-plakaty' => false,           // F3 – QR z QRdirectoru (SVG), podklad plakátu PDF, QR v promo kitu (jen se zapnutým vp.odkazy)
            'vp.losovani' => false,             // D1, D1c – losování: zapojení s anketou, QR v profilu, skener, losování kol, papírové lístky
            'vp.firmy-rocniky' => false,        // I0 (#181) – převzetí údajů o firmě a pozic z minulých ročníků zástupcem, zveřejnění firmy
            'vp.prezentacni-nazev' => false,    // I0b (#247) – pole „Název pro prezentaci“ ve formuláři firmy (zobrazení platí vždy)
            'vp.obsluha' => false,              // B1 (#234) – obsluha veletrhu: stanoviště, kartičky, jména a PIN, administrace
            'vp.vstupenka' => false,            // B1 (#234) – Moje vstupenka, skener stanovišť, evidence skenů, útržek jako vstupenka
            'vp.zustat-prihlasen' => false,     // A10 – „Zůstat přihlášen“ (trvalý token v cookie) pro návštěvníky a zástupce firem
            'vp.souhlasy' => false,             // C1 – souhlas návštěvníka (krok 1 a 2), nové podmínky, odvolání a smazání; texty v ConfigurationConsent
            'vp.stanek' => false,               // B3 – karta kontaktu po skenu zástupcem, kontakty ze stánku, navštívené stánky, losy do hry stánků jen s vp.hra-stanku (D2)
            'vp.hra-stanku' => false,           // D2 – hra stánků: losy do hry za návštěvy stánků a vlastní kola losování (s vp.losovani a vp.stanek)
            'vp.qr-monitor' => false,           // B1 doplněk – auth/v1/qrimage/:qr: QR na registraci přes celou obrazovku (monitor), cíl a texty z konfigurace
            'vp.zajem-email' => false,          // #173 – e-mail zástupcům firmy a potvrzení návštěvníkovi při odeslání zájmu o pozici
            'vp.administrace' => false,         // #170 (ADR 004) – administrace mimo menu Red: rozcestník events/v1/administrace, katalog v ConfigurationAdmin
            'vp.profily' => false,              // #170 (ADR 004) – profil návštěvníka a vystavovatele mimo menu Red: web/v1/navstevnik, web/v1/vystavovatel, tlačítka v panelu přihlášeného
            'vp.panel-uzivatele' => false,      // A11 (#107) – panel „Můj účet“: kolečko s iniciálami, editační akce v panelu místo tlačítek v bloku přihlášení
            'vp.zaznam-testu' => false,         // T3 – záznam průchodu testu (simulace veletrhu): events/v1/zaznam-testu, tlačítko „Záznam testu“; jen testovací doména, nikdy produkce
            'vp.menu-zavrit-po-vyberu' => false, // M1 (#378) – mobilní menu (hamburger) se zavře po výběru položky bez potomků
        ];
    }
}
