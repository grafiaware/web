<?php
declare(strict_types=1);

namespace Test\Unit\Auth\Qr;

use Auth\Middleware\Login\Controler\QrImageControler;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

/**
 * B1 doplněk (10. 12. 2026): QR na monitoru – cíl z konfigurace a adresa pro lidi.
 */
final class QrMonitorTest extends TestCase {

    private ?string $savedHost = null;

    protected function setUp(): void {
        $v = getenv('WEB_PUBLIC_HOST');
        $this->savedHost = $v === false ? null : $v;
        putenv('WEB_PUBLIC_HOST=vs.dev.local');
    }

    protected function tearDown(): void {
        putenv($this->savedHost === null ? 'WEB_PUBLIC_HOST' : 'WEB_PUBLIC_HOST=' . $this->savedHost);
    }

    public function testRelativeTargetUsesPublicHost(): void {
        $request = $this->createMock(ServerRequestInterface::class);
        $this->assertStringEndsWith('vs.dev.local/?modal=register0AXR2026',
            QrImageControler::targetUrl('?modal=register0AXR2026', $request, '/'));
        $this->assertStringEndsWith('vs.dev.local/events/v1/r/monitor/qr',
            QrImageControler::targetUrl('events/v1/r/monitor/qr', $request, '/'));
    }

    public function testAbsoluteTarget(): void {
        $request = $this->createMock(ServerRequestInterface::class);
        $this->assertSame('https://najdisi.cz/x', QrImageControler::targetUrl('https://najdisi.cz/x', $request, '/'));
        $this->assertNull(QrImageControler::targetUrl('http://najdisi.cz/x', $request, '/'));
        $this->assertNull(QrImageControler::targetUrl('javascript:alert(1)', $request, '/'));
        $this->assertNull(QrImageControler::targetUrl('  ', $request, '/'));
    }

    public function testDisplayUrl(): void {
        $this->assertSame('najdisi.cz', QrImageControler::displayUrl('https://najdisi.cz/?modal=register0AXR2026'));
        $this->assertSame('najdisi.cz/events/v1/r/monitor', QrImageControler::displayUrl('https://najdisi.cz/events/v1/r/monitor/?a=1'));
    }
}
