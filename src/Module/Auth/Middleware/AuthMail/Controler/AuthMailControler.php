<?php

namespace Auth\Middleware\AuthMail\Controler;

use Events\Service\Document\DocumentFile;
use Firewall\Middleware\AuthMailAccess\AuthMailAccess;
use Firewall\Middleware\AuthMailAccess\AuthMailAccessPolicy;
use FrontControler\FrontControlerAbstract;
use Mail\TestMode\MailCaptureStore;
use Mail\TestMode\MailMailbox;
use Mail\TestMode\MailMailboxes;
use Mail\TestMode\MailTestConfig;
use Mail\TestMode\MailTestException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Status\Model\Enum\FlashSeverityEnum;

/**
 * #201: stránka /authmail – odeslání testovacího e-mailu při přípravě HTML e-mailů auth (registrace, heslo…),
 * aby šlo ověřit zobrazení v reálných poštovních klientech dřív, než se šablona použije.
 * Přístup hlídá AuthMailAccess: operátor (role build_operator / global_build_operator),
 * při zapnutém testovacím režimu i účet testera (jen čtení a označení přečtení).
 * E-mail posílá RegistrationControler::testMail. Kampaně jsou na /sendmail.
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
            . '<p><a href="authmail/schranky">Schránky zachycených zpráv</a></p>'
            . ($this->isOperator($request)
                ? '<form method="POST" action="authmail/v1/testmail">'
                    . '<p><label>key1 <input name="key1"></label></p>'
                    . '<p><label>key2 <input name="key2"></label></p>'
                    . '<p><button type="submit">Odeslat testovací e-mail</button></p>'
                    . '</form>'
                    . '<form method="POST" action="authmail/logout"><p><button type="submit">Odhlásit</button></p></form>'
                : '<p>Účet testera smí schránky číst a označit zprávu za přečtenou. Mazání a odeslání testovacího e-mailu patří operátorovi.</p>')
            . '</body></html>';
        return $this->createStringOKResponse($html)->withHeader('Cache-Control', 'no-store');
    }

    /** Rozcestník: schránky podle adres příjemců s počtem nepřečtených zpráv. */
    public function mailboxes(ServerRequestInterface $request): ResponseInterface {
        $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
        $rows = '';
        foreach ($this->mailboxList()->all() as $mailbox) {
            $unread = $mailbox->unreadCount();
            $label = '<a href="authmail/schranky/' . $e($mailbox->key) . '">' . $e($mailbox->label()) . '</a>';
            $rows .= '<tr>'
                . '<td>' . ($unread > 0 ? '<strong>' . $label . '</strong>' : $label) . '</td>'
                . '<td>' . ($unread > 0 ? '<strong>' . $unread . '</strong>' : '0') . '</td>'
                . '<td>' . $mailbox->count() . '</td>'
                . '<td>' . $e($mailbox->messages[0]['savedAt'] ?? '') . '</td>'
                . '</tr>';
        }
        $html = $this->pageStart($request, 'Schránky zachycených zpráv')
            . $this->testModeBanner()
            . '<h1>Schránky zachycených zpráv</h1>'
            . $this->flashesHtml()
            . '<p>Každá adresa příjemce (To, CC i BCC) má vlastní schránku. Zpráva pro více příjemců je ve schránce každého z nich. '
            . 'Zprávy nejsou v document root a přílohy jdou stáhnout jen po přihlášení operátora.</p>'
            . '<table border="1" cellpadding="6" cellspacing="0"><thead><tr>'
            . '<th>Schránka</th><th>Nepřečtené</th><th>Celkem</th><th>Poslední zpráva</th></tr></thead><tbody>'
            . ($rows !== '' ? $rows : '<tr><td colspan="4">Žádné zachycené zprávy.</td></tr>')
            . '</tbody></table>'
            . ($this->isOperator($request)
                ? '<form method="POST" action="authmail/v1/schranka/smazat-vse" style="margin-top:1em;">'
                    . '<button type="submit">Smazat všechny zachycené zprávy</button></form>'
                : '')
            . '<p><a href="authmail">Zpět na /authmail</a></p>'
            . '</body></html>';
        return $this->createStringOKResponse($html)->withHeader('Cache-Control', 'no-store');
    }

    /** Dřívější adresa společné schránky. */
    public function mailboxesRedirect(ServerRequestInterface $request): ResponseInterface {
        return $this->createResponseRedirectSeeOther($request, 'authmail/schranky');
    }

    public function mailbox(ServerRequestInterface $request, $mailbox): ResponseInterface {
        $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
        $box = $this->mailboxList()->get((string) $mailbox);
        if ($box === null) {
            return $this->mailboxNotFound($request, 'Schránka neexistuje nebo v ní už není žádná zpráva.');
        }
        $rows = '';
        foreach ($box->messages as $item) {
            $id = (string) ($item['id'] ?? '');
            $link = '<a href="authmail/schranky/' . $e($box->key) . '/' . $e($id) . '">' . $e($this->subject($item)) . '</a>';
            $rows .= '<tr>'
                . '<td>' . $this->readForm($box, $item, 'seznam') . '</td>'
                . '<td>' . $e($item['savedAt'] ?? '') . '</td>'
                . '<td>' . ($item['read'] ? $link : '<strong>' . $link . '</strong>') . '</td>'
                . '<td>' . $e($this->formatPairs($item['to'] ?? [])) . '</td>'
                . '<td>' . $e($item['mode'] ?? '') . ' / ' . $e($item['status'] ?? '') . '</td>'
                . '</tr>';
        }
        $html = $this->pageStart($request, 'Schránka ' . $box->label())
            . $this->testModeBanner()
            . '<p><a href="authmail/schranky">Zpět na schránky</a></p>'
            . '<h1>Schránka: ' . $e($box->label()) . '</h1>'
            . $this->flashesHtml()
            . '<p>Nepřečtené: <strong>' . $box->unreadCount() . '</strong> z ' . $box->count() . '. '
            . 'Otevření zprávy stav nemění, platí jen zaškrtnutí „zpráva přečtena“ v této schránce.</p>'
            . '<table border="1" cellpadding="6" cellspacing="0"><thead><tr>'
            . '<th>Přečteno</th><th>Čas</th><th>Předmět</th><th>Původní To</th><th>Režim</th></tr></thead><tbody>'
            . $rows . '</tbody></table>'
            . '</body></html>';
        return $this->createStringOKResponse($html)->withHeader('Cache-Control', 'no-store');
    }

    public function mailboxMessage(ServerRequestInterface $request, $mailbox, $id): ResponseInterface {
        $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
        $id = (string) $id;
        $store = $this->store();
        $box = $this->mailboxList()->get((string) $mailbox);
        $meta = $box?->message($id);
        if ($meta === null) {
            return $this->mailboxNotFound($request, 'Zpráva v této schránce neexistuje.');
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
        $html = $this->pageStart($request, $this->subject($meta))
            . $this->testModeBanner()
            . '<p><a href="authmail/schranky">Schránky</a> / <a href="authmail/schranky/' . $e($box->key) . '">' . $e($box->label()) . '</a></p>'
            . '<h1>' . $e($this->subject($meta)) . '</h1>'
            . $this->flashesHtml()
            . $this->readForm($box, $meta, 'zprava')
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
            . ($this->isOperator($request)
                ? '<form method="POST" action="authmail/v1/schranka/' . $e($id) . '/smazat">'
                    . '<input type="hidden" name="schranka" value="' . $e($box->key) . '">'
                    . '<button type="submit">Smazat tuto zprávu ze všech schránek</button></form>'
                : '')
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

    /** Stav přečtení určuje jen odeslaný checkbox; nezaškrtnutý prohlížeč neposílá. */
    public function mailboxRead(ServerRequestInterface $request, $mailbox, $id): ResponseInterface {
        $body = (array) $request->getParsedBody();
        $read = isset($body['precteno']);
        try {
            if (!$this->mailboxList()->setRead((string) $mailbox, (string) $id, $read)) {
                $this->addFlashMessage('Zpráva v této schránce neexistuje.', FlashSeverityEnum::WARNING);
                return $this->createResponseRedirectSeeOther($request, 'authmail/schranky');
            }
            $this->addFlashMessage($read ? 'Zpráva označena jako přečtená.' : 'Zpráva označena jako nepřečtená.');
        } catch (MailTestException $e) {
            $this->addFlashMessage($e->getMessage(), FlashSeverityEnum::WARNING);
        }
        return $this->createResponseRedirectSeeOther($request, 'authmail/schranky/' . $mailbox
            . (($body['zpet'] ?? '') === 'zprava' ? '/' . $id : ''));
    }

    public function mailboxDelete(ServerRequestInterface $request, $id): ResponseInterface {
        $this->store()->delete((string) $id);
        $this->addFlashMessage('Zachycená zpráva smazána ze všech schránek.');
        $key = (string) (((array) $request->getParsedBody())['schranka'] ?? '');
        $box = $this->mailboxList()->get($key);
        return $this->createResponseRedirectSeeOther($request, 'authmail/schranky' . ($box !== null ? '/' . $box->key : ''));
    }

    public function mailboxDeleteAll(ServerRequestInterface $request): ResponseInterface {
        $this->store()->deleteAll();
        $this->addFlashMessage('Všechny zachycené zprávy smazány.');
        return $this->createResponseRedirectSeeOther($request, 'authmail/schranky');
    }

    protected function store(): MailCaptureStore {
        return MailCaptureStore::fromConfig(MailTestConfig::fromLocalFile());
    }

    /** Operátor (výchozí, i bez atributu z testů kontroleru). Tester vidí schránky bez mazání a testmailu. */
    private function isOperator(ServerRequestInterface $request): bool {
        return $request->getAttribute(AuthMailAccess::ACCESS_ATTRIBUTE) !== AuthMailAccessPolicy::ACCESS_TESTER;
    }

    private function mailboxList(): MailMailboxes {
        return new MailMailboxes($this->store());
    }

    /** @param array<string, mixed> $message */
    private function readForm(MailMailbox $mailbox, array $message, string $back): string {
        $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
        return '<form method="POST" action="authmail/v1/schranky/' . $e($mailbox->key) . '/' . $e($message['id'] ?? '') . '/precteno">'
            . '<input type="hidden" name="zpet" value="' . $e($back) . '">'
            . '<label><input type="checkbox" name="precteno" value="1" autocomplete="off"' . ($message['read'] ? ' checked' : '')
            . ' onchange="this.form.submit()"> zpráva přečtena</label>'
            . '<noscript> <button type="submit">Uložit</button></noscript></form>';
    }

    private function mailboxNotFound(ServerRequestInterface $request, string $message): ResponseInterface {
        return $this->createStringOKResponse($this->pageStart($request, 'Nenalezeno')
            . '<p>' . htmlspecialchars($message, ENT_QUOTES) . '</p>'
            . '<p><a href="authmail/schranky">Zpět na schránky</a></p></body></html>')
            ->withStatus(404)->withHeader('Cache-Control', 'no-store');
    }

    /** @param array<string, mixed> $message */
    private function subject(array $message): string {
        $subject = trim((string) ($message['subject'] ?? ''));
        return $subject === '' ? '(bez předmětu)' : $subject;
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
