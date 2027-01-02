<?php

/*
 * Click nbfs://nbhost/SystemFileSystem/Templates/Licenses/license-default.txt to change this license
 * Click nbfs://nbhost/SystemFileSystem/Templates/Scripting/PHPClass.php to edit this template
 */

namespace Site\NajdiSi;

use Pes\Database\Handler\DbTypeEnum;

/**
 * Description of ConfigurationEvents
 *
 * @author pes2704
 */
class ConfigurationEvents extends ConfigurationConstants {

    // local
    const EVENTS_TEMPLATES_COMMON = 'local/site/common/templates/events/';
    const EVENTS_TEMPLATES_SITE = 'local/site/'.self::WEB_SITE.'templates/events/';

    /**
     * D1 (#46): losování – platnost losu na místě, akce prodlužující platnost, stanoviště skeneru.
     * Popis: docs/vp/zadani/D1.md (Konfigurace). Funkci zapíná přepínač vp.losovani (ConfigurationFeatures).
     */
    public static function lottery() {
        // T4: na testovací doméně může sekce 'simulace' v ConfigurationRoot.local.php přepsat části (např. 'game')
        return \Configuration\SimulationOverride::applyFromFile(self::lotteryDefaults(), 'lottery', __DIR__ . '/ConfigurationRoot.local.php');
    }

    private static function lotteryDefaults(): array {
        return [
            'timezone' => 'Europe/Prague',      // časy kol a losů (DATETIME v DB) jsou v této zóně
            'oneWinAcrossLotteries' => false,
            'presence' => [
                'issueMinMinutes' => 30,   // los hraje nejdřív v kole za 30 min od vydání
                'issueRounds' => 2,        // a nejvýš ve 2 kolech
                // akce prodlužující platnost: klíč => minuty (platnost do času akce + minuty);
                // klíč, který tu není, platnost neprodlouží (akce se jen zaznamená)
                'refresh' => [
                    'vchod' => 60,         // opakovaný sken u vchodu při platném losu
                    'infostanek' => 60,
                    'rucne' => 60,         // ruční prodloužení obsluhou (vyhledání podle jména)
                    // 'stanek' => 60,     // sken u stánku (D2)
                ],
            ],
            'stations' => [               // stanoviště skeneru: klíč => [název, vydává los, akce prodloužení]
                'vchod' => ['label' => 'Vchod', 'issue' => true, 'refresh' => 'vchod'],
                'infostanek' => ['label' => 'Infostánek', 'issue' => false, 'refresh' => 'infostanek'],
            ],
            'scan' => ['maxOfflineMinutes' => 240],   // starší sken z fronty offline server odmítne
            'mail' => ['sender' => 'info'],           // odesílatel e-mailu po zapojení (MailSettings::party)
            'paper' => ['perPage' => 4],              // D1c: papírových lístků na stránku A4 při tisku (4 nebo 2)
            // D2 (#368): hra stánků (přepínač vp.hra-stanku, s vp.stanek) – za každých N různých navštívených stánků 1 los
            // do hry, nejvýše M; losuje se v kolech druhu „hra stánků“, ne v losování návštěvníků. 0 = vypnuto.
            // Dříve klíč 'standTickets' (LotteryConfig ho čte jako náhradní).
            'game' => ['standsPerTicket' => 3, 'maxTickets' => 3],
        ];
    }

    /**
     * R1 (#48): rezervace míst na přednáškách pro školy. Popis: docs/vp/zadani/R1.md (Konfigurace).
     * Funkci zapíná přepínač vp.rezervace (ConfigurationFeatures). Upozornění organizátorovi jdou na skupinu
     * příjemců 'reservation.notify' v ConfigurationWeb::mail() (mail.recipients).
     */
    public static function reservation() {
        return [
            'timezone' => 'Europe/Prague',
            'maxPerEmail' => 5,            // aktivních rezervací z jednoho e-mailu v nabídce
            'maxPupils' => 200,            // nejvýš žáků v jedné rezervaci
            'maxTeachers' => 20,
            'changeDaysBefore' => 2,       // výchozí uzávěrka změn při založení nabídky: 2 dny před akcí
            // NUTNO NAHRADIT po právní konzultaci (issue #140): texty souhlasů ve formuláři a odkaz na zásady (A4).
            // Dokud text obsahuje „Nutno nahradit“, formulář ho zobrazí s upozorněním; vp.rezervace na produkci nezapínat.
            'consentText' => '[Nutno nahradit] Souhlasím se zpracováním uvedených údajů za účelem rezervace a organizace '
                . 'přednášky na Veletrhu práce a vzdělávání.',
            'phoneConsentText' => '[Nutno nahradit] Souhlasím, aby mi organizátor v den akce krátce před začátkem přednášky '
                . 'zavolal a ověřil příchod skupiny. Telefon se použije jen k tomu a po skončení dne akce se smaže.',
            'policyUrl' => '',             // [Nutno nahradit] odkaz na zásady zpracování osobních údajů
            // kontakt na organizátora (po uzávěrce změn) – adresu doplní Petr
            'organizerContact' => PES_RUNNING_ON_PRODUCTION_HOST ? 'rezervace.skoly@mail' : 'rezervace@najdisi.test',
            // odesílatel 'rezervace' a příjemci 'reservation.notify' jsou v ConfigurationWeb::mail()
            'mail' => ['sender' => 'rezervace', 'notifyGroup' => 'reservation.notify'],
        ];
    }

