<?php

namespace Auth\Middleware\AuthMail\Controler;

use Events\Service\Document\DocumentFile;
use FrontControler\FrontControlerAbstract;
use Mail\TestMode\MailCaptureStore;
use Mail\TestMode\MailTestConfig;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * #201: stránka /authmail – odeslání testovacího e-mailu při přípravě HTML e-mailů auth (registrace, heslo…),
 * aby šlo ověřit zobrazení v reálných poštovních klientech dřív, než se šablona použije.
 * Přístup hlídá OperatorAccess (OperatorArea::authMail), e-mail posílá RegistrationControler::testMail.
 * Schránka zachycených zpráv je jen za stejným přístupem.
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
            . $this->testModeBanner()
            . '<h1>Testovací e-maily auth</h1>'
            . $flashes
            . '<p>Odešle šablonu <code>Auth/Middleware/Login/Controler/Messages/testmail.php</code> příjemcům ze skupiny '
            . '<code>testmail.to</code> (MailSettings) – pro kontrolu HTML e-mailu v poštovních klientech.</p>'
            . '<p><a href="authmail/schranka">Schránka zachycených zpráv</a></p>'
            . '<form method="POST" action="authmail/v1/testmail">'
            . '<p><label>key1 <input name="key1"></label></p>'
            . '<p><label>key2 <input name="key2"></label></p>'
            . '<p><button type="submit">Odeslat testovací e-mail</button></p>'
            . '</form>'
            . '<form method="POST" action="authmail/logout"><p><button type="submit">Odhlásit</button></p></form>'
            . '</body></html>';
        return $this->createStringOKResponse($html)->withHeader('Cache-Control', 'no-store');
    }

    public function mailbox(ServerRequestInterface $request): ResponseInterface {
        $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
        $store = $this->store();
        $rows = '';
        foreach ($store->list() as $item) {
            $id = (string) ($item['id'] ?? '');
            $to = $this->formatPairs($item['to'] ?? []);
            $status = (string) ($item['status'] ?? '');
            $rows .= '<tr>'
                . '<td>' . $e($item['savedAt'] ?? '') . '</td>'
                . '<td><a href="authmail/schranka/' . $e($id) . '">' . $e($item['subject'] ?? '') . '</a></td>'
                . '<td>' . $e($to) . '</td>'
                . '<td>' . $e($item['mode'] ?? '') . ' / ' . $e($status) . '</td>'
                . '</tr>';
        }
        if ($rows === '') {
            $rows = '<tr><td colspan="4">Žádné zachycené zprávy.</td></tr>';
        }
        $html = $this->pageStart($request, 'Schránka zachycených zpráv')
            . $this->testModeBanner()
            . '<h1>Schránka zachycených zpráv</h1>'
            . $this->flashesHtml()
            . '<p>Zprávy z testovacího režimu. Nejsou v document root a přílohy jdou stáhnout jen po přihlášení operátora.</p>'
            . '<table border="1" cellpadding="6" cellspacing="0"><thead><tr>'
            . '<th>Čas</th><th>Předmět</th><th>Původní To</th><th>Režim</th></tr></thead><tbody>'
            . $rows . '</tbody></table>'
            . '<form method="POST" action="authmail/v1/schranka/smazat-vse" style="margin-top:1em;">'
            . '<button type="submit">Smazat všechny zachycené zprávy</button></form>'
            . '<p><a href="authmail">Zpět na /authmail</a></p>'
            . '</body></html>';
        return $this->createStringOKResponse($html)->withHeader('Cache-Control', 'no-store');
    }

    public function mailboxMessage(ServerRequestInterface $request, $id): ResponseInterface {
        $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
        $id = (string) $id;
        $store = $this->store();
        $meta = $store->get($id);
        if ($meta === null) {
            return $this->createStringOKResponse($this->pageStart($request, 'Zpráva nenalezena')
                . '<p>Zpráva neexistuje.</p><p><a href="authmail/schranka">Zpět</a></p></body></html>')
                ->withStatus(404);
        }
        $htmlBody = $store->html($id) ?? '';
        $attachments = '';
        foreach ($meta['attachments'] ?? [] as $attachment) {
            $index = (int) ($attachment['index'] ?? 0);
            $attachments .= '<li><a href="authmail/schranka/' . $e($id) . '/priloha/' . $index . '">'
                . $e($attachment['name'] ?? 'priloha') . '</a> (' . (int) ($attachment['size'] ?? 0) . ' B)</li>';
        }
        if ($attachments === '') {
            $attachments = '<li>žádné</li>';
        }
        $reason = (string) ($meta['refuseReason'] ?? '');
        $html = $this->pageStart($request, (string) ($meta['subject'] ?? 'Zpráva'))
            . $this->testModeBanner()
            . '<p><a href="authmail/schranka">Zpět na seznam</a></p>'
            . '<h1>' . $e($meta['subject'] ?? '') . '</h1>'
            . '<p>Čas: ' . $e($meta['savedAt'] ?? '') . '<br>'
            . 'Stav: ' . $e($meta['status'] ?? '') . ($reason !== '' ? ' – ' . $e($reason) : '') . '<br>'
            . 'From: ' . $e($this->formatPairs(isset($meta['from'][0]) ? [$meta['from']] : [])) . '<br>'
            . 'To: ' . $e($this->formatPairs($meta['to'] ?? [])) . '<br>'
            . 'CC: ' . $e($this->formatPairs($meta['cc'] ?? [])) . '<br>'
            . 'BCC: ' . $e($this->formatPairs($meta['bcc'] ?? [])) . '<br>'
            . 'Reply-To: ' . $e($this->formatPairs($meta['replyTo'] ?? [])) . '</p>'
            . '<h2>HTML náhled</h2>'
            . '<iframe sandbox="" referrerpolicy="no-referrer" style="width:100%;min-height:360px;border:1px solid #ccc;"'
            . ' src="authmail/schranka/' . $e($id) . '/html"></iframe>'
            . '<h2>Zdroj HTML</h2>'
            . '<pre style="white-space:pre-wrap;border:1px solid #ccc;padding:8px;">' . $e($htmlBody) . '</pre>'
            . '<h2>Přílohy</h2><ul>' . $attachments . '</ul>'
            . '<form method="POST" action="authmail/v1/schranka/' . $e($id) . '/smazat">'
            . '<button type="submit">Smazat tuto zprávu</button></form>'
            . '</body></html>';
        return $this->createStringOKResponse($html)->withHeader('Cache-Control', 'no-store');
    }

    public function mailboxHtml(ServerRequestInterface $request, $id): ResponseInterface {
        $html = $this->store()->html((string) $id);
        if ($html === null) {
            return $this->createStringOKResponse('Zpráva neexistuje.')->withStatus(404);
        }
        $preview = MailCaptureStore::previewHtml($html);
        return $this->createStringOKResponse($preview)
            ->withHeader('Content-Type', 'text/html; charset=UTF-8')
            ->withHeader('Content-Security-Policy', "default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox")
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('Referrer-Policy', 'no-referrer');
    }

    public function mailboxAttachment(ServerRequestInterface $request, $id, $index): ResponseInterface {
        $file = $this->store()->attachment((string) $id, (int) $index);
        if ($file === null) {
            return $this->createStringOKResponse('Příloha neexistuje.')->withStatus(404);
        }
        $name = $file['name'];
        return $this->createStringOKResponse($file['bytes'])
            ->withHeader('Content-Type', 'application/octet-stream')
            ->withHeader('Content-Disposition', 'attachment; filename="' . DocumentFile::asciiFilename($name)
                . '"; filename*=UTF-8\'\'' . rawurlencode($name))
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Cache-Control', 'private, no-store');
    }

    public function mailboxDelete(ServerRequestInterface $request, $id): ResponseInterface {
        $this->store()->delete((string) $id);
        $this->addFlashMessage('Zachycená zpráva smazána.');
        return $this->createResponseRedirectSeeOther($request, 'authmail/schranka');
    }

    public function mailboxDeleteAll(ServerRequestInterface $request): ResponseInterface {
        $this->store()->deleteAll();
        $this->addFlashMessage('Všechny zachycené zprávy smazány.');
        return $this->createResponseRedirectSeeOther($request, 'authmail/schranka');
    }

    private function store(): MailCaptureStore {
        return MailCaptureStore::fromConfig(MailTestConfig::fromLocalFile());
    }

    private function testModeBanner(): string {
        try {
            $config = MailTestConfig::fromLocalFile();
        } catch (\Throwable $e) {
            return '<div role="alert" style="background:#856404;color:#fff;padding:10px;margin-bottom:1em;">'
                . 'Testovací režim pošty: chyba ConfigurationMail.local.php. Zpráva nesmí odejít příjemci z databáze.</div>';
        }
        if (!$config->isEnabled()) {
            return '<p>Testovací režim pošty je vypnutý. Zapíná se jen souborem ConfigurationMail.local.php na testovací kopii.</p>';
        }
        $label = htmlspecialchars($config->statusLabel(), ENT_QUOTES);
        return '<div role="alert" style="background:#856404;color:#fff;padding:10px;margin-bottom:1em;">'
            . '<strong>Testovací režim pošty: ' . $label . '.</strong> '
            . 'Zpráva neodešla příjemci z databáze.</div>';
    }

    private function pageStart(ServerRequestInterface $request, string $title): string {
        $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
        return '<!DOCTYPE html><html lang="cs"><head><meta charset="UTF-8">'
            . '<base href="' . $e($this->getBasePath($request)) . '">'
            . '<title>' . $e($title) . '</title></head><body style="font-family: sans-serif; margin: 2em;">';
    }

    private function flashesHtml(): string {
        $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
        $html = '';
        foreach ($this->flashMessages() as $flash) {
            $html .= '<p><strong>' . $e($flash['message'] ?? '') . '</strong></p>';
        }
        return $html;
    }

    /** @param mixed $pairs */
    private function formatPairs($pairs): string {
        if (!is_array($pairs) || $pairs === []) {
            return '—';
        }
        $out = [];
        foreach ($pairs as $pair) {
            if (!is_array($pair)) {
                continue;
            }
            $out[] = (string) ($pair[0] ?? '');
        }
        return $out === [] ? '—' : implode(', ', $out);
    }

    private function flashMessages(): array {
        try {
            return $this->statusFlashRepo->get()?->getMessages() ?? [];
        } catch (\Throwable $e) {
            return [];
        }
    }
}
