<?php
declare(strict_types=1);

namespace Test\Unit\Application;

use Container\AppContainerConfigurator;
use Pes\Container\Container;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Z16: složka session se použije jen se zapsaným zákazem přístupu. */
final class SessionSavePathDenyTest extends TestCase
{
    private string $dir;
    private string $previous;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/z16-session-' . bin2hex(random_bytes(4));
        $this->previous = (string) ini_get('session.save_path');
    }

    protected function tearDown(): void
    {
        ini_set('session.save_path', $this->previous);
        $deny = $this->dir . '/.htaccess';
        if (is_dir($deny)) {
            rmdir($deny);
        } elseif (is_file($deny)) {
            unlink($deny);
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
    }

    public function testWritesDenyAndUsesDirectory(): void
    {
        AppContainerConfigurator::sessionLifetimeSetup($this->container());

        $this->assertSame("Require all denied\n", file_get_contents($this->dir . '/.htaccess'));
        $this->assertSame($this->dir, ini_get('session.save_path'));
    }

    public function testReplacesHtaccessWithoutDeny(): void
    {
        mkdir($this->dir);
        file_put_contents($this->dir . '/.htaccess', '');

        AppContainerConfigurator::sessionLifetimeSetup($this->container());

        $this->assertSame("Require all denied\n", file_get_contents($this->dir . '/.htaccess'));
    }

    public function testFailsWhenDenyCannotBeWritten(): void
    {
        mkdir($this->dir . '/.htaccess', 0777, true);

        try {
            AppContainerConfigurator::sessionLifetimeSetup($this->container());
            $this->fail('Očekávána výjimka při nezapsaném zákazu.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('zákaz přístupu', $e->getMessage());
        }
        $this->assertSame($this->previous, (string) ini_get('session.save_path'));
    }

    private function container(): Container
    {
        $container = new Container();
        $container->param('app.session.savePath', $this->dir);
        return $container;
    }
}
