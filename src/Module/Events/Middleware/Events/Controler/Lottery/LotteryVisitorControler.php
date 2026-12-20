<?php

namespace Events\Middleware\Events\Controler\Lottery;

use Access\Enum\RoleEnum;
use Application\Feature\FeatureFlags;
use Events\Service\Scan\ScanConfig;
use Auth\Service\Qr\QrImageGenerator;
use Events\Service\Lottery\AuthLookup;
use Events\Service\Lottery\LotteryMailer;
use Events\Service\Lottery\LotteryPaperService;
use Events\Service\Lottery\LotteryService;
use Events\Service\Lottery\VisitorCodeGenerator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Status\Model\Enum\FlashSeverityEnum;
use Status\Model\Repository\StatusFlashRepo;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Model\Repository\StatusSecurityRepo;

/**
 * D1 (#46): návštěvník – zapojení do losování s anketou, osobní QR kód (stránka „Můj kód“ offline, obrázek),
 * adresa skenu fotoaparátem. Zadání: docs/vp/zadani/D1.md.
 *
 * POST /events/v1/lottery/:id/join     zapojení (souhlas + anketa), e-mail s QR
 * GET  /events/v1/mycode/page          stránka Můj kód (service worker ji uloží pro offline)
 * GET  /events/v1/mycode/image         PNG s QR kódem ke stažení
 * GET  /events/v1/mycode/sw            service worker stránky Můj kód
 * GET  /events/v1/scan/:code           QR načtený fotoaparátem: obsluha → návštěvník a tlačítka, ostatní → „Ukažte kód obsluze“
 */
class LotteryVisitorControler extends LotteryControlerAbstract {

    public function __construct(
            StatusSecurityRepo $statusSecurityRepo,
            StatusFlashRepo $statusFlashRepo,
            StatusPresentationRepo $statusPresentationRepo,
            LotteryService $lotteries,
            private QrImageGenerator $qr,
            private AuthLookup $authLookup,
            private LotteryMailer $mailer,
            private LotteryPaperService $papers) {
        parent::__construct($statusSecurityRepo, $statusFlashRepo, $statusPresentationRepo, $lotteries);
    }

    public function join(ServerRequestInterface $request, $id): ResponseInterface {
        if (!$this->isVisitor()) {
            $this->addFlashMessage('Do losování se mohou zapojit jen přihlášení návštěvníci.', FlashSeverityEnum::WARNING);
            return $this->redirectSeeLastGet($request);
        }
        $login = $this->loginName();
        $lotteryId = (int) $id;
        $wasJoined = $this->lotteries->isJoined($lotteryId, $login);
        $answers = $this->param($request, 'q', []);
        $errors = $this->lotteries->join($lotteryId, $login, (bool) $this->param($request, 'consent', false), is_array($answers) ? $answers : []);
        if ($errors) {
            foreach ($errors as $error) {
                $this->addFlashMessage($error, FlashSeverityEnum::WARNING);
            }
            return $this->redirectSeeLastGet($request);
        }
        if ($wasJoined) {
            $this->addFlashMessage('Odpovědi ankety jsme uložili.', FlashSeverityEnum::SUCCESS);
            return $this->redirectSeeLastGet($request);
        }
        $this->sendJoinedMail($request, $lotteryId, $login);
        $this->addFlashMessage('Jste zapojeni do losování. Na veletrhu ukažte u vchodu svůj QR kód – uložte si ho do telefonu.', FlashSeverityEnum::SUCCESS);
        return $this->redirectSeeLastGet($request);
    }

    public function myCodePage(ServerRequestInterface $request): ResponseInterface {
        if (!$this->isVisitor()) {
            return $this->page($request, 'Můj kód', 'text.php',
                ['text' => 'Svůj QR kód pro losování uvidíte po přihlášení jako návštěvník.'], 403);
        }
        $login = $this->loginName();
        $code = $this->lotteries->codeFor($login);
        $png = $this->qr->generate($this->scanUrl($request, $code), 'Veletrh práce – losování')->getString();
        $joined = array_values(array_filter($this->lotteries->openLotteries(), fn($l) => $this->lotteries->isJoined((int) $l['id'], $login)));
        return $this->page($request, 'Můj kód', 'mycode.php', [
            'name' => $this->lotteries->displayName($login),
            'code' => $code,
            'qrDataUri' => 'data:image/png;base64,' . base64_encode($png),
            'joined' => $joined,
            'swUrl' => 'events/v1/mycode/sw',
        ])->withHeader('Cache-Control', 'private, no-cache');
    }

