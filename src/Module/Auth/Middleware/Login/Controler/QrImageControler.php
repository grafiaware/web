<?php

namespace Auth\Middleware\Login\Controler;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use FrontControler\PresentationFrontControlerAbstract;
use Status\Model\Repository\StatusSecurityRepo;
use Status\Model\Repository\StatusFlashRepo;
use Status\Model\Repository\StatusPresentationRepo;
use Access\AccessPresentationInterface;
use Application\Feature\FeatureFlags;

use Auth\Service\Qr\QrImageGenerator;
use Endroid\QrCode\Writer\Result\ResultInterface;
use Web\Service\PublicBaseUrl;
use Site\ConfigurationCache;

use Pes\Core\Text\Html;
use Pes\View\Renderer\PhpTemplateRenderer;
use Pes\View\ViewFactory;

/**
 * GET /auth/v1/qrimage/:qr – QR kód pro zobrazení na monitoru (registrace na veletrh).
 *
 * - `vp.qr-monitor` zapnuto (B1 doplněk, 10. 12. 2026): samostatná stránka přes celou obrazovku – velký QR, nadpis, text,
 *   adresa, automatická obnova. Cíl a texty z konfigurace `ConfigurationAuth::auth()['qrMonitor'][<qr>]`.
 * - vypnuto: původní stránka ročníku 2026 (QR na registraci VPV 2026).
 *
 * @author pes2704
 */
class QrImageControler extends PresentationFrontControlerAbstract {

    /** Ročník 2026 – jen pro vypnutý přepínač `vp.qr-monitor`; po zapnutí na produkci odstranit. */
    const QR = [
        'register' => ["https://php8.najdisi.cz/?modal=register0AXR2026", "Registrace na VPV2026"],
    ];

    private ?FeatureFlags $featureFlags = null;

    public function __construct(
            StatusSecurityRepo $statusSecurityRepo,
            StatusFlashRepo $statusFlashRepo,
            StatusPresentationRepo $statusPresentationRepo,
            AccessPresentationInterface $accessPresentation) {
        parent::__construct($statusSecurityRepo, $statusFlashRepo, $statusPresentationRepo, $accessPresentation);
    }

    /** Přepínače – výchozí z konfigurace aktivní site; v testech lze podstrčit. */
    public function setFeatureFlags(FeatureFlags $featureFlags): static {
        $this->featureFlags = $featureFlags;
        return $this;
    }

    private function featureFlags(): FeatureFlags {
        return $this->featureFlags ??= FeatureFlags::fromConfiguration();
    }

    ### action metody ###############

    public function qrImage(ServerRequestInterface $request, $qr) {
        if ($this->featureFlags()->isEnabled('vp.qr-monitor')) {
            return $this->monitor($request, (string) $qr);
        }
        $url = self::QR[$qr][0] ?? '';
        $labelText = $url=='' ? 'Chybný parametr!' : self::QR[$qr][1] ??'';
        /** @var QrImageGenerator $qrGenerator */
        $qrGenerator = $this->container->get(QrImageGenerator::class);
        /** @var ResultInterface $result */
        $result = $qrGenerator->generate($url, $labelText);
        $base64 = base64_encode($result->getString());

        $html = Html::tag('div', [],
                    Html::p("Skenuj!")
                    .
                    Html::tag('img', ['src'=>"data:{$result->getMimeType()};charset=utf-8;base64, {$base64}"])
                );

        $response = $this->createStringOKResponse($html);
        return $response;
    }

    private function monitor(ServerRequestInterface $request, string $qr): ResponseInterface {
        $items = ConfigurationCache::auth()['qrMonitor'] ?? [];
        $item = is_array($items[$qr] ?? null) ? $items[$qr] : null;
        $url = $item !== null ? self::targetUrl((string) ($item['url'] ?? ''), $request, $this->getBasePath($request)) : null;
        if ($url === null) {
            return $this->createStringOKResponse($this->renderMonitor([
                'title' => 'QR kód nenalezen', 'text' => 'Tento QR kód není v konfiguraci webu.', 'qr' => null, 'url' => '', 'refresh' => 0,
            ]), 404)->withHeader('Cache-Control', 'no-store');
        }
        /** @var QrImageGenerator $qrGenerator */
        $qrGenerator = $this->container->get(QrImageGenerator::class);
        $png = $qrGenerator->generate($url, '', 800)->getString();
        $html = $this->renderMonitor([
            'title' => (string) ($item['title'] ?? ''),
            'text' => (string) ($item['text'] ?? ''),
            'qr' => 'data:image/png;base64,' . base64_encode($png),
            'url' => self::displayUrl($url),
            'refresh' => max(0, (int) ($item['refreshSeconds'] ?? 600)),
        ]);
        return $this->createStringOKResponse($html)->withHeader('Cache-Control', 'no-store');
    }

    /**
     * Cíl QR: absolutní https://… beze změny, jinak relativní k veřejné adrese webu (WEB_PUBLIC_HOST, jinak host požadavku).
     * Prázdná nebo jiná schémata (javascript:, http://) → null.
     */
    public static function targetUrl(string $configured, ServerRequestInterface $request, string $basePath): ?string {
        $configured = trim($configured);
        if ($configured === '') {
            return null;
        }
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $configured)) {
            return str_starts_with(strtolower($configured), 'https://') ? $configured : null;
        }
        return PublicBaseUrl::absolute($request, $basePath, $configured);
    }

    /** Adresa pro lidi pod QR – bez schématu a bez parametrů. */
    public static function displayUrl(string $url): string {
        $host = (string) parse_url($url, PHP_URL_HOST);
        $path = rtrim((string) parse_url($url, PHP_URL_PATH), '/');
        return $host . $path;
    }

    private function renderMonitor(array $data): string {
        return (string) (new ViewFactory())
            ->phpTemplateView(__DIR__ . '/Pages/QrMonitor/monitor.php', $data)->setRenderer(new PhpTemplateRenderer());
    }
}
