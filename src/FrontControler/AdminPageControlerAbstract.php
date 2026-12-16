<?php
namespace FrontControler;

use Application\Admin\AdminCatalog;
use Pes\View\Renderer\PhpTemplateRenderer;
use Pes\View\ViewFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Site\ConfigurationCache;

/**
 * #170 (ADR 004): administrace – části stránky pro layout webu (Web PageControler::administrace), načítané kaskádou:
 *  - obsah šablonové stránky z katalogu (šablona ze static beze změny, kontejner modulu jako $container),
 *  - obsah rozcestníku a menu administrace (jen events).
 * Oprávnění: katalog (role, přepínače) – kdo stránku nemá, dostane místo obsahu hlášku; šablona si kontroluje i sama.
 */
abstract class AdminPageControlerAbstract extends FrontControlerAbstract {

    /** Modul, jehož šablony tento kontrolér renderuje ('events' | 'auth'). */
    abstract protected function module(): string;

    protected function catalog(): AdminCatalog {
        return AdminCatalog::fromConfiguration();
    }

    /** GET events/v1/administrace – obsah rozcestníku. */
    public function index(ServerRequestInterface $request): ResponseInterface {
        $catalog = $this->catalog();
        $role = $this->role();
        if (!$catalog->hasAnyPage($role)) {
            return $this->denied();
        }
        return $this->fragment('index.php', ['sections' => $catalog->sectionsFor($role)]);
    }

    /** GET events/v1/administracemenu[/:page] – menu administrace (vzhled svislého menu webu). */
    public function menu(ServerRequestInterface $request, $page = null): ResponseInterface {
        $catalog = $this->catalog();
        return $this->fragment('menu.php', [
            'sections' => $catalog->sectionsFor($this->role()),
            'currentKey' => $page !== null ? (string) $page : null,
        ]);
    }

    /** GET {module}/v1/administrace/:page – obsah šablonové stránky z katalogu. */
    public function page(ServerRequestInterface $request, $page): ResponseInterface {
        $catalog = $this->catalog();
        $key = (string) $page;
        if (!$catalog->canOpen($key, $this->role(), $this->module())) {
            return $this->denied();
        }
        $definition = $catalog->page($key);
        $templateFile = rtrim(ConfigurationCache::componentControler()['static'] ?? '', '/') . '/'
                . trim((string) $definition['template'], '/') . '/template.php';
        return $this->createStringOKResponse($this->render($templateFile, ['container' => $this->container]))
                ->withHeader('Cache-Control', 'no-store');
    }

    protected function role(): ?string {
        $loginAggregate = $this->statusSecurityRepo->getClone()->getLoginAggregate();
        return isset($loginAggregate) ? $loginAggregate->getCredentials()?->getRoleFk() : null;
    }

    private function denied(): ResponseInterface {
        $text = $this->role() === null
            ? 'Administrace je jen pro přihlášené uživatele s oprávněním. Přihlaste se.'
            : 'K této stránce administrace nemáte oprávnění.';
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
