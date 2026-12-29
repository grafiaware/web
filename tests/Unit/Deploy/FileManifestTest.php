<?php

declare(strict_types=1);

namespace Test\Unit\Deploy;

use Deploy\Config\DefaultPathSets;
use Deploy\Config\DeployProfile;
use Deploy\Exception\DeployConfigException;
use Deploy\Plan\DeployPlan;
use Deploy\Plan\EnvironmentKind;
use Deploy\Plan\FileManifest;
use Deploy\Plan\PathRules;
use Deploy\Plan\SyncDeleteMode;
use PHPUnit\Framework\TestCase;

final class FileManifestTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/deploy-manifest-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/app/Site', 0777, true);
        mkdir($this->root . '/src', 0777, true);
        mkdir($this->root . '/vendor/pkg', 0777, true);
        mkdir($this->root . '/_files', 0777, true);
        file_put_contents($this->root . '/index.php', '<?php');
        file_put_contents($this->root . '/app/ok.php', 'ok');
        file_put_contents($this->root . '/app/Site/active-site.php', 'NajdiSi');
        file_put_contents($this->root . '/app/secret.local.php', 'secret');
        file_put_contents($this->root . '/src/Foo.php', 'foo');
        file_put_contents($this->root . '/vendor/pkg/x.php', 'x');
        file_put_contents($this->root . '/_files/up.txt', 'up');
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
        parent::tearDown();
    }

    public function testBuildsIncludeExcludeAndSkipsProtected(): void
    {
        $rules = new PathRules(
            includePrefixes: ['index.php', 'app/', 'src/', 'vendor/'],
            excludePatterns: ['*.local.php'],
            protectPatterns: ['app/Site/active-site.php', '_files/'],
        );

        $manifest = FileManifest::buildFromProjectRoot($this->root, $rules);
        $paths = $manifest->remotePaths();

        $this->assertContains('index.php', $paths);
        $this->assertContains('app/ok.php', $paths);
        $this->assertContains('src/Foo.php', $paths);
        $this->assertContains('vendor/pkg/x.php', $paths);
        $this->assertNotContains('app/secret.local.php', $paths);
        $this->assertNotContains('app/Site/active-site.php', $paths);
        $this->assertNotContains('_files/up.txt', $paths);
        $this->assertTrue($manifest->containsRemote('vendor/pkg/x.php'));
    }

    public function testRemotePathsMapInsideAppRoot(): void
    {
        $rules = new PathRules(['src/'], [], []);
        $manifest = FileManifest::buildFromProjectRoot($this->root, $rules);
        $entries = $manifest->entries();

        $this->assertArrayHasKey('src/Foo.php', $entries);
        $this->assertSame($this->root . '/src/Foo.php', $entries['src/Foo.php']);
    }

    public function testDefaultPathSetsKeepOnlySelectedSiteFolders(): void
    {
        mkdir($this->root . '/app/Site/Common', 0777, true);
        mkdir($this->root . '/app/Site/NajdiSi', 0777, true);
        mkdir($this->root . '/app/Site/Grafia', 0777, true);
        mkdir($this->root . '/local/site/common', 0777, true);
        mkdir($this->root . '/local/site/najdisi', 0777, true);
        mkdir($this->root . '/local/site/grafia', 0777, true);
        mkdir($this->root . '/public/assets/lib', 0777, true);
        mkdir($this->root . '/public/site/common', 0777, true);
        mkdir($this->root . '/public/site/najdisi', 0777, true);
        mkdir($this->root . '/public/site/grafia', 0777, true);
        mkdir($this->root . '/public/site/oa', 0777, true);

        file_put_contents($this->root . '/app/Site/Common/Shared.php', 'c');
        file_put_contents($this->root . '/app/Site/ConfigurationCache.php', 'cache');
        file_put_contents($this->root . '/app/Site/NajdiSi/Features.php', 'n');
        file_put_contents($this->root . '/app/Site/Grafia/Features.php', 'g');
        mkdir($this->root . '/local/site/najdisi/semantic/src', 0777, true);
        mkdir($this->root . '/local/site/najdisi/less', 0777, true);
        mkdir($this->root . '/public/site/najdisi/semantic-ui', 0777, true);
        mkdir($this->root . '/public/site/common/semantic-ui', 0777, true);

        file_put_contents($this->root . '/local/site/common/x.less', 'c');
        file_put_contents($this->root . '/local/site/site-definitions.less', 'def');
        file_put_contents($this->root . '/local/site/najdisi/a.phtml', 'n');
        file_put_contents($this->root . '/local/site/najdisi/semantic/gulpfile.js', 'gulp');
        file_put_contents($this->root . '/local/site/najdisi/less/overrides-layout.less', 'less');
        file_put_contents($this->root . '/local/site/grafia/a.phtml', 'g');
        file_put_contents($this->root . '/public/assets/lib/x.js', 'a');
        file_put_contents($this->root . '/public/site/common/c.js', 'c');
        file_put_contents($this->root . '/public/site/common/semantic-ui/theme.css', 't');
        file_put_contents($this->root . '/public/site/najdisi/n.js', 'n');
        file_put_contents($this->root . '/public/site/najdisi/semantic-ui/semantic.min.css', 'css');
        file_put_contents($this->root . '/public/site/grafia/g.js', 'g');
        file_put_contents($this->root . '/public/site/oa/o.js', 'o');

        $rules = new PathRules(
            DefaultPathSets::commonIncludes(),
            DefaultPathSets::commonExcludes('najdisi'),
            DefaultPathSets::commonProtect(),
        );
        $paths = FileManifest::buildFromProjectRoot($this->root, $rules)->remotePaths();

        $this->assertContains('app/Site/Common/Shared.php', $paths);
        $this->assertContains('app/Site/ConfigurationCache.php', $paths);
        $this->assertContains('app/Site/NajdiSi/Features.php', $paths);
        $this->assertContains('local/site/najdisi/a.phtml', $paths);
        $this->assertContains('public/assets/lib/x.js', $paths);
        $this->assertContains('public/site/common/c.js', $paths);
        $this->assertContains('public/site/common/semantic-ui/theme.css', $paths);
        $this->assertContains('public/site/najdisi/n.js', $paths);
        $this->assertContains('public/site/najdisi/semantic-ui/semantic.min.css', $paths);

        $this->assertNotContains('local/site/common/x.less', $paths);
        $this->assertNotContains('local/site/site-definitions.less', $paths);
        $this->assertNotContains('local/site/najdisi/semantic/gulpfile.js', $paths);
        $this->assertNotContains('local/site/najdisi/less/overrides-layout.less', $paths);
        $this->assertNotContains('app/Site/Grafia/Features.php', $paths);
        $this->assertNotContains('local/site/grafia/a.phtml', $paths);
        $this->assertNotContains('public/site/grafia/g.js', $paths);
        $this->assertNotContains('public/site/oa/o.js', $paths);
        $this->assertNotContains('app/Site/active-site.php', $paths);
    }

    public function testDefaultPathSetsUploadRootAndNestedHtaccess(): void
    {
        foreach (['local', 'public', 'migrations', 'sqlite', '_sendmail/najdisi/kampan'] as $dir) {
            mkdir($this->root . '/' . $dir, 0777, true);
        }
        $nested = ['app/.htaccess', 'src/.htaccess', 'local/.htaccess', 'public/.htaccess', 'migrations/.htaccess', '_sendmail/.htaccess'];
        foreach ([...$nested, '.htaccess', 'sqlite/.htaccess'] as $file) {
            file_put_contents($this->root . '/' . $file, 'Require all denied');
        }
        file_put_contents($this->root . '/_sendmail/najdisi/kampan/data.csv', 'x');

        $rules = new PathRules(
            DefaultPathSets::commonIncludes(),
            DefaultPathSets::commonExcludes('najdisi'),
            DefaultPathSets::commonProtect(),
        );
        $manifest = FileManifest::buildFromProjectRoot($this->root, $rules);
        $paths = $manifest->remotePaths();

        $this->assertSame($this->root . '/.htaccess', $manifest->entries()['.htaccess']);
        foreach ($nested as $file) {
            $this->assertContains($file, $paths);
        }

        $profile = new DeployProfile('t', 'najdisi', EnvironmentKind::Test, 'x', 'ftp', $rules, []);
        $plan = new DeployPlan($profile, $manifest, true, SyncDeleteMode::DryRun, false);
        $this->assertSame([], $plan->orphanCandidates(['.htaccess']));

        // ani když kořenový .htaccess lokálně chybí
        $empty = new DeployPlan($profile, new FileManifest([]), true, SyncDeleteMode::DryRun, false);
        $this->assertSame([], $empty->orphanCandidates(['.htaccess']));
        $this->assertNotContains('sqlite/.htaccess', $paths);
        $this->assertNotContains('_sendmail/najdisi/kampan/data.csv', $paths);
    }

    public function testDenyFilesAreUploadedWithoutTheirData(): void
    {
        $files = [
            'src/.htaccess', 'sqlite/.htaccess', 'sqlite/auth/static_registry.sqlite',
            '_www_na_logs/.htaccess', '_www_na_logs/Logs/App/x.txt', '_www_gr_logs/.htaccess',
            'vendor/pkg/.htaccess',
        ];
        foreach ($files as $file) {
            $dir = dirname($this->root . '/' . $file);
            if (!is_dir($dir)) {
                mkdir($dir, 0777, true);
            }
            file_put_contents($this->root . '/' . $file, 'x');
        }

        $rules = new PathRules(
            DefaultPathSets::commonIncludes(),
            DefaultPathSets::commonExcludes('najdisi'),
            DefaultPathSets::commonProtect(),
            DefaultPathSets::denyFiles('najdisi'),
        );
        $manifest = FileManifest::buildFromProjectRoot($this->root, $rules);
        $entries = $manifest->entries();

        $this->assertSame($this->root . '/src/.htaccess', $entries['vendor/.htaccess']);
        $this->assertArrayHasKey('sqlite/.htaccess', $entries);
        $this->assertArrayHasKey('_www_na_logs/.htaccess', $entries);
        $this->assertArrayNotHasKey('sqlite/auth/static_registry.sqlite', $entries);
        $this->assertArrayNotHasKey('_www_na_logs/Logs/App/x.txt', $entries);
        $this->assertArrayNotHasKey('_www_gr_logs/.htaccess', $entries);
        $this->assertArrayNotHasKey('vendor/pkg/.htaccess', $entries);

        $profile = new DeployProfile('t', 'najdisi', EnvironmentKind::Test, 'x', 'ftp', $rules, []);
        $plan = new DeployPlan($profile, $manifest, true, SyncDeleteMode::DryRun, false);
        $orphans = $plan->orphanCandidates([
            'vendor/.htaccess', 'sqlite/.htaccess', 'sqlite/events/static_registry.sqlite',
            '_www_na_logs/.htaccess', '_www_na_logs/Logs/App/y.txt', '_www_gr_logs/Logs/App/y.txt',
        ]);
        foreach ($orphans as $orphan) {
            $this->assertTrue($rules->isProtected($orphan), $orphan);
        }
        $this->assertNotContains('vendor/.htaccess', $orphans);
        $this->assertNotContains('sqlite/.htaccess', $orphans);
    }

    public function testMissingDenyFileSourceFails(): void
    {
        $rules = new PathRules(['app/'], [], [], ['sqlite/.htaccess' => 'sqlite/.htaccess']);

        $this->expectException(DeployConfigException::class);
        FileManifest::buildFromProjectRoot($this->root, $rules);
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($dir);
    }
}
