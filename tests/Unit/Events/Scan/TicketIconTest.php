<?php
declare(strict_types=1);

namespace Test\Unit\Events\Scan;

use Events\Middleware\Events\Controler\Lottery\TicketIcon;
use PHPUnit\Framework\TestCase;

/** B1 doplněk: ikona vstupenky na plochu. */
final class TicketIconTest extends TestCase {

    public function testPngOfRequestedSize(): void {
        foreach ([180, 192, 512] as $size) {
            $info = getimagesizefromstring(TicketIcon::png($size));
            $this->assertSame([$size, $size, 'image/png'], [$info[0], $info[1], $info['mime']]);
        }
    }
}
