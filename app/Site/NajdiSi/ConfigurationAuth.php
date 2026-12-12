<?php

/*
 * To change this license header, choose License Headers in Project Properties.
 * To change this template file, choose Tools | Templates
 * and open the template in the editor.
 */

namespace Site\NajdiSi;

use Access\Enum\RoleEnum;

use Pes\Database\Handler\DbTypeEnum;
use Pes\Logger\FileLogger;

/**
 * Description of Configuration
 *
 * @author pes2704
 */
class ConfigurationAuth extends ConfigurationConstants {

    public static function auth() {

        ## JMÉNO - malé velké písmeno, číslice, min. 5 znaků
        $jmenoPattern = "\w{5,}";
        $jmenoInfo = "Jméno musí obsahovat jen malá nebo velká písmena bez diakritiky, číslice a podtržítko. Jiné znaky (například mezera) nejsou povoleny. Délka musí být nejméně 5 znaků.";

        ## HESLO - libovolné znaky, min. 8 znaků (A1, rozhodnuto 2. 11. 2026)
        $passwordPattern = ".{8,}";
        $passwordInfo = "Heslo musí mít nejméně 8 znaků.";

        ## HESLO - malé velké písmeno, číslice, min. 5 znaků (do 11/2026)
//        $passwordPattern = "(?=.*\d)(?=.*[a-z])(?=.*[A-Z]).{5,}";
//        $passwordInfo = "Heslo musí obsahovat nejméně jedno velké písmeno, jedno malé písmeno a jednu číslici. Jiné znaky než písmena a číslice nejsou povoleny. Délka musí být nejméně 5 znaků.";

        ## HESLO - malé velké písmeno, číslice, min. 3 znaky
//        $passwordPattern = "(?=.*\d)(?=.*[a-z])(?=.*[A-Z]).{3,}";
//        $passwordInfo = "Heslo musí obsahovat nejméně jedno velké písmeno, jedno malé písmeno a jednu číslici. Jiné znaky než písmena a číslice nejsou povoleny. Délka musí být nejméně 3 znaky.";

        $siteSpecificToken = str_replace('/', '', self::WEB_SITE);
        return [
                'fieldNameJmeno' => 'jmeno'.$siteSpecificToken,
                'fieldNameHeslo' => 'heslo'.$siteSpecificToken,
                'fieldNameHesloStare' => 'hesloStare'.$siteSpecificToken,
                'jmenoPattern' => $jmenoPattern,
                'jmenoInfo' => $jmenoInfo,
                'passwordPattern' => $passwordPattern,
                'passwordInfo' => $passwordInfo,
                // A1+A2 přihlašovací odkaz (docs/vp/zadani/A1.md)
                'loginLinkTtlMinutes' => 30,
                'loginLinkLimitCount' => 3,
                'loginLinkLimitMinutes' => 15,
                // A6 zakládání účtů administrátorem – odkaz „heslo mailem“ (docs/vp/zadani/A6.md)
                'setPasswordLinkTtlHours' => 72,
                // A9 správa účtů a rolí (docs/vp/zadani/A9.md)
                // global_role_grantor – jen z lokálního souboru na serveru (není v gitu, #92); bez souboru účet neexistuje
                'globalRoleGrantor' => \Auth\Service\GlobalRoleGrantor::loadConfigFile(__DIR__ . '/ConfigurationRoot.local.php'),
                // Z1b (#249): sdílené tajemství pro volání auth/v1/synchro a auth/v1/validuser z events (jen na serveru,
                // ConfigurationRoot.local.php sekce authSync); na produkci bez něj auth volání odmítne
                'authSync' => [
                    'secret' => \Access\AuthSync\AuthSyncKey::loadSecret(__DIR__ . '/ConfigurationRoot.local.php'),
                    'requiredOnProduction' => true,
                ],
                // A10 „Zůstat přihlášen“ (s vp.zustat-prihlasen): token v cookie platí `days` dní, nejdéle do `until`
                // (datum RRRR-MM-DD, konec dne; null = bez omezení). Jen pro role `roles` – správci a obsluha se přihlašují vždy.
                'remember' => [
                    'cookieName' => 'vp_remember',
                    'days' => 30,
                    'until' => '2027-01-28',
                    'roles' => ['visitor', 'representative'],
                ],
                // B1 doplněk (10. 12. 2026): stránka pro monitor s QR – auth/v1/qrimage/:qr (s vp.qr-monitor).
                // Klíč = :qr v adrese. url: relativní k adrese webu (WEB_PUBLIC_HOST) nebo absolutní https://…;
                // pro měření kanálu lze dát trvalý odkaz F1, např. 'events/v1/r/<kód>/qr'. refreshSeconds = obnova stránky.
                'qrMonitor' => [
                    'register' => [
                        'url' => '?modal=register0AXR2026',
                        'title' => 'Zaregistrujte se na Veletrh práce a vzdělávání 2027',
                        'text' => 'Naskenujte QR kód fotoaparátem telefonu. Po registraci najdete v telefonu svou vstupenku – a současně los.',
                        'refreshSeconds' => 600,
                    ],
                ],
                // zpomalené přihlašování: po N neúspěšných pokusech prodleva base × 2^(pokusy nad limit), nejvýš max
                'loginThrottleFreeAttempts' => 5,
                'loginThrottleBaseSeconds' => 30,
                'loginThrottleMaxSeconds' => 900,
                // A3 úklid nepotvrzených registrací (docs/vp/zadani/A3.md) – počet dní od registrace
                'unconfirmedRegistrationDays' => 14,
                'roleVisitor' => RoleEnum::VISITOR,
                'roleRepresentative' => RoleEnum::REPRESENTATIVE,
                'roleEventsAdministrator' => RoleEnum::EVENTS_ADMINISTRATOR,
        ];
    }