    /**
     * B1 (#234): „Moje vstupenka“ – QR kód návštěvníka bez vazby na losování (přepínač vp.vstupenka).
     * Stejný kód jako losování (visitor_code), stejná offline stránka; vlastní service worker v events/v1/ticket/.
     */
    public function ticketPage(ServerRequestInterface $request): ResponseInterface {
        if (!$this->isVisitor()) {
            return $this->page($request, 'Moje vstupenka', 'text.php',
                ['text' => 'Svou vstupenku (QR kód) uvidíte po přihlášení jako návštěvník.'], 403);
        }
        $login = $this->loginName();
        $code = $this->lotteries->codeFor($login);
        $scan = ScanConfig::fromConfiguration();
        $png = $this->qr->generate($this->scanUrl($request, $code), $scan->ticketTitle)->getString();
        $joined = array_values(array_filter($this->lotteries->openLotteries(), fn($l) => $this->lotteries->isJoined((int) $l['id'], $login)));
        return $this->page($request, 'Moje vstupenka', 'mycode.php', [
            'ticket' => true,
            'ticketTitle' => $scan->ticketTitle,
            'ticketText' => $scan->ticketTextMobile,
            'name' => $this->lotteries->displayName($login),
            'code' => $code,
            'qrDataUri' => 'data:image/png;base64,' . base64_encode($png),
            'joined' => $joined,
            'swUrl' => 'events/v1/ticket/sw',
            'imageUrl' => 'events/v1/ticket/image',
            'installable' => true,
            // C1 (#263): krok 2b – informace, že sken na stánku předá údaje firmě
            'consentInfo' => \Application\Feature\FeatureFlags::fromConfiguration()->isEnabled(\Access\Consent\ConsentConfig::FEATURE)
                ? \Access\Consent\ConsentConfig::fromConfiguration()->text(\Access\Consent\ConsentConfig::STAND_SCAN, 'info') : '',
            'head' => '<link rel="manifest" href="events/v1/ticket/manifest" />'
                . '<meta name="theme-color" content="#e8590c" />'
                . '<link rel="apple-touch-icon" href="events/v1/ticket/icon/180" />'
                . '<meta name="apple-mobile-web-app-capable" content="yes" />'
                . '<meta name="mobile-web-app-capable" content="yes" />'
                . '<meta name="apple-mobile-web-app-title" content="Vstupenka" />',
        ])->withHeader('Cache-Control', 'private, no-cache');
    }

    public function ticketImage(ServerRequestInterface $request): ResponseInterface {
        if (!$this->isVisitor()) {
            return $this->page($request, 'Moje vstupenka', 'text.php', ['text' => 'Přihlaste se jako návštěvník.'], 403);
        }
        $code = $this->lotteries->codeFor($this->loginName());
        $png = $this->qr->generate($this->scanUrl($request, $code), ScanConfig::fromConfiguration()->ticketTitle)->getString();
        return $this->createStringOKResponse($png)
            ->withHeader('Content-Type', 'image/png')
            ->withHeader('Content-Disposition', 'attachment; filename="veletrh-vstupenka.png"')
            ->withHeader('Cache-Control', 'private, max-age=86400');
    }

    public function myCodeImage(ServerRequestInterface $request): ResponseInterface {
        if (!$this->isVisitor()) {
            return $this->page($request, 'Můj kód', 'text.php', ['text' => 'Přihlaste se jako návštěvník.'], 403);
        }
        $code = $this->lotteries->codeFor($this->loginName());
        $png = $this->qr->generate($this->scanUrl($request, $code), 'Veletrh práce – losování')->getString();
        return $this->createStringOKResponse($png)
            ->withHeader('Content-Type', 'image/png')
            ->withHeader('Content-Disposition', 'attachment; filename="veletrh-qr-kod.png"')
            ->withHeader('Cache-Control', 'private, max-age=86400');
    }

