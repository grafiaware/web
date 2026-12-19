<?php

declare(strict_types=1);

namespace Deploy\Config;

/**
 * Výchozí include / exclude / protect pro multi-site deploy.
 */
final class DefaultPathSets
{
    /**
     * @return list<string>
     */
    public static function commonIncludes(string $siteSlug): array
    {
        $siteSlug = strtolower($siteSlug);
        $siteDir = match ($siteSlug) {
            'najdisi' => 'NajdiSi',
            'grafia' => 'Grafia',
            'otevreneateliery' => 'OtevreneAteliery',
            'veletrhprace' => 'VeletrhPrace',
            'tydenzdravi' => 'TydenZdravi',
            default => ucfirst($siteSlug),
        };

        return [
            'index.php',
            'robots.txt',
            'app/',
            'src/',
            'local/site/common/',
            "local/site/{$siteSlug}/",
            'public/',
            'migrations/',
            'vendor/',
            "app/Site/{$siteDir}/",
        ];
    }

    /**
     * @return list<string>
     */
    public static function commonExcludes(): array
    {
        return [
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
    }

    /**
     * Cesty, které sync-delete nikdy nesmaže (i když lokálně chybí).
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
            '.htaccess',
            // CRON.* jsou sourozenci app rootu — sem jen pro jistotu, pokud by se objevily uvnitř listu
            'CRON.*',
        ];
    }
}
