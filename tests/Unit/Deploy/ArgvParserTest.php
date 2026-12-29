<?php

declare(strict_types=1);

namespace Test\Unit\Deploy;

use Deploy\Cli\ArgvParser;
use Deploy\Config\ConfigLoader;
use Deploy\Transport\SftpTransport;
use Deploy\Transport\TransportInterface;
use PHPUnit\Framework\TestCase;

final class ArgvParserTest extends TestCase
{
    public function testIdeRunDefaultsToDryRun(): void
    {
        $opts = ArgvParser::parse(['scripts/deploy.php']);
        $this->assertTrue($opts['dry_run']);
        $this->assertNull($opts['profile']);
        $this->assertFalse($opts['sync_delete']);
        $this->assertFalse($opts['force_vendor']);
    }

    public function testParsesForceVendor(): void
    {
        $opts = ArgvParser::parse([
            'scripts/deploy.php',
            '--profile=najdisi-test',
            '--force-vendor',
        ]);
        $this->assertTrue($opts['force_vendor']);
        $this->assertFalse($opts['dry_run']);
    }

    public function testParsesFlags(): void
    {
        $opts = ArgvParser::parse([
            'scripts/deploy.php',
            '--profile=najdisi-test',
            '--sync-delete',
            '--execute',
            '--confirm',
            '--transport=sftp',
        ]);
        $this->assertSame('najdisi-test', $opts['profile']);
        $this->assertTrue($opts['sync_delete']);
        $this->assertTrue($opts['execute']);
        $this->assertTrue($opts['confirm']);
        $this->assertSame('sftp', $opts['transport']);
        $this->assertFalse($opts['dry_run']);
    }

    public function testExampleConfigLoadsMultiSiteProfiles(): void
    {
        $loader = new ConfigLoader(dirname(__DIR__, 3));
        $najdisi = $loader->getProfile('najdisi-test');
        $grafia = $loader->getProfile('grafia-test');

        $this->assertSame('najdisi', $najdisi->site());
        $this->assertSame('revoluce.org', $najdisi->remoteRoot());
        $this->assertSame('grafia', $grafia->site());
        $this->assertArrayHasKey('_www_na_logs/.htaccess', $najdisi->pathRules()->denyFiles());
        $this->assertArrayHasKey('_www_gr_logs/.htaccess', $grafia->pathRules()->denyFiles());
        $this->assertSame('najdisi-test', $loader->defaultProfileId());
    }

    public function testSftpTransportImplementsInterface(): void
    {
        $transport = new SftpTransport('host', 'user', 'pass', 'revoluce.org');
        $this->assertInstanceOf(TransportInterface::class, $transport);
    }
}
