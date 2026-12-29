<?php
declare(strict_types=1);

namespace Test\Unit\Application\TestRecord;

use Application\TestRecord\TestRecordContext;
use PHPUnit\Framework\TestCase;

/** T3: úložiště záznamu testu leží v kořeni aplikace i s PROJECT_PATH "/" jako na hostingu. */
final class TestRecordContextTest extends TestCase
{
    private ?string $root = null;

    protected function tearDown(): void
    {
        if ($this->root === null || !is_dir($this->root)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->root);
    }

    public function testStoragePathIsInProjectRoot(): void
    {
        $projectRoot = rtrim(str_replace('\\', '/', dirname(__DIR__, 4)), '/');
        $this->assertFileExists($projectRoot . '/index.php');
        $this->assertSame($projectRoot . '/sqlite/test/test_record.sqlite', TestRecordContext::storagePath());
    }

    public function testStorageIgnoresHostingProjectPath(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite chybí');
        }
        // Kopie tříd v dočasném kořeni, aby test nezapisoval do sqlite/ repozitáře.
        $this->root = sys_get_temp_dir() . '/t3c-' . uniqid();
        $dir = $this->root . '/src/Application/TestRecord';
        mkdir($dir, 0755, true);
        $source = dirname(__DIR__, 4) . '/src/Application/TestRecord';
        foreach (['TestRecordContext.php', 'TestRecordStorage.php'] as $file) {
            copy($source . '/' . $file, $dir . '/' . $file);
        }
        $script = $this->root . '/run.php';
        file_put_contents($script, '<?php
            define("PROJECT_PATH", "/");
            require __DIR__ . "/src/Application/TestRecord/TestRecordStorage.php";
            require __DIR__ . "/src/Application/TestRecord/TestRecordContext.php";
            chdir(sys_get_temp_dir());
            Application\TestRecord\TestRecordContext::storage()->startRun("T1", "S1", "Návštěvník", "", "");
            echo Application\TestRecord\TestRecordContext::storagePath();
        ');

        $output = [];
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1', $output, $code);
        $expected = str_replace('\\', '/', (string) realpath($this->root)) . '/sqlite/test/test_record.sqlite';
        $this->assertSame(0, $code, implode("\n", $output));
        $this->assertSame($expected, implode("\n", $output));
        $this->assertFileExists($expected);
        $this->assertSame("Require all denied\n", file_get_contents(dirname($expected) . '/.htaccess'));
    }
}
