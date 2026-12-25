<?php
namespace Events\Service\Document;

use Events\Model\Entity\DocumentInterface;

/**
 * H2c (#332): hlavičky odpovědi se souborem dokumentu (zobrazení v prohlížeči nebo stažení).
 * Zobrazit (inline) jde jen PDF a čistý text, ostatní typy se vždy stáhnou.
 */
final class DocumentFile {

    public const INLINE_MIMETYPES = ['application/pdf', 'text/plain'];

    /** @return array<string, string> */
    public static function headers(DocumentInterface $document, bool $download): array {
        $mimetype = trim((string) $document->getDocumentMimetype());
        if ($mimetype === '') {
            $mimetype = 'application/octet-stream';
        }
        $inline = !$download && in_array(strtolower($mimetype), self::INLINE_MIMETYPES, true);
        $filename = trim((string) $document->getDocumentFilename());
        if ($filename === '') {
            $filename = 'soubor';
        }
        return [
            'Content-Type' => $mimetype,
            'Content-Disposition' => ($inline ? 'inline' : 'attachment')
                    . '; filename="' . self::asciiFilename($filename) . '"; filename*=UTF-8\'\'' . rawurlencode($filename),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];
    }

    /** Náhradní jméno pro starší prohlížeče: bez diakritiky, jen bezpečné znaky. */
    public static function asciiFilename(string $filename): string {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $filename);
        $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $ascii === false ? '' : $ascii);
        $ascii = trim((string) $ascii, '_');
        return $ascii === '' ? 'soubor' : $ascii;
    }
}