    /**
     * Service worker: stránku Můj kód načte ze sítě, a když síť nejde, vrátí poslední uloženou verzi.
     */
    public function serviceWorker(ServerRequestInterface $request): ResponseInterface {
        $js = <<<'JS'
// D1, B1: offline stránka „Můj kód“ / „Moje vstupenka“. Síť první, při výpadku uložená verze.
// B1 doplněk (10. 12. 2026): vypršelé přihlášení (401/403) vrátí uloženou vstupenku místo výzvy k přihlášení.
const CACHE = 'vp-ticket-v2';
self.addEventListener('install', (e) => { self.skipWaiting(); });
self.addEventListener('activate', (e) => { e.waitUntil(caches.keys().then((keys) => Promise.all(
    keys.filter((k) => k.startsWith('vp-mycode-') || (k.startsWith('vp-ticket-') && k !== CACHE)).map((k) => caches.delete(k))
)).then(() => self.clients.claim())); });
self.addEventListener('fetch', (e) => {
    const req = e.request;
    if (req.method !== 'GET') { return; }
    e.respondWith(fetch(req).then((res) => {
        if (res.ok) { const copy = res.clone(); caches.open(CACHE).then((c) => c.put(req, copy)); return res; }
        if (res.status === 401 || res.status === 403) { return caches.match(req).then((cached) => cached || res); }
        return res;
    }).catch(() => caches.match(req).then((cached) => cached || new Response(
        '<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><p style="font:18px Arial;padding:16px">Stránka zatím není uložená. Otevřete ji jednou s připojením k internetu.</p>',
        {headers: {'Content-Type': 'text/html; charset=utf-8'}}))));
});
JS;
        return $this->createStringOKResponse($js)
            ->withHeader('Content-Type', 'application/javascript; charset=utf-8')
            ->withHeader('Cache-Control', 'no-cache');
    }

