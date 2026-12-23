<?php
declare(strict_types=1);

namespace Test\Unit\Events\Document;

use Events\Model\Entity\Document;
use Events\Service\Document\DocumentFile;
use PHPUnit\Framework\TestCase;

/** H2c (#332): hlavičky pro zobrazení a stažení dokumentu. */
final class DocumentFileTest extends TestCase {

    private function document(?string $filename, ?string $mimetype): Document {
        return (new Document())->setDocumentFilename($filename)->setDocumentMimetype($mimetype)->setContent('x');
    }

    public function testPdfSeZobraziInline(): void {
        $h = DocumentFile::headers($this->document('cv.pdf', 'application/pdf'), false);
        $this->assertSame('application/pdf', $h['Content-Type']);
        $this->assertStringStartsWith('inline;', $h['Content-Disposition']);
        $this->assertSame('nosniff', $h['X-Content-Type-Options']);
    }

    public function testStahnoutVynutiAttachment(): void {
        $h = DocumentFile::headers($this->document('cv.pdf', 'application/pdf'), true);
        $this->assertStringStartsWith('attachment;', $h['Content-Disposition']);
    }

    public function testDocxSeVzdyStahne(): void {
        $h = DocumentFile::headers($this->document('dopis.docx',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document'), false);
        $this->assertStringStartsWith('attachment;', $h['Content-Disposition']);
    }

    public function testJmenoSDiakritikou(): void {
        $h = DocumentFile::headers($this->document('Životopis Nováková.pdf', 'application/pdf'), false);
        $this->assertStringContainsString("filename*=UTF-8''" . rawurlencode('Životopis Nováková.pdf'), $h['Content-Disposition']);
        $this->assertStringNotContainsString('"Ž', $h['Content-Disposition']);
    }

    public function testChybejiciUdaje(): void {
        $h = DocumentFile::headers($this->document(null, null), false);
        $this->assertSame('application/octet-stream', $h['Content-Type']);
        $this->assertStringStartsWith('attachment; filename="soubor"', $h['Content-Disposition']);
    }

    public function testAsciiJmenoBezNebezpecnychZnaku(): void {
        $this->assertSame('a_b.pdf', DocumentFile::asciiFilename('a"; b.pdf'));
    }
}
