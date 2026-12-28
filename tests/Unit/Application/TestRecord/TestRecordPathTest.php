<?php
declare(strict_types=1);

namespace Test\Unit\Application\TestRecord;

use Application\TestRecord\TestRecordPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** T3: cesty v záznamu testu bez tokenů a bez query stringu. */
final class TestRecordPathTest extends TestCase
{
    public static function paths(): array
    {
        return [
            'přihlašovací odkaz' => ['/auth/v1/loginlink/0123456789abcdef0123456789abcdef', '/auth/v1/loginlink/:token'],
            'potvrzení registrace' => ['/sub/auth/v1/confirm/5f1a2b3c4d5e6', '/sub/auth/v1/confirm/:token'],
            'heslo' => ['/auth/v1/setpassword/abc?x=1', '/auth/v1/setpassword/:token'],
            'kartička' => ['https://revoluce.org/auth/v1/staff/card/Zx9_-abc', '/auth/v1/staff/card/:token'],
            'promítání' => ['/events/v1/lottery/display/klic123/state', '/events/v1/lottery/display/:token/state'],
            'rezervace' => ['/events/v1/reservation/manage/tok/cancel', '/events/v1/reservation/manage/:token/cancel'],
            'query pryč' => ['/web/v1/page/item/abc?heslo=tajne', '/web/v1/page/item/abc'],
            'vstupenka zůstává' => ['/events/v1/scan/ABC123DEF456', '/events/v1/scan/ABC123DEF456'],
            'login v cestě zůstává' => ['/events/v1/visitorprofile/sim_navstevnik_001/document/5', '/events/v1/visitorprofile/sim_navstevnik_001/document/5'],
        ];
    }

    #[DataProvider('paths')]
    public function testMask(string $in, string $expected): void
    {
        $this->assertSame($expected, TestRecordPath::mask($in));
    }
}