    /**
     * B1 doplněk (10. 12. 2026): manifest „Moje vstupenka“ – „Přidat na plochu“ otevře rovnou vstupenku
     * (web přidaný na plochu Safari nemaže po 7 dnech nepoužívání).
     */
    public function ticketManifest(ServerRequestInterface $request): ResponseInterface {
        $base = $this->getBasePath($request);
        $title = ScanConfig::fromConfiguration()->ticketTitle;
        $json = json_encode([
            'name' => 'Moje vstupenka – ' . $title,
            'short_name' => 'Vstupenka',
            'start_url' => $base . 'events/v1/ticket/page',
            'scope' => $base . 'events/v1/ticket/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => '#e8590c',
            'icons' => [
                ['src' => $base . 'events/v1/ticket/icon/192', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => $base . 'events/v1/ticket/icon/512', 'sizes' => '512x512', 'type' => 'image/png'],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $this->createStringOKResponse((string) $json)
            ->withHeader('Content-Type', 'application/manifest+json; charset=utf-8')
            ->withHeader('Cache-Control', 'public, max-age=86400');
    }

    /** Ikona vstupenky na plochu (oranžový čtverec s „VP“), velikost 180 / 192 / 512 px. */
    public function ticketIcon(ServerRequestInterface $request, $size): ResponseInterface {
        $size = in_array((int) $size, [180, 192, 512], true) ? (int) $size : 192;
        return $this->createStringOKResponse(TicketIcon::png($size))
            ->withHeader('Content-Type', 'image/png')
            ->withHeader('Cache-Control', 'public, max-age=604800');
    }

    public function scanLanding(ServerRequestInterface $request, $code): ResponseInterface {
        // D1c: QR z ústřižku papírového lístku (L<kód>)
        $paperCode = LotteryPaperService::codeFromScannedText((string) $code);
        $ticketOn = FeatureFlags::fromConfiguration()->isEnabled('vp.vstupenka');
        if ($paperCode !== null && $ticketOn) {
            // B1 (#234): útržek je vstupenkou návštěvníka bez telefonu – obsluha a zástupce zaznamenají ve skeneru
            $role = $this->role();
            if ($role === RoleEnum::STAFF || $role === RoleEnum::REPRESENTATIVE) {
                return $this->createResponseRedirectSeeOther($request, 'events/v1/scanner?code='
                    . rawurlencode(LotteryPaperService::scanCode($paperCode)));
            }
            if (!$this->isStaff()) {
                $scan = ScanConfig::fromConfiguration();
                return $this->page($request, $scan->ticketTitle, 'text.php', ['text' => $scan->ticketText
                    . ' Platí jen v den veletrhu. Obsluha ji načte skenerem u vchodu, na infostánku a na stáncích.']);
            }
        }
        if ($paperCode !== null) {
            $ticket = $this->isStaff() ? $this->papers->byCode($paperCode) : null;
            if ($ticket !== null) {
                return $this->createResponseRedirectSeeOther($request, 'events/v1/lottery/' . (int) $ticket['lottery_id_fk']
                    . '/paper?q=' . LotteryPaperService::formatNumber((int) $ticket['number']));
            }
            return $this->page($request, 'Lístek do losování', 'text.php', ['text' => $this->isStaff() ? 'Neznámý lístek.'
                : 'Toto je ústřižek lístku do losování. Ústřižek si nechte – je dokladem výhry. Při výhře vás vyvoláme číslem.']);
        }
        $code = VisitorCodeGenerator::fromScannedText((string) $code);
        // B1 (#234): obsluha stanoviště a zástupce firmy naskenovali vstupenku fotoaparátem telefonu → záznam na jejich
        // stanoviště ve skeneru (skener kód odešle sám); návštěvník → „Moje vstupenka“; nepřihlášený → výzva k přihlášení.
        if ($code !== null && $ticketOn) {
            $role = $this->role();
            if ($role === RoleEnum::STAFF || $role === RoleEnum::REPRESENTATIVE) {
                return $this->createResponseRedirectSeeOther($request, 'events/v1/scanner?code=' . rawurlencode($code));
            }
            if ($role === RoleEnum::VISITOR) {
                return $this->createResponseRedirectSeeOther($request, 'events/v1/ticket/page');
            }
            if ($role === null) {
                return $this->page($request, 'Vstupenka', 'text.php',
                    ['text' => 'Toto je vstupenka návštěvníka Veletrhu práce. Obsluha ji načte skenerem. Pokud je vaše, přihlaste se a otevřete „Moje vstupenka“.']);
            }
        }
        if (!$this->isStaff()) {
            return $this->page($request, 'Kód pro losování', 'text.php',
                ['text' => 'Toto je váš kód pro losování. Ukažte ho obsluze u vchodu nebo na infostánku.']);
        }
        $login = $code !== null ? $this->lotteries->loginByCode($code) : null;
        if ($login === null) {
            return $this->page($request, 'Neznámý kód', 'text.php', ['text' => 'Neznámý nebo neplatný kód.'], 404);
        }
        $items = [];
        foreach ($this->lotteries->openLotteries() as $l) {
            $items[] = ['lottery' => $l, 'status' => $this->lotteries->visitorStatus((int) $l['id'], $login)];
        }
        return $this->page($request, 'Návštěvník', 'scan-landing.php', [
            'login' => $login,
            'name' => $this->lotteries->displayName($login),
            'items' => $items,
            'returnUrl' => 'events/v1/scan/' . $code,
        ]);
    }

    private function scanUrl(ServerRequestInterface $request, string $code): string {
        return $this->absoluteUrl($request, 'events/v1/scan/' . $code);
    }

    private function sendJoinedMail(ServerRequestInterface $request, int $lotteryId, string $login): void {
        try {
            $email = $this->authLookup->emailOf($login);
            if ($email === null) {
                return;
            }
            $code = $this->lotteries->codeFor($login);
            $png = $this->qr->generate($this->scanUrl($request, $code), 'Veletrh práce – losování')->getString();
            $lottery = $this->lotteries->lottery($lotteryId);
            $this->mailer->sendJoined($email, $this->lotteries->displayName($login), (string) ($lottery['name'] ?? ''), $png,
                $this->absoluteUrl($request, 'events/v1/mycode/page'));
        } catch (\Throwable $e) {
            // zapojení platí i bez e-mailu (QR je v profilu); chyba odeslání se jen zaloguje
            error_log('D1 lottery joined mail failed: ' . $e->getMessage());
        }
    }

    /** Nadpis v hlavičce (vstupenka i kód pro losování návštěvníka). */
    protected function section(): string {
        return 'Veletrh práce a vzdělávání';
    }
}
