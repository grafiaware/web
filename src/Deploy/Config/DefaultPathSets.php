<?php

declare(strict_types=1);

namespace Deploy\Config;

/**
 * Výchozí include / exclude / protect pro multi-site deploy.
 *
 * Profil = jedna site: Common/common + soubory přímo v app|local|public (+ Site/site)
 * + public/assets + jen složka zvolené site. Ostatní per-site složky jdou do exclude.
 */
final class DefaultPathSets
{
    /**
     * Historické mapování: app/Site = PascalCase (jako active-site.php),
     * local/site a public/site = lowercase.
     *
     * @return array<string, string> slug => PascalCase složka v app/Site
     */
    public static function siteDirectoryMap(): array
    {
        return [
            'grafia' => 'Grafia',
            'najdisi' => 'NajdiSi',
            'otevreneateliery' => 'OtevreneAteliery',
            'veletrhprace' => 'VeletrhPrace',
            'tydenzdravi' => 'TydenZdravi',
        ];
    }

    public static function siteAppDirectory(string $siteSlug): string
    {
        $siteSlug = strtolower($siteSlug);
        $map = self::siteDirectoryMap();
        if (!isset($map[$siteSlug])) {
            return ucfirst($siteSlug);
        }

        return $map[$siteSlug];
    }

    /**
     * Společný include set pro všechny profily.
     * Výběr jedné site je v {@see commonExcludes()} — předat slug site z profilu.
     *
     * @return list<string>
     */
    public static function commonIncludes(): array
    {
        return [
            'index.php',
            'robots.txt',
            'app/',
            'src/',
            'local/',
            'public/',
            'migrations/',
            'vendor/',
            // Z16: z úložiště kampaní jen zákaz přístupu; data kampaní deploy nenahrává ani nemaže.
            '_sendmail/.htaccess',
        ];
    }

    /**
     * @return list<string>
     */
    public static function commonExcludes(string $siteSlug): array
    {
        $siteSlug = strtolower($siteSlug);

        $excludes = [
            '.git/',
            '.github/',
            'tests/',
            'node_modules/',
            'docker/',
            'docs/',
            '.cursor/',
            'piskoviste/',
            '.env',
            '*.local.php',
            'deploy.local.*',
            'ConfigurationRoot.local.php',
            'app/Site/active-site.php',
            'local/site/site-name.less',
            // Gulp/Fomantic + LESS jen lokálně; na hostingu stačí build v public/…/semantic-ui/ a .css
            '**/semantic/**',
            '*.less',
            // .htaccess přibalené v balících Composeru by mohly otevřít přístup; vendor/.htaccess dodá denyFiles().
            'vendor/*/.htaccess',
            '_files/',
            '_db_dumps/',
            '_www_na_logs/',
            '_www_oa_logs/',
            '_docs/',
            'Sessions/',
            'Logs/',
            '*.log',
            'panic.log',
            'uri.log',
            '.phpunit.result.cache',
        ];

        foreach (self::siteDirectoryMap() as $slug => $appDir) {
            // Source Semantic UI / gulp — i u zvolené site (výstup je public/site/<slug>/semantic-ui/)
            $excludes[] = "local/site/{$slug}/semantic/";

            if ($slug === $siteSlug) {
                continue;
            }
            $excludes[] = "app/Site/{$appDir}/";
            $excludes[] = "local/site/{$slug}/";
            $excludes[] = "public/site/{$slug}/";
        }

        // Legacy alias public/site/oa — jen s profilem otevreneateliery.
        if ($siteSlug !== 'otevreneateliery') {
            $excludes[] = 'public/site/oa/';
        }

        return $excludes;
    }

    /**
     * Složka logů site (ConfigurationConstants::WEB_BOOTSTRAP_LOGS).
     *
     * @return array<string, string> slug => složka
     */
    public static function siteLogsDirectoryMap(): array
    {
        return [
            'grafia' => '_www_gr_logs',
            'najdisi' => '_www_na_logs',
            'otevreneateliery' => '_www_oa_logs',
            'veletrhprace' => '_www_vp_logs',
            'tydenzdravi' => '_www_tz_logs',
        ];
    }

    /**
     * Z16: zákazy přístupu, které deploy nahraje i do složek mimo upload.
     * Data v těchto složkách zůstávají mimo upload i mazání.
     *
     * @return array<string, string> remote cesta => lokální zdroj relativně ke kořeni projektu
     */
    public static function denyFiles(string $siteSlug): array
    {
        $files = [
            // vendor/ vytváří Composer, vlastní .htaccess v něm nejde verzovat
            'vendor/.htaccess' => 'src/.htaccess',
            'sqlite/.htaccess' => 'sqlite/.htaccess',
        ];
        $logs = self::siteLogsDirectoryMap()[strtolower($siteSlug)] ?? null;
        if ($logs !== null) {
            $files["$logs/.htaccess"] = "$logs/.htaccess";
        }

        return $files;
    }

    /**
     * Cesty, které se nenahrávají a které sync-delete nikdy nesmaže (i když lokálně chybí).
     *
     * @return list<string>
     */
    public static function commonProtect(): array
    {
        return [
            'app/Site/active-site.php',
            '*.local.php',
            'ConfigurationRoot.local.php',
            '.env',
            'deploy.local.*',
            '_files/',
            '_db_dumps/',
            '_www_na_logs/',
            '_www_oa_logs/',
            'Sessions/',
            'Logs/',
            'sqlite/',
            '*.log',
            // Jen kořenový .htaccess (na hostingu se spravuje ručně, Z13); vnořené .htaccess se nahrávají.
            '/.htaccess',
            // CRON.* jsou sourozenci app rootu — sem jen pro jistotu, pokud by se objevily uvnitř listu
            'CRON.*',
        ];
    }
}
