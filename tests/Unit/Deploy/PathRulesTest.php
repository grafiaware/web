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

    public function testManagedAppAndVendor(): void
    {
        $rules = $this->najdisiRules();

        $this->assertTrue($rules->isManagedRelative('app/Site/NajdiSi/ConfigurationFeatures.php'));
        $this->assertTrue($rules->isManagedRelative('vendor/autoload.php'));
        $this->assertTrue($rules->isManagedRelative('src/Deploy/DeployRunner.php'));
        $this->assertTrue($rules->isManagedRelative('index.php'));
        $this->assertFalse($rules->isManagedRelative('app/Site/active-site.php'));
        $this->assertFalse($rules->isManagedRelative('_files/x.txt'));
        $this->assertFalse($rules->isManagedRelative('CRON.den/job.php'));
    }

    public function testCronNotManagedAsAppOrphan(): void
    {
        $rules = $this->najdisiRules();

        // CRON.* nejsou v include setu app → isManagedRelative false → orphanCandidates je přeskočí
        $this->assertFalse($rules->isManagedRelative('CRON.den/script.php'));
        $this->assertFalse($rules->isManagedRelative('CRON.2hodiny/run.php'));
    }

    private function najdisiRules(): PathRules
    {
        return new PathRules(
            DefaultPathSets::commonIncludes('najdisi'),
            DefaultPathSets::commonExcludes(),
            DefaultPathSets::commonProtect(),
        );
    }
}
