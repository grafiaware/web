<?php

namespace Events\Service\Company;

use Mail\MailSettings;
use Mail\MessageFactory\HtmlMessage;
use Pes\Mail\Assembly;
use Pes\Mail\Assembly\Content;
use Pes\Mail\MailInterface;

/**
 * #188: e-mail „registrace dokončena“ zástupci firmy po přiřazení k firmě.
 *
 * Dřív CompanyControler volal HTTP požadavkem vlastní web (auth/v1/mailCompletRegistrationRepre): v Dockeru adresa
 * z požadavku nemusí být z kontejneru dosažitelná a odpověď (přesměrování na stránku) se brala jako úspěch –
 * hláška „odeslán“, e-mail nepřišel. Teď se posílá přímo, adresa z registrace (auth), odesílatel z MailSettings.
 */
class RepresentativeMailer {

    private const MESSAGES = __DIR__ . '/../../Middleware/Events/Controler/Messages/';
    private const SENDER = 'info';

    public function __construct(
        private MailInterface $mail,
        private HtmlMessage $messageFactory,
        private MailSettings $settings,
    ) {
    }

    public function sendRegistrationCompleted(string $email, string $loginName, string $companyName): void {
        $body = $this->messageFactory->create(self::MESSAGES . 'dokonceni-registrace-zastupce.php', [
            'data_logo_grafia' => $this->settings->logoDataUri('grafia'),
            'companyName' => $companyName,
        ]);
        $this->mail->mail((new Assembly())
            ->setContent((new Content())->setSubject('Veletrh práce a vzdělávání - Registrace dokončena.')->setHtml($body))
            ->setParty($this->settings->party(self::SENDER)->addTo($email, $loginName)));
    }
}
