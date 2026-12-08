<?php

namespace Auth\Middleware\AuthMail\Controler;

use FrontControler\FrontControlerAbstract;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * #201: stránka /authmail – odeslání testovacího e-mailu při přípravě HTML e-mailů auth (registrace, heslo…),
 * aby šlo ověřit zobrazení v reálných poštovních klientech dřív, než se šablona použije.
 * Přístup hlídá OperatorAccess (OperatorArea::authMail), e-mail posílá RegistrationControler::testMail.
 */
class AuthMailControler extends FrontControlerAbstract {

    public function panel(ServerRequestInterface $request): ResponseInterface {
        $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
        $flashes = '';
        foreach ($this->flashMessages() as $flash) {
            $flashes .= '<p><strong>' . $e($flash['message'] ?? '') . '</strong></p>';
        }
        $html = '<!DOCTYPE html><html lang="cs"><head><meta charset="UTF-8">'
            . '<base href="' . $e($this->getBasePath($request)) . '">'
            . '<title>Testovací e-maily auth</title></head><body style="font-family: sans-serif; margin: 2em;">'
            . '<h1>Testovací e-maily auth</h1>'
            . $flashes
            . '<p>Odešle šablonu <code>Auth/Middleware/Login/Controler/Messages/testmail.php</code> příjemcům ze skupiny '
            . '<code>testmail.to</code> (MailSettings) – pro kontrolu HTML e-mailu v poštovních klientech.</p>'
            . '<form method="POST" action="authmail/v1/testmail">'
            . '<p><label>key1 <input name="key1"></label></p>'
            . '<p><label>key2 <input name="key2"></label></p>'
            . '<p><button type="submit">Odeslat testovací e-mail</button></p>'
            . '</form>'
            . '<form method="POST" action="authmail/logout"><p><button type="submit">Odhlásit</button></p></form>'
            . '</body></html>';
        return $this->createStringOKResponse($html);
    }

    private function flashMessages(): array {
        try {
            return $this->statusFlashRepo->get()?->getMessages() ?? [];
        } catch (\Throwable $e) {
            return [];
        }
    }
}
