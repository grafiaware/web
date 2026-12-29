<?php

declare(strict_types=1);

namespace Test\Unit\Deploy;

use Deploy\Config\DefaultPathSets;
use Deploy\Plan\PathRules;
use PHPUnit\Framework\TestCase;

final class PathRulesTest extends TestCase
{
    public function testExcludeLocalConfigAndGit(): void
    {
        $rules = $this->najdisiRules();

        $this->assertTrue($rules->isExcluded('app/Site/NajdiSi/ConfigurationRoot.local.php'));
        $this->assertTrue($rules->isExcluded('app/Site/NajdiSi/ConfigurationMail.local.php'));
        $this->assertTrue($rules->isExcluded('.git/config'));
        $this->assertTrue($rules->isExcluded('tests/Unit/FooTest.php'));
        $this->assertTrue($rules->isExcluded('node_modules/leftpad/index.js'));
    }

    public function testProtectActiveSiteAndUploads(): void
    {
        $rules = $this->najdisiRules();

        $this->assertTrue($rules->isProtected('app/Site/active-site.php'));
        $this->assertTrue($rules->isProtected('_files/upload/doc.pdf'));
        $this->assertTrue($rules->isProtected('something.local.php'));
        $this->assertTrue($rules->isProtected('.htaccess'));
    }

    public function testOnlyRootHtaccessIsProtected(): void
    {
        $rules = $this->najdisiRules();

        $this->assertTrue($rules->isProtected('.htaccess'));
        $this->assertTrue($rules->isProtected('/.htaccess'));
        $this->assertFalse($rules->isManagedRelative('.htaccess'));

        foreach (['app/.htaccess', 'src/.htaccess', 'local/.htaccess', 'public/.htaccess', 'migrations/.htaccess', '_sendmail/.htaccess'] as $nested) {
            $this->assertFalse($rules->isProtected($nested), $nested);
            $this->assertTrue($rules->isManagedRelative($nested), $nested);
        }

        // sqlite/ zůstává celé chráněné; jeho zákaz dodává denyFiles()
        $this->assertTrue($rules->isProtected('sqlite/.htaccess'));
    }

    public function testDenyFilesOnlyForSelectedSiteLogs(): void
    {
        $this->assertSame(
            ['vendor/.htaccess', 'sqlite/.htaccess', '_www_na_logs/.htaccess'],
            array_keys(DefaultPathSets::denyFiles('najdisi'))
        );
        $this->assertSame(
            ['vendor/.htaccess', 'sqlite/.htaccess', '_www_gr_logs/.htaccess'],
            array_keys(DefaultPathSets::denyFiles('grafia'))
        );
        $this->assertSame(['vendor/.htaccess', 'sqlite/.htaccess'], array_keys(DefaultPathSets::denyFiles('neznama')));

        $root = dirname(__DIR__, 3);
        foreach (DefaultPathSets::siteDirectoryMap() as $slug => $appDir) {
            $class = "Site\\$appDir\\ConfigurationConstants";
            $logs = DefaultPathSets::siteLogsDirectoryMap()[$slug];
            $this->assertSame(trim($class::WEB_BOOTSTRAP_LOGS, '/'), $logs);
            foreach (DefaultPathSets::denyFiles($slug) as $source) {
                $this->assertStringContainsString('Require all denied', (string) file_get_contents("$root/$source"));
            }
        }
    }

    public function testComposerPackageHtaccessIsExcluded(): void
    {
        $rules = $this->najdisiRules();

        $this->assertTrue($rules->isExcluded('vendor/acme/pkg/.htaccess'));
        $this->assertTrue($rules->isExcluded('vendor/acme/pkg/public/.htaccess'));
        $this->assertFalse($rules->isExcluded('vendor/.htaccess'));
        $this->assertTrue($rules->isManagedRelative('vendor/.htaccess'));
    }