    /**
     * B1 (#234): skener vstupenek a evidence skenů (docs/vp/zadani/B1.md). Přepínač vp.vstupenka.
     * 'liveFrom' = začátek veletrhu (Y-m-d H:i, čas Europe/Prague); skeny před ním jsou zkušební (zkoušky obsluhy),
     *   zkušební losování; po dni začátku je převzetí výhry „na pracovišti“. Null = vše ostré.
     * 'repeatSeconds' = opakovaný sken téhož návštěvníka na stejném stanovišti v této době se jen poznamená.
     * 'maxOfflineMinutes' = starší sken z fronty offline server odmítne.
     */
    public static function scan() {
        // T4: na testovací doméně může sekce 'simulace' v ConfigurationRoot.local.php přepsat části (např. 'liveFrom' => null)
        return \Configuration\SimulationOverride::applyFromFile(self::scanDefaults(), 'scan', __DIR__ . '/ConfigurationRoot.local.php');
    }

    private static function scanDefaults(): array {
        return [
            'liveFrom' => '2027-01-27 07:00',
            'repeatSeconds' => 120,
            'maxOfflineMinutes' => 240,
            // QR návštěvníka (mobil) i QR na útržku papírového lístku = vstupenka a současně los; útržek platí jen v den veletrhu
            'ticketTitle' => 'Vstupenka VPV 2027',
            'ticketText' => 'Tento útržek s QR kódem je vaší osobní vstupenkou a současně losem, který ukážete, pokud budete vylosován/a.',
            'ticketTextMobile' => 'Tento QR kód je vaší osobní vstupenkou a současně losem, který ukážete, pokud budete vylosován/a.',
        ];
    }

    /**
     * Z1b (#249, docs/vp/zadani/Z1b.md): synchronizace účtů auth → events.
     * 'adminRoles' = role přihlášeného uživatele, pro které middleware ValidateUser spustí úplnou synchronizaci
     * (všechny účty a jejich role z auth do events.login), nejvýš jednou za 'intervalSeconds'.
     * 'secret' = sdílené tajemství pro volání auth (ConfigurationRoot.local.php, sekce authSync).
     */
    public static function loginSync() {
        return [
            'adminRoles' => [\Access\Enum\RoleEnum::EVENTS_ADMINISTRATOR],
            'intervalSeconds' => 60,
            'secret' => \Access\AuthSync\AuthSyncKey::loadSecret(__DIR__ . '/ConfigurationRoot.local.php'),
            'timeoutSeconds' => 3,              // výpadek auth nesmí stránku zdržet
            'validateIntervalSeconds' => 60,    // ověření přihlášeného uživatele u auth nejvýš jednou za minutu (0 = každý požadavek)
            // adresa auth pro volání ze serveru: null = adresa příchozího požadavku (stejný web). Když hosting nepustí volání
            // sám na sebe, např. 'authBaseUrl' => 'http://127.0.0.1/', 'authHost' => 'revoluce.org' (podle diagnostiky);
            // až auth poběží na jiné doméně, její adresa.
            // Docker: WEB_AUTH_SYNC_BASE_URL=http://127.0.0.1/ (docker-compose.yml) – volání přímo na Apache v kontejneru,
            // adresa z požadavku (https přes Caddy, self-signed certifikát) z kontejneru nejde. Na serveru proměnná není.
            'authBaseUrl' => \Web\Service\PublicBaseUrl::envValue('WEB_AUTH_SYNC_BASE_URL') ?: null,
            'authHost' => null,
        ];
    }

    /**
     * I0 (#181): ročníky firem (verze company.version_fk). Popis: docs/vp/zadani/I0.md.
     * 'current' = aktuální ročník – nabídka pozic, výběr zastupované firmy, převzetí údajů a pozic z minulých ročníků.
     * Nový ročník začne změnou 'current' (verze musí být v tabulce company_version – migrace I0 přidala 2027);
     * předchozí ročník pak označit company_version.archive = 1 (stránky ročníku ukážou jen část údajů).
     */
    public static function companyYear() {
        return [
            'current' => '2026',
        ];
    }

