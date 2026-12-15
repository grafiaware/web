<?php
namespace FrontControler;

use Application\Admin\AdminCatalog;
use Pes\View\Renderer\PhpTemplateRenderer;
use Pes\View\ViewFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Site\ConfigurationCache;

/**
 * #170 (ADR 004): administrace ve vlastním layoutu bez menu Red (vzor ADR 002 – samostatné stránky).
 *
 * Šablonovou stránku z katalogu administrace vyrenderuje modul, kterému patří (kontejner modulu jako $container –
 * šablony ve static se převzaly beze změny), do layoutu administrace s navigací z katalogu.
 * Oprávnění: katalog (role, přepínače) – kdo stránku v katalogu nemá, dostane 403; šablona si navíc kontroluje sama.
 * Rozcestník je jen v events (AdminCatalog::indexHref()).
 */
abstract class AdminPageControlerAbstract extends FrontControlerAbstract {

    /** Modul, jehož šablony tento kontrolér renderuje ('events' | 'auth'). */
    abstract protected function module(): string;

    protected function catalog(): AdminCatalog {
        return AdminCatalog::fromConfiguration();
    }

    /** GET {module}/v1/administrace – rozcestník. */
    public function index(ServerRequestInterface $request): ResponseInterface {
        $catalog = $this->catalog();
        $role = $this->role();
        if (!$catalog->hasAnyPage($role)) {
            return $this->deniedPage($request, $catalog);
        }
        $body = $this->render(__DIR__ . '/../Application/Admin/Pages/index.php', ['grouped' => $catalog->groupedFor($role)]);
        return $this->layout($request, $catalog, 'Administrace', $body, null);
    }

    /** GET {module}/v1/administrace/:page – šablonová stránka z katalogu. */
    public function page(ServerRequestInterface $request, $page): ResponseInterface {
        $catalog = $this->catalog();
        $key = (string) $page;
        if (!$catalog->canOpen($key, $this->role(), $this->module())) {
            return $this->deniedPage($request, $catalog);
        }
        $definition = $catalog->page($key);
        $templateFile = rtrim(ConfigurationCache::componentControler()['static'] ?? '', '/') . '/'
                . trim((string) $definition['template'], '/') . '/template.php';
        $body = $this->render($templateFile, ['container' => $this->container]);
        return $this->layout($request, $catalog, (string) $definition['title'], $body, $key);
    }

    protected function role(): ?string {
        $loginAggregate = $this->statusSecurityRepo->getClone()->getLoginAggregate();
        return isset($loginAggregate) ? $loginAggregate->getCredentials()?->getRoleFk() : null;
    }

    private function deniedPage(ServerRequestInterface $request, AdminCatalog $catalog): ResponseInterface {
        $text = $this->role() === null
            ? 'Administrace je jen pro přihlášené uživatele s oprávněním. Přihlaste se na webu.'
            : 'K této stránce administrace nemáte oprávnění.';
        $body = '<div class="ui orange segment">' . htmlspecialchars($text) . '</div>';
        return $this->layout($request, $catalog, 'Přístup odepřen', $body, null, 403);
    }

    private function layout(ServerRequestInterface $request, AdminCatalog $catalog, string $title, string $body,
            ?string $currentKey, int $status = 200): ResponseInterface {
        $role = $this->role();
        $current = $currentKey !== null ? $catalog->page($currentKey) : null;
        $html = $this->render(__DIR__ . '/../Application/Admin/Pages/_layout.php', [
            'title' => $title,
            'body' => $body,
            'base' => $this->getBasePath($request),
            'grouped' => $catalog->groupedFor($role),
            'currentKey' => $currentKey,
            'userName' => (string) $this->getLoginUserName(),
            'messages' => $this->flashMessages(),
            'editToggle' => $current !== null && !empty($current['editToggle']) ? $this->dataEditable() : null,
            'linksCommon' => ConfigurationCache::layoutControler()['linksCommon'] ?? '',
            'linksSite' => ConfigurationCache::layoutControler()['linksSite'] ?? '',
            'cascadeClass' => ConfigurationCache::layoutControler()['cascade.class'] ?? 'cascade',
        ]);
        return $this->createStringOKResponse($html, $status)->withHeader('Cache-Control', 'no-store');
    }

    /** Stav „editace údajů“ (komponenty firem); null = uživatel přepínač nemá. */
    private function dataEditable(): ?bool {
        $actions = $this->statusSecurityRepo->getClone()->getRepresentativeActions();
        return isset($actions) ? (bool) $actions->getDataEditable() : null;
    }

    private function flashMessages(): array {
        try {
            return $this->statusFlashRepo->get()->getMessages();
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function render(string $file, array $vars): string {
        return (string) (new ViewFactory())->phpTemplateView($file, $vars)->setRenderer(new PhpTemplateRenderer());
    }
}
