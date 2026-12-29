<?php
declare(strict_types=1);

namespace Test\Unit\Application;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Site\Common\ActiveSite;
use Site\ConfigurationCache;

/** Z16: kořenový allowlist a zákazy v interních složkách. */
final class HtaccessRulesTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    protected function setUp(): void
    {
        if (!defined('PES_RUNNING_ON_PRODUCTION_HOST')) {
            define('PES_RUNNING_ON_PRODUCTION_HOST', false);
        }
    }

    protected function tearDown(): void
    {
        ActiveSite::reset();
        ConfigurationCache::resetCache();
    }

    public function testDevelopmentAndDockerShareRules(): void
    {
        $dev = $this->directives('.htaccess');
        $docker = $this->directives('docker/apache/htaccess.dev');

        // master-vp má "/web/", hostingová větev si RewriteBase upravuje sama a může doplnit např. Expires*
        $this->assertContains('RewriteBase "/"', $docker);
        $devRules = $this->rewriteRules($dev);
        $this->assertSame(
            $this->rewriteRules($docker),
            preg_replace('#^RewriteBase "[^"]*"$#', 'RewriteBase "/"', $devRules)
        );
        $this->assertSame('RewriteRule ^ index.php [QSA,L]', end($devRules));
        $this->assertMatchesRegularExpression('/^Options .*-Indexes/m', implode("\n", $dev));
        $this->assertStringNotContainsString('!-f', implode("\n", $dev));
    }

    public static function sites(): array
    {
        return [['NajdiSi'], ['Grafia'], ['OtevreneAteliery'], ['VeletrhPrace'], ['TydenZdravi']];
    }

    #[DataProvider('sites')]
    public function testAllowlistMatchesSiteConfiguration(string $site): void
    {
        ActiveSite::force($site);
        ConfigurationCache::resetCache();

        $public = [
            ConfigurationCache::transformator()['filesDirectory'],
            ConfigurationCache::redUploads()['upload.red'],
        ];
        foreach (ConfigurationCache::files() as $alias => $path) {
            if ($alias === '@siteupload') {
                $this->assertFalse($this->isServed($path . '/x.pdf'), $path);
                continue;
            }
            $public[] = $path;
        }
        foreach ($public as $path) {
            $this->assertTrue($this->isServed(rtrim($path, '/') . '/x.png'), $path);
        }

        $mail = ConfigurationCache::mail();
        $this->assertFalse($this->isServed($mail['mail.attachments'] . 'x.pdf'));
        if (isset($mail['filesDirectory'])) {
            $this->assertFalse($this->isServed($mail['filesDirectory'] . 'x.csv'));
        }
    }

    public function testInternalFilesAreNotServed(): void
    {
        foreach (['vendor/autoload.php', 'sqlite/auth/static_registry.sqlite', '_www_na_logs/Logs/App/Session.log',
            '_files/najdisi/sendmail/x.csv', '_files/najdisi/upload/events/visitor/x.pdf', 'composer.lock'] as $path) {
            $this->assertFalse($this->isServed($path), $path);
        }
        foreach (['index.php', 'robots.txt', 'public/site/common/x.css', '.well-known/acme-challenge/x'] as $path) {
            $this->assertTrue($this->isServed($path), $path);
        }
    }

    public function testInternalDirectoriesDenyAccess(): void
    {
        foreach (['app', 'bootstrap', 'local', 'src', 'migrations', 'sqlite', 'docs', 'scripts', 'docker', 'tests',
            '_sendmail', '_www_na_logs', '_www_oa_logs', '_www_vp_logs', '_www_tz_logs', '_www_gr_logs',
            'Logs', 'PersistentLogs', 'Sessions', '_db_dumps', '_docs'] as $dir) {
            $content = (string) file_get_contents(self::root() . "/$dir/.htaccess");
            $this->assertStringContainsString('Require all denied', $content, $dir);
            $this->assertStringContainsString('Options -Indexes', $content, $dir);
        }
        $this->assertFileDoesNotExist(self::root() . '/tests/bootstrap/.htaccess');
    }

    /** @return list<string> */
    private function directives(string $file): array
    {
        $lines = file(self::root() . '/' . $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        return array_values(array_filter($lines, static fn (string $l): bool => !str_starts_with($l, '#')));
    }

    /**
     * @param list<string> $directives
     * @return list<string>
     */
    private function rewriteRules(array $directives): array
    {
        return array_values(array_filter(
            $directives,
            static fn (string $l): bool => str_starts_with(trim($l), 'Rewrite')
        ));
    }

    /** Vyhodnotí pravidla kořenového .htaccess pro cestu, která na disku neexistuje. */
    private function isServed(string $path): bool
    {
        $conditional = false;
        foreach ($this->directives('.htaccess') as $line) {
            if (str_starts_with($line, 'RewriteCond')) {
                $conditional = true;
                continue;
            }
            if (!preg_match('/^RewriteRule (\S+) (\S+) \[([^\]]+)\]$/', $line, $m)) {
                continue;
            }
            [, $pattern, $target, $flags] = $m;
            $skip = $conditional;
            $conditional = false;
            if ($skip || str_starts_with($flags, 'E=')) {
                continue;
            }
            $modifier = in_array('NC', explode(',', $flags), true) ? 'i' : '';
            if (preg_match('#' . $pattern . '#' . $modifier, $path)) {
                return $target === '-' && $flags === 'L';
            }
        }
        return true;
    }
}
