<?php

namespace Events\Service\Stand;

use Mail\MailSettings;
use Mail\MessageFactory\HtmlMessage;
use Pes\Mail\Assembly;
use Pes\Mail\Assembly\Content;
use Pes\Mail\Assembly\StringAttachment;
use Pes\Mail\MailInterface;

/**
 * B3 (#259): e-maily zástupci firmy na jeho žádost – kontakt ze stánku (údaje, poznámka, hodnocení, pozice, přílohy)
 * a seznam kontaktů (CSV v příloze). Adresa = e-mail přihlášeného zástupce z registrace, odesílatel z MailSettings.
 */
class StandMailer {

    private const MESSAGES = __DIR__ . '/../../Middleware/Events/Controler/Messages/';
    private const SUBJECT_PREFIX = 'Veletrh práce a vzdělávání - ';

    public function __construct(private MailInterface $mail, private HtmlMessage $messageFactory, private MailSettings $settings) {
    }

    /**
     * @param list<array{name: string, content: string}> $files
     */
    public function send(string $email, string $title, string $bodyHtml, array $files = []): void {
        $body = $this->messageFactory->create(self::MESSAGES . 'stanek.php', [
            'data_logo_grafia' => $this->settings->logoDataUri('grafia'),
            'title' => $title,
            'bodyHtml' => $bodyHtml,
        ]);
        $content = (new Content())->setSubject(self::SUBJECT_PREFIX . $title . '.')->setHtml($body);
        if ($files) {
            $content->setAttachments(array_map(fn($f) => (new StringAttachment())->setStringAttachment($f['content'])->setAltText($f['name']), $files));
        }
        $this->mail->mail((new Assembly())->setContent($content)->setParty($this->settings->party('info')->addTo($email, $email)));
    }
}