    public function testAnchoredPatternDoesNotMatchBasename(): void
    {
        $rules = new PathRules(['app/'], ['/config.php'], ['/secret.txt']);

        $this->assertTrue($rules->isExcluded('config.php'));
        $this->assertFalse($rules->isExcluded('app/config.php'));
        $this->assertTrue($rules->isProtected('secret.txt'));
        $this->assertFalse($rules->isProtected('app/secret.txt'));

        $unanchored = new PathRules(['app/'], [], ['secret.txt']);
        $this->assertTrue($unanchored->isProtected('app/secret.txt'));
    }

    public function testSendmailCampaignDataIsNotManaged(): void
    {
        $rules = $this->najdisiRules();

        $this->assertFalse($rules->isManagedRelative('_sendmail/najdisi/kampan/data.csv'));
    }

    public function testManagedAppAndVendor(): void
    {
        $rules = $this->najdisiRules();

        $this->assertTrue($rules->isManagedRelative('app/Site/NajdiSi/ConfigurationFeatures.php'));
        $this->assertTrue($rules->isManagedRelative('app/Site/Common/ActiveSite.php'));
        $this->assertTrue($rules->isManagedRelative('app/Site/ConfigurationCache.php'));
        $this->assertTrue($rules->isManagedRelative('local/site/common/templates/x.phtml'));
        $this->assertTrue($rules->isManagedRelative('local/site/najdisi/static/vp/x.html'));
        $this->assertTrue($rules->isManagedRelative('public/assets/lib/README.md'));
        $this->assertTrue($rules->isManagedRelative('public/site/common/js/app.js'));
        $this->assertTrue($rules->isManagedRelative('public/site/najdisi/css/site.css'));
        $this->assertTrue($rules->isManagedRelative('public/site/najdisi/semantic-ui/semantic.min.css'));
        $this->assertTrue($rules->isManagedRelative('public/site/common/semantic-ui/themes/default/assets/fonts/icons.woff2'));
        $this->assertTrue($rules->isManagedRelative('vendor/autoload.php'));
        $this->assertTrue($rules->isManagedRelative('src/Deploy/DeployRunner.php'));
        $this->assertTrue($rules->isManagedRelative('index.php'));
        $this->assertFalse($rules->isManagedRelative('app/Site/active-site.php'));
        $this->assertFalse($rules->isManagedRelative('_files/x.txt'));
        $this->assertFalse($rules->isManagedRelative('CRON.den/job.php'));
        $this->assertFalse($rules->isManagedRelative('local/site/site-definitions.less'));
    }

    public function testSemanticSourceAndLessExcludedButBuiltAssetsManaged(): void
    {
        $rules = $this->najdisiRules();

        $this->assertTrue($rules->isExcluded('local/site/najdisi/semantic/gulpfile.js'));
        $this->assertTrue($rules->isExcluded('local/site/najdisi/semantic/src/theme.config'));
        $this->assertTrue($rules->isExcluded('local/site/najdisi/semantic/dist/components/icon.min.css'));
        $this->assertTrue($rules->isExcluded('local/site/grafia/semantic/tasks/build.js'));
        $this->assertTrue($rules->isExcluded('local/site/najdisi/less/overrides-layout.less'));
        $this->assertTrue($rules->isExcluded('local/site/common/less/author.less'));
        $this->assertTrue($rules->isExcluded('local/site/site-definitions.less'));
        $this->assertTrue($rules->isExcluded('local/site/site-name.less'));
        $this->assertTrue($rules->isExcluded('local/site/najdisi/templates/red/paper/site-template.less'));

        $this->assertFalse($rules->isManagedRelative('local/site/najdisi/semantic/gulpfile.js'));
        $this->assertFalse($rules->isManagedRelative('local/site/najdisi/less/overrides-layout.less'));

        // build výstup zůstává
        $this->assertFalse($rules->isExcluded('public/site/najdisi/semantic-ui/semantic.min.css'));
        $this->assertFalse($rules->isExcluded('public/site/najdisi/semantic-ui/semantic.min.js'));
        $this->assertTrue($rules->isManagedRelative('public/site/najdisi/semantic-ui/semantic.min.css'));
        $this->assertTrue($rules->isManagedRelative('public/site/common/semantic-ui/themes/default/assets/fonts/icons.woff2'));
    }

