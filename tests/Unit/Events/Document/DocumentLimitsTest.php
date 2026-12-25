<?php
declare(strict_types=1);

namespace Test\Unit\Events\Document;

use Events\Service\Document\DocumentLimits;
use PHPUnit\Framework\TestCase;

/** H2c (#332): limity počtu dokumentů a nabízené typy. */
final class DocumentLimitsTest extends TestCase {

    public function testPrvniZivotopisSePrida(): void {
        $this->assertSame(DocumentLimits::ADD, DocumentLimits::check([], 'cv', 'Životopis', 1, 5)['action']);
    }

    public function testDruhyZivotopisVymeniPrvni(): void {
        $this->assertSame(DocumentLimits::REPLACE, DocumentLimits::check(['cv', 'letter'], 'cv', 'Životopis', 1, 5)['action']);
    }

    public function testVymenaJdeIPriPlnemLimitu(): void {
        $this->assertSame(DocumentLimits::REPLACE,
                DocumentLimits::check(['cv', 'letter', 'other', 'other', 'other'], 'cv', 'Životopis', 1, 5)['action']);
    }

    public function testCelkovyLimit(): void {
        $r = DocumentLimits::check(['cv', 'letter', 'other', 'other', 'certificate'], 'reference', 'Reference', null, 5);
        $this->assertSame(DocumentLimits::DENY, $r['action']);
        $this->assertStringContainsString('Nejvýše 5 souborů', (string) $r['message']);
    }

    public function testLimitTypuVetsiNezJedna(): void {
        $r = DocumentLimits::check(['certificate', 'certificate'], 'certificate', 'Certifikát', 2, 5);
        $this->assertSame(DocumentLimits::DENY, $r['action']);
        $this->assertSame('Certifikát: nejvýše 2 soubory.', $r['message']);
    }

    public function testBezLimituTypuPodCelkovym(): void {
        $this->assertSame(DocumentLimits::ADD, DocumentLimits::check(['other', 'other'], 'other', 'Jiný', null, 5)['action']);
    }

    public function testCanAddMore(): void {
        $this->assertTrue(DocumentLimits::canAddMore(4, 5));
        $this->assertFalse(DocumentLimits::canAddMore(5, 5));
    }

    public function testNabizeneTypy(): void {
        $types = [
            'cv' => ['offer_always' => 1, 'selectable' => 0],
            'letter' => ['offer_always' => '1', 'selectable' => '0'],
            'certificate' => ['offer_always' => 0, 'selectable' => 1],
            'hidden' => ['offer_always' => 0, 'selectable' => 0],
        ];
        $this->assertSame(['always' => ['cv', 'letter'], 'selectable' => ['certificate']], DocumentLimits::offeredTypes($types));
    }
}
