<?php
namespace FrontControler;

use Application\Admin\AdminCatalog;
use Application\Admin\AdminMenuDriver;
use Pes\View\Renderer\PhpTemplateRenderer;
use Pes\View\ViewFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Site\ConfigurationCache;

/**
 * #170 (ADR 004): administrace – části stránky pro layout webu (Web PageControler::administrace), načítané kaskádou:
 *  - obsah šablonové stránky z katalogu (šablona ze static beze změny, kontejner modulu jako $container),
 *  - obsah rozcestníku a menu administrace (jen events),
 *  - drivery položek menu pro menuSwap.js (jen events) – přepnutí obsahu bez načtení celé stránky; prezentovaný driver
 *    uloží adresu stránky jako last GET (cíl přesměrování po odeslání formuláře, jako Red presentedDriver, #190).
 * Oprávnění: katalog (role, přepínače) – kdo stránku nemá, dostane místo obsahu hlášku; šablona si kontroluje i sama.
 */
abstract class AdminPageControlerAbstract extends PresentationFrontControlerAbstract {

    /** Modul, jehož šablony tento kontrolér renderuje ('events' | 'auth'). */
    abstract protected function module(): string;

    protected function catalog(): AdminCatalog {
        return AdminCatalog::fromConfiguration();
    }

    /** GET events/v1/administrace – obsah rozcestníku administrace (oblasti: page() s klíčem rozcestníku). */
    public function index(ServerRequestInterface $request): ResponseInterface {
        return $this->areaIndex(AdminCatalog::DEFAULT_AREA);
    }

    private function areaIndex(string $area): ResponseInterface {
        $catalog = $this->catalog();
        $role = $this->role();
        if (!$catalog->hasAnyPage($role, $area)) {
            return $this->denied();
        }
        return $this->fragment('index.php', ['sections' => $catalog->sectionsFor($role, $area)]);
    }

    /**
     * GET events/v1/administracemenu[/:page] – menu oblasti (vzhled svislého menu webu); :page = stránka (aktivní)
     * nebo rozcestník oblasti (AdminCatalog::areaNavKey()).
     */
    public function menu(ServerRequestInterface $request, $page = null): ResponseInterface {
        $catalog = $this->catalog();
        $key = $page !== null ? (string) $page : null;
        $area = $key !== null ? $catalog->areaOf($key) : AdminCatalog::DEFAULT_AREA;
        return $this->fragment('menu.php', [
            'sections' => $catalog->sectionsFor($this->role(), $area),
            'currentKey' => $key !== null && $catalog->page($key) !== null ? $key : null,
            'area' => $area,
        ]);
    }

    /** GET events/v1/administracemenu/driver/:page – odkaz položky menu v běžném stavu (menuSwap.js). */
    public function driver(ServerRequestInterface $request, $page): ResponseInterface {
        return $this->driverResponse((string) $page, false);
    }

    /** GET events/v1/administracemenu/presenteddriver/:page – odkaz prezentované položky; nastaví last GET. */
    public function presentedDriver(ServerRequestInterface $request, $page): ResponseInterface {
        $key = (string) $page;
        $catalog = $this->catalog();
        $definition = $catalog->page($key);
        $this->setPresentationLastGetPath($definition !== null && !isset($definition['url'])
                ? AdminCatalog::href($definition) : AdminCatalog::indexHref($catalog->areaOf($key)));
        return $this->driverResponse($key, true);
    }

    /** $key = klíč stránky z katalogu, nebo položky sekce/skupiny/rozcestníku (AdminCatalog::*NavKey()). */
    private function driverResponse(string $key, bool $presented): ResponseInterface {
        $catalog = $this->catalog();
        $definition = $catalog->page($key);
        if ($definition !== null) {
            $html = AdminMenuDriver::html($definition, (string) $definition['title'], $presented);
        } else {
            $html = AdminMenuDriver::html(null, $catalog->navTitle($key) ?? 'Administrace', $presented, $key, $catalog->areaOf($key));
        }
        return $this->createStringOKResponse($html)->withHeader('Cache-Control', 'no-store');
    }

    /** GET {module}/v1/administrace/:page – obsah šablonové stránky z katalogu. */
    public function page(ServerRequestInterface $request, $page): ResponseInterface {
        $catalog = $this->catalog();
        $key = (string) $page;
        $area = AdminCatalog::areaFromNavKey($key);
        if ($area !== null) {
            return $this->areaIndex($area);   // rozcestník oblasti (events/v1/administrace/a__{oblast})
        }
        if (!$catalog->canOpen($key, $this->role(), $this->module())) {
            return $this->denied();
        }
        $definition = $catalog->page($key);
        $templateFile = rtrim(ConfigurationCache::componentControler()['static'] ?? '', '/') . '/'
                . trim((string) $definition['template'], '/') . '/template.php';
        // $adminArea / $adminPage: šablona ze static pozná, že je v oblasti (administrace, Můj profil…), ne v menu Red
        return $this->createStringOKResponse($this->render($templateFile,
                ['container' => $this->container, 'adminArea' => (string) $definition['area'], 'adminPage' => $key]))
                ->withHeader('Cache-Control', 'no-store');
    }

    protected function role(): ?string {
        $loginAggregate = $this->statusSecurityRepo->getClone()->getLoginAggregate();
        return isset($loginAggregate) ? $loginAggregate->getCredentials()?->getRoleFk() : null;
    }

    private function denied(): ResponseInterface {
        $text = $this->role() === null
            ? 'Tato stránka je jen pro přihlášené uživatele. Přihlaste se.'
            : 'K této stránce nemáte oprávnění.';
        return $this->createStringOKResponse('<div class="ui orange segment">' . htmlspecialchars($text) . '</div>')
                ->withHeader('Cache-Control', 'no-store');
    }

    private function fragment(string $pageTemplate, array $vars): ResponseInterface {
        return $this->createStringOKResponse($this->render(__DIR__ . '/../Application/Admin/Pages/' . $pageTemplate, $vars))
                ->withHeader('Cache-Control', 'no-store');
    }

    private function render(string $file, array $vars): string {
        return (string) (new ViewFactory())->phpTemplateView($file, $vars)->setRenderer(new PhpTemplateRenderer());
    }
}