    public function testOtherSitesExcludedForProfile(): void
    {
        $rules = $this->najdisiRules();

        $this->assertTrue($rules->isExcluded('app/Site/Grafia/ConfigurationFeatures.php'));
        $this->assertTrue($rules->isExcluded('app/Site/OtevreneAteliery/ConfigurationFeatures.php'));
        $this->assertTrue($rules->isExcluded('app/Site/VeletrhPrace/ConfigurationFeatures.php'));
        $this->assertTrue($rules->isExcluded('app/Site/TydenZdravi/ConfigurationFeatures.php'));
        $this->assertTrue($rules->isExcluded('local/site/grafia/templates/x.phtml'));
        $this->assertTrue($rules->isExcluded('public/site/otevreneateliery/js/x.js'));
        $this->assertTrue($rules->isExcluded('public/site/oa/img/logo.png'));

        $this->assertFalse($rules->isManagedRelative('app/Site/Grafia/ConfigurationFeatures.php'));
        $this->assertFalse($rules->isManagedRelative('local/site/veletrhprace/static/x.css'));
        $this->assertFalse($rules->isManagedRelative('public/site/tydenzdravi/js/x.js'));
        $this->assertFalse($rules->isManagedRelative('public/site/oa/img/logo.png'));

        // zvolená site zůstává managed
        $this->assertTrue($rules->isManagedRelative('app/Site/NajdiSi/ConfigurationFeatures.php'));
        $this->assertTrue($rules->isManagedRelative('local/site/najdisi/static/vp/x.html'));
        $this->assertTrue($rules->isManagedRelative('public/site/najdisi/css/site.css'));
    }

    public function testOtevreneAtelieryKeepsOaAlias(): void
    {
        $rules = $this->rulesFor('otevreneateliery');

        $this->assertTrue($rules->isManagedRelative('app/Site/OtevreneAteliery/ConfigurationFeatures.php'));
        $this->assertTrue($rules->isManagedRelative('public/site/otevreneateliery/js/x.js'));
        $this->assertTrue($rules->isManagedRelative('public/site/oa/img/logo.png'));
        $this->assertFalse($rules->isManagedRelative('app/Site/NajdiSi/ConfigurationFeatures.php'));
        $this->assertFalse($rules->isManagedRelative('public/site/najdisi/css/site.css'));
    }

    public function testCronNotManagedAsAppOrphan(): void
    {
        $rules = $this->najdisiRules();

        // CRON.* nejsou v include setu app → isManagedRelative false → orphanCandidates je přeskočí
        $this->assertFalse($rules->isManagedRelative('CRON.den/script.php'));
        $this->assertFalse($rules->isManagedRelative('CRON.2hodiny/run.php'));
    }

    public function testSiteDirectoryMapMatchesActiveSiteNames(): void
    {
        $map = DefaultPathSets::siteDirectoryMap();

        $this->assertSame('NajdiSi', $map['najdisi']);
        $this->assertSame('Grafia', DefaultPathSets::siteAppDirectory('grafia'));
        $this->assertSame('OtevreneAteliery', DefaultPathSets::siteAppDirectory('otevreneateliery'));
    }

    private function najdisiRules(): PathRules
    {
        return $this->rulesFor('najdisi');
    }

    private function rulesFor(string $siteSlug): PathRules
    {
        return new PathRules(
            DefaultPathSets::commonIncludes(),
            DefaultPathSets::commonExcludes($siteSlug),
            DefaultPathSets::commonProtect(),
        );
    }
}
