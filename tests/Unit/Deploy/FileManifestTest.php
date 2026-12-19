<?php

declare(strict_types=1);

namespace Test\Unit\Deploy;

use Deploy\Plan\FileManifest;
use Deploy\Plan\PathRules;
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