    /**
     * F1 + F2 (#47): trvalé odkazy /events/v1/r/<kód>[/<kanál>] s měřením. Popis: docs/vp/zadani/F1.md.
     * Funkci zapíná přepínač vp.odkazy (ConfigurationFeatures). Kanály sociálních sítí a webu jsou v tabulce
     * events.network (sloupec channel) – tady jen kanály bez vazby na síť.
     * V textech ke kopírování: {url} adresa odkazu s kanálem, {name} název vlastníka odkazu (firma, škola…).
     */
    public static function promo() {
        return [
            'timezone' => 'Europe/Prague',
            'sourceCookieDays' => 30,          // trvalá cookie vp_zdroj – jen se souhlasem „analytika“ v cookie liště
            'companyLinkTarget' => 'home-register',   // výchozí cíl odkazu firmy (promo kit)
            'targets' => [                     // klíč => [popis, cesta v rámci webu, query]; 'page' = adresa zadaná u odkazu
                'home-register' => ['label' => 'Úvod s oknem registrace', 'path' => '', 'query' => 'modal=register0AXR2026'],   // parametr, který okno registrace otevře (initElements.js)
                'home' => ['label' => 'Úvod', 'path' => '', 'query' => ''],
                'page' => ['label' => 'Jiná stránka webu (vložte adresu)'],
            ],
            'channels' => [                    // kanály bez vazby na sociální síť: kód => [název, skupina]
                'plakat' => ['label' => 'Plakát', 'group' => 'print'],
                'letak' => ['label' => 'Leták', 'group' => 'print'],
                'billboard' => ['label' => 'Billboard', 'group' => 'print'],
                'tisk' => ['label' => 'Jiný tisk', 'group' => 'print'],
                'mail' => ['label' => 'E-mail', 'group' => 'mail'],
                'soc' => ['label' => 'Jiná sociální síť', 'group' => 'social'],
                'qr' => ['label' => 'QR kód na webu', 'group' => 'qr'],
            ],
            'texts' => [                       // výchozí texty ke kopírování (u odkazu jdou upravit)
                'social' => "Přijďte na Veletrh práce a vzdělávání 27. 1. 2027 – volná místa, firmy z regionu, poradenství. "
                    . "Registrujte se předem: {url}",
                'mail' => "Dobrý den,\n\nzveme Vás na Veletrh práce a vzdělávání 27. 1. 2027. Potkáte firmy z regionu "
                    . "včetně {name}, najdete volná místa a poradenství.\n\nRegistrace předem: {url}\n\nS pozdravem",
                'web' => 'Veletrh práce a vzdělávání 27. 1. 2027 – registrace',
                // F3: text plakátu v podkladu PDF pro grafika; {url} = krátká adresa odkazu k opsání (bez https://)
                'poster' => 'Veletrh práce a vzdělávání 27. 1. 2027 – volná místa, firmy z regionu, poradenství. Registrujte se předem: {url}',
            ],
        ];
    }

    public static function dbEvents() {

        return [
            #####################################
            # Konfigurace připojení k databázi Events
            #
            # Konfigurována jsou dvě připojení k databázi - jedno pro vývoj a druhé pro běh na produkčním stroji
            #
            'dbEvents.db.type' => DbTypeEnum::MySQL,
            'dbEvents.db.port' => '3306',
            'dbEvents.db.charset' => 'utf8',
            'dbEvents.db.collation' => 'utf8_general_ci',
            'dbEvents.db.connection.host' => PES_RUNNING_ON_PRODUCTION_HOST ? '127.0.0.1' : '127.0.0.1',            
            'dbEvents.db.connection.name' => PES_RUNNING_ON_PRODUCTION_HOST ? 'revoluceorg02' : 'events',
            #
            ###################################
            # Runtime účet DB events (dříve natvrdo v EventsModelContainerConfigurator)
            #
            'events.db.account.everyone.name' => PES_RUNNING_ON_PRODUCTION_HOST ? 'revoluceorg001' : 'events_everyone',
            'events.db.account.everyone.password' => PES_RUNNING_ON_PRODUCTION_HOST ? 'revoluceorg001' : 'events_everyone',
            #
            ###################################
            # Konfigurace logu databáze
            #
            'dbEvents.logs.db.directory' => 'Logs/Events',
            'dbEvents.logs.db.file' => 'Database.log',
            'dbEvents.logs.db.validateuser' => 'ValidateUser.log',
            #
            #################################
            ];
    }  
    
    /**
     * Konfigurace prezentace - vrací parametry pro ComponentControler
     * @return array
     */
    public static function eventTemplates() {

        return [
                'templates' => self::EVENTS_TEMPLATES_SITE,
            ];
    }    
    

    /**
     * Konfigurace upload files - vrací parametry pro FilesUploadControler a VisitorProfileControler
     * @return array
     */
    public static function eventsUploads() {

        return [
            'upload.events.visitor' => PES_RUNNING_ON_PRODUCTION_HOST ? self::WEB_FILES_SITE.'upload/events/visitor' : self::WEB_FILES_SITE.'upload/events/visitor',
            'upload.events.acceptedextensions' => [".doc", ".docx", ".dot", ".odt", ".pages", ".xls", ".xlsx", ".ods", ".txt", ".pdf"],
            'upload.events.maxsize' => 10485760,   // #174, #175: životopis, motivační dopis – nejvýše 10 MB (document.content je MEDIUMBLOB)
            'upload.events.maxdocuments' => 5,     // H2c (#332): nejvýše dokumentů v profilu návštěvníka (včetně životopisu a dopisu) a u jednoho zájmu o pozici (H2d)
            ];
    }    
    
}
