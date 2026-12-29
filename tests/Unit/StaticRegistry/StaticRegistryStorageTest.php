<?php
declare(strict_types=1);

namespace Test\Unit\StaticRegistry;

use PDOException;
use PHPUnit\Framework\TestCase;
use StaticRegistry\Model\Storage\StaticRegistryStorage;

/** Z16: složka static registry dostane zákaz přístupu. */
final class StaticRegistryStorageTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite chybí');
        }
        $this->dir = sys_get_temp_dir() . '/z16-registry-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        if (!isset($this->dir) || !is_dir($this->dir)) {
            return;
        }
        foreach (scandir($this->dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $this->dir . '/' . $entry;
            is_dir($path) ? rmdir($path) : unlink($path);
        }
        rmdir($this->dir);
    }

    public function testWritesDenyHtaccess(): void
    {
        new StaticRegistryStorage($this->dir . '/static_registry.sqlite');

        $this->assertSame("Require all denied\n", file_get_contents($this->dir . '/.htaccess'));
        $this->assertFileExists($this->dir . '/static_registry.sqlite');
    }

    public function testFailsWhenDenyCannotBeWritten(): void
    {
        mkdir($this->dir . '/.htaccess', 0777, true);

        try {
            new StaticRegistryStorage($this->dir . '/static_registry.sqlite');
            $this->fail('Očekávána výjimka při nezapsaném zákazu.');
        } catch (PDOException $e) {
            $this->assertStringContainsString('zákaz přístupu', $e->getMessage());
        }
        $this->assertFileDoesNotExist($this->dir . '/static_registry.sqlite');
    }
}
