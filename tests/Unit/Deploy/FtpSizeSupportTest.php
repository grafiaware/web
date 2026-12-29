<?php

declare(strict_types=1);

namespace Test\Unit\Deploy;

use Deploy\Exception\DeployConnectionException;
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

    public function testParseSizeReturnsSizeOrMissing(): void
    {
        $this->assertSame(35, FtpSizeSupport::parseSize(['213 35']));
        $this->assertSame(0, FtpSizeSupport::parseSize(['213 0']));
        $this->assertNull(FtpSizeSupport::parseSize(['550 File not found.']));
    }

    public function testParseSizeRejectsUnexpectedReplies(): void
    {
        foreach ([null, [], ['226 Transfer complete.'], ['421 Timeout.'], ['450 Busy.'], ['500 Unknown.'], ['213 x']] as $reply) {
            try {
                FtpSizeSupport::parseSize($reply);
                $this->fail('Očekávána chyba spojení pro ' . var_export($reply, true));
            } catch (DeployConnectionException $e) {
                $this->assertStringContainsString('nelze zjistit', $e->getMessage());
            }
        }
    }

    public function testAmbiguousReplyFallsBackToFeat(): void
    {
        $this->assertTrue(FtpSizeSupport::isSupported(['553 Not allowed.'], ['211-Features:', ' MDTM', ' SIZE', '211 End']));
        $this->assertFalse(FtpSizeSupport::isSupported(['553 Not allowed.'], ['211-Features:', ' MDTM', '211 End']));
        $this->assertFalse(FtpSizeSupport::isSupported(['553 Not allowed.'], ['500 Unknown command.']));
    }
}
