<?php

declare(strict_types=1);

namespace Test\Unit\Template;

use PHPUnit\Framework\TestCase;
use Template\Compiler\StaticTemplateFile;

final class StaticTemplateFileTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/static-template-file-' . bin2hex(random_bytes(4));
        mkdir($this->root, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
    }

    public function testResolvesNfcFolderWithSpaces(): void
    {
        $file = $this->writeTemplate("nabídka pracovnich pozic");
        $this->assertSame($file, StaticTemplateFile::resolveReadable($file));
    }

    public function testNfcRequestFindsNfdDirectory(): void
    {
        $nfdName = "nabi\u{0301}dka pracovnich pozic";
        $nfcName = "nabídka pracovnich pozic";
        $this->assertNotSame($nfcName, $nfdName);
        $nfdFile = $this->writeTemplate($nfdName);
        $nfcFile = $this->root . '/' . $nfcName . '/template.php';

        $this->assertFileDoesNotExist($nfcFile);
        $this->assertFalse(is_readable($nfcFile));
        $this->assertSame($nfdFile, StaticTemplateFile::resolveReadable($nfcFile));
    }

    public function testNfdRequestFindsNfcDirectory(): void
    {
        $nfcFile = $this->writeTemplate("nabídka pracovnich pozic");
        $nfdFile = $this->root . "/nabi\u{0301}dka pracovnich pozic/template.php";

        $this->assertFalse(is_readable($nfdFile));
        $this->assertSame($nfcFile, StaticTemplateFile::resolveReadable($nfdFile));
    }

    public function testMissingFileReturnsNull(): void
    {
        $this->assertNull(StaticTemplateFile::resolveReadable($this->root . '/neni/template.php'));
    }

    public function testRelativePathResolvesAgainstProjectPathWhenCwdDiffers(): void
    {
        $relative = 'local/site/najdisi/static/events/nabídka pracovnich pozic/template.php';
        $expected = rtrim(str_replace('\\', '/', (string) PROJECT_PATH), '/') . '/' . $relative;
        $this->assertFileExists($expected);

        $previous = getcwd();
        $this->assertNotFalse($previous);
        chdir($this->root);
        try {
            $this->assertSame($expected, StaticTemplateFile::resolveReadable($relative));
        } finally {
            chdir($previous);
        }
    }

    public function testToNfcComposesCzechName(): void
    {
        $this->assertSame(
            'nabídka pracovnich pozic',
            StaticTemplateFile::toNfc("nabi\u{0301}dka pracovnich pozic")
        );
    }

    private function writeTemplate(string $folderName): string
    {
        $dir = $this->root . '/' . $folderName;
        mkdir($dir, 0777, true);
        $file = $dir . '/template.php';
        file_put_contents($file, "<?php\n");
        return $file;
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        $entries = scandir($path) ?: [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $child = $path . '/' . $entry;
            if (is_dir($child)) {
                $this->removeTree($child);
            } else {
                unlink($child);
            }
        }
        rmdir($path);
    }
}
