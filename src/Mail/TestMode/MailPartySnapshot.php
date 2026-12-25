<?php

namespace Mail\TestMode;

use Pes\Mail\Assembly\Attachment;
use Pes\Mail\Assembly\Content;
use Pes\Mail\Assembly\Party;
use Pes\Mail\Assembly\StringAttachment;
use Pes\Mail\AssemblyInterface;

/**
 * Snímek Party + Content pro zachycení. Neobsahuje SMTP údaje.
 */
final class MailPartySnapshot {

    /**
     * @return array{
     *   from: list{0: string, 1: string}|array{},
     *   to: list<array{0: string, 1: string}>,
     *   cc: list<array{0: string, 1: string}>,
     *   bcc: list<array{0: string, 1: string}>,
     *   replyTo: list<array{0: string, 1: string}>,
     *   subject: string,
     *   html: string,
     *   attachments: list<array{name: string, bytes: string}>
     * }
     */
    public static function fromAssembly(?AssemblyInterface $assembly): array {
        if ($assembly === null || $assembly->getParty() === null || $assembly->getContent() === null) {
            throw new MailTestException('Zachycení vyžaduje Assembly s Party a Content.');
        }
        return self::fromPartyAndContent($assembly->getParty(), $assembly->getContent());
    }

    /**
     * @return array{
     *   from: array{0: string, 1: string}|array{},
     *   to: list<array{0: string, 1: string}>,
     *   cc: list<array{0: string, 1: string}>,
     *   bcc: list<array{0: string, 1: string}>,
     *   replyTo: list<array{0: string, 1: string}>,
     *   subject: string,
     *   html: string,
     *   attachments: list<array{name: string, bytes: string}>
     * }
     */
    public static function fromPartyAndContent(Party $party, Content $content): array {
        return [
            'from' => $party->getFromArray(),
            'to' => $party->getToArray(),
            'cc' => $party->getCcArray(),
            'bcc' => $party->getBccArray(),
            'replyTo' => $party->getReplyToArray(),
            'subject' => $content->getSubjectRaw(),
            'html' => $content->getHtml(),
            'attachments' => self::readAttachments($content),
        ];
    }

    /**
     * @return list<array{name: string, bytes: string}>
     */
    private static function readAttachments(Content $content): array {
        $out = [];
        foreach ($content->getAttachments() as $attachment) {
            if ($attachment instanceof StringAttachment) {
                $name = (string) $attachment->getAltText();
                $out[] = [
                    'name' => MailCaptureStore::sanitizeFilename($name !== '' ? $name : 'priloha'),
                    'bytes' => (string) $attachment->getStringAttachment(),
                ];
                continue;
            }
            if ($attachment instanceof Attachment) {
                $path = (string) $attachment->getFileName();
                if ($path === '') {
                    continue;
                }
                if (!is_readable($path) || !is_file($path)) {
                    throw new MailTestException("Přílohu nelze uložit: soubor '$path' nejde číst.");
                }
                $bytes = file_get_contents($path);
                if ($bytes === false) {
                    throw new MailTestException("Přílohu nelze uložit: soubor '$path' nejde číst.");
                }
                $alt = (string) $attachment->getAltText();
                $name = $alt !== '' ? $alt : basename($path);
                $out[] = [
                    'name' => MailCaptureStore::sanitizeFilename($name),
                    'bytes' => $bytes,
                ];
            }
        }
        return $out;
    }
}
