<?php

declare(strict_types=1);

namespace Test\Unit\Deploy;

use Deploy\Cli\ProgressOutput;
use PHPUnit\Framework\TestCase;

final class ProgressOutputTest extends TestCase
{
    public function testConnectingAndUploadThrottle(): void
    {
        $stream = fopen('php://memory', 'r+');
        self::assertNotFalse($stream);
        $progress = new ProgressOutput($stream, uploadEvery: 3);

        $progress->connecting('ftp.example', 21, 90);
        $progress->connected();
        $progress->uploadStart(7);
        for ($i = 1; $i <= 7; $i++) {
            $progress->uploadedOne("f{$i}.php");
        }

        rewind($stream);
        $out = (string) stream_get_contents($stream);
        fclose($stream);

        $this->assertStringContainsString('Připojuji se k FTP ftp.example:21 (timeout 90 s)…', $out);
        $this->assertStringContainsString('Připojeno.', $out);
        $this->assertStringContainsString('Nahrávám 7 souborů…', $out);
        $this->assertStringContainsString('Nahráno 1/7: f1.php', $out);
        $this->assertStringContainsString('Nahráno 4/7: f4.php', $out);
        $this->assertStringContainsString('Nahráno 7/7: f7.php', $out);
        $this->assertStringNotContainsString('Nahráno 2/7:', $out);
        $this->assertStringNotContainsString('Nahráno 3/7:', $out);
        $this->assertStringNotContainsString('Nahráno 5/7:', $out);
    }
}
