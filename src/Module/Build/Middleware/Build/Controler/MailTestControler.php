<?php

namespace Build\Middleware\Build\Controler;

use Mail\MailSettings;
use Mail\MessageFactory\HtmlMessage;
use Pes\Mail\Assembly;
use Pes\Mail\Assembly\Content;
use Pes\Mail\MailInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * #201: testovací e-mail – přesunuto z auth/v1/testmail (bylo bez přihlášení) do Build panelu,
 * kde ho chrání stejný přístup jako ostatní akce /build (ADR 003). Příjemci z MailSettings ('testmail.to').
 */
class MailTestControler extends BuildControlerAbstract {

    public function testMail(ServerRequestInterface $request) {
        $settings = MailSettings::fromConfiguration();
        /** @var HtmlMessage $messageFactory */
        $messageFactory = $this->container->get(HtmlMessage::class);
        $body = $messageFactory->create(__DIR__ . '/Messages/testmail.php', [
            'data_logo_grafia' => $settings->logoDataUri('grafia'),
            'sentAt' => date('j. n. Y H:i:s'),
            'host' => $request->getUri()->getHost(),
        ]);
        $party = $settings->addRecipients($settings->party('testmail'), 'to', 'testmail.to');
        try {
            /** @var MailInterface $mail */
            $mail = $this->container->get(MailInterface::class);
            $mail->mail((new Assembly())
                ->setContent((new Content())->setSubject('Veletrh práce a vzdělávání - TEST mail.')->setHtml($body))
                ->setParty($party));
            $html = '<p>Testovací e-mail odeslán (příjemci: skupina <code>testmail.to</code> v MailSettings).</p>';
        } catch (\Throwable $e) {
            $html = '<p style="color: #b00;">Testovací e-mail se nepodařilo odeslat: '
                . htmlspecialchars($e->getMessage(), ENT_QUOTES) . '</p>';
        }
        return $this->createHtmlReportResponse($html);
    }
}
