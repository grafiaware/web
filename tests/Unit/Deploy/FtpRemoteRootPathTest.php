<?php

declare(strict_types=1);

namespace Test\Unit\Deploy;

use Deploy\Transport\FtpRemoteRootPath;
use PHPUnit\Framework\TestCase;

final class FtpRemoteRootPathTest extends TestCase
{
    public function testRelativeRootPrefersNameThenAbsoluteThenPwdJoin(): void
    {
        $this->assertSame(
            ['revoluce.org', '/revoluce.org', '/home/u/revoluce.org'],
            FtpRemoteRootPath::chdirCandidates('revoluce.org', '/home/u'),
        );
    }

    public function testAbsoluteRootPrefersSlashThenRelativeThenPwdJoin(): void
    {
        $this->assertSame(
            ['/revoluce.org', 'revoluce.org', '/var/www/revoluce.org'],
            FtpRemoteRootPath::chdirCandidates('/revoluce.org', '/var/www'),
        );
    }

    public function testLeadingSlashIsPreservedAsAbsoluteCandidate(): void
    {
        $candidates = FtpRemoteRootPath::chdirCandidates('/revoluce.org', '/');
        $this->assertSame('/revoluce.org', $candidates[0]);
        $this->assertContains('revoluce.org', $candidates);
    }

    public function testDotMeansStayInLoginCwd(): void
    {
        $this->assertSame([], FtpRemoteRootPath::chdirCandidates('.', '/home/u'));
        $this->assertSame([], FtpRemoteRootPath::chdirCandidates('  ', null));
    }

    public function testWhitespaceTrimmedAndBackslashesNormalized(): void
    {
        $this->assertSame(
            ['revoluce.org', '/revoluce.org'],
            FtpRemoteRootPath::chdirCandidates("  revoluce.org\n", null),
        );
        $this->assertSame(
            ['domains/revoluce.org', '/domains/revoluce.org'],
            FtpRemoteRootPath::chdirCandidates('domains\\revoluce.org', null),
        );
    }

    public function testPwdRootJoinDoesNotDuplicateSlash(): void
    {
        $this->assertSame(
            ['revoluce.org', '/revoluce.org'],
            FtpRemoteRootPath::chdirCandidates('revoluce.org', '/'),
        );
    }

    public function testDisplayName(): void
    {
        $this->assertSame('revoluce.org', FtpRemoteRootPath::displayName('/revoluce.org/'));
        $this->assertSame('.', FtpRemoteRootPath::displayName('.'));
        $this->assertSame('', FtpRemoteRootPath::displayName('  '));
    }
}
