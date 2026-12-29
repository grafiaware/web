<?php

declare(strict_types=1);

namespace Test\Unit\Deploy;

use Deploy\Transport\FtpSizeSupport;
use PHPUnit\Framework\TestCase;

final class FtpSizeSupportTest extends TestCase
{
    public function testSizeReplyMeansSupported(): void
    {
        $this->assertTrue(FtpSizeSupport::isSupported(['213 35']));
    }

    public function testMissingFileReplyMeansSupported(): void
    {
        $this->assertTrue(FtpSizeSupport::isSupported(['550 Could not get file size.']));
    }

    public function testUnknownOrUnimplementedCommandMeansUnsupported(): void
    {
        foreach (['500 Unknown command.', '501 Syntax error.', '502 Command not implemented.', '504 Not supported.'] as $reply) {
            $this->assertFalse(FtpSizeSupport::isSupported([$reply], ['211-Features:', ' SIZE', '211 End']), $reply);
        }
    }

    public function testTransientOrMissingReplyKeepsVerification(): void
    {
        $this->assertTrue(FtpSizeSupport::isSupported(['450 File unavailable.']));
        $this->assertTrue(FtpSizeSupport::isSupported(null));
    }

    public function testAmbiguousReplyFallsBackToFeat(): void
    {
        $this->assertTrue(FtpSizeSupport::isSupported(['553 Not allowed.'], ['211-Features:', ' MDTM', ' SIZE', '211 End']));
        $this->assertFalse(FtpSizeSupport::isSupported(['553 Not allowed.'], ['211-Features:', ' MDTM', '211 End']));
        $this->assertFalse(FtpSizeSupport::isSupported(['553 Not allowed.'], ['500 Unknown command.']));
    }
}