    /**
     * Konfigurace kontejneru - vrací parametry pro DbOldContainerConfigurator
     * @return array
     */
    public static function dbOld() {
        return [
            #################################
            # Konfigurace připojení k databázi starého redakčního systému
            #
            # Konfigurována jsou dvě připojení k databázi - jedno pro vývoj a druhé pro běh na produkčním stroji
            #
            'auth.db.type' => DbTypeEnum::MySQL,
            'auth.db.port' => '3306',
            'auth.db.charset' => 'utf8',
            'auth.db.collation' => 'utf8_general_ci',
            'auth.db.connection.host' => PES_RUNNING_ON_PRODUCTION_HOST ? '127.0.0.1' : '127.0.0.1' ,   // 'localhost' zbytečně překládá jméno,
            'auth.db.connection.name' => PES_RUNNING_ON_PRODUCTION_HOST ? 'revoluceorg' : 'single_login',  // 'revoluceorg04' : 'single_login',
            #
            ###################################
            # Konfigurace logu databáze
            #
            'auth.logs.directory' => 'Logs/Auth',
            'auth.logs.db.file' => 'Database.log',
            'auth.logs.db.type' => FileLogger::FILE_PER_DAY,
            #
            ###################################
        ];
    }

    /**
     * Konfigurace kontejneru - vrací parametry pro LoginContainerConfigurator
     * @return array
     */
    public static function login() {
        return  [
            #################################
            # Sekce konfigurace uživatele databáze
            #
            # - konfigurováni dva uživatelé - jeden pro vývoj a druhý pro běh na produkčním stroji
            # - uživatelé musí mít právo select k databázi s tabulkou uživatelských oprávnění
            # MySQL 5.6: délka jména max 16 znaků

            'auth.db.account.everyone.name' => PES_RUNNING_ON_PRODUCTION_HOST ? 'revoluceorg001' : 'single_login',  // nelze použít jméno uživatele použité pro db upgrade - došlo by k duplicitě jmen v build create
            'auth.db.account.everyone.password' => PES_RUNNING_ON_PRODUCTION_HOST ? 'revoluceorg001' : 'single_login',

            'auth.logs.database.directory' => 'Logs/Auth',
            'auth.logs.database.file' => 'Database.log',
            'auth.logs.database.type' => FileLogger::FILE_PER_DAY
            #
            ###################################

        ];
    }
}
