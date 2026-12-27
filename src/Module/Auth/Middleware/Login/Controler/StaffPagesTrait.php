<?php

namespace Auth\Middleware\Login\Controler;

use FrontControler\Response\MutationResponseMode;
use Application\Feature\FeatureFlags;
use Pes\View\Renderer\PhpTemplateRenderer;
use Pes\View\ViewFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * B1 (#234): samostatné stránky obsluhy (bez layoutu webu, pro telefon) – Pages/Staff/_layout.php + obsah.
 */
trait StaffPagesTrait {

    protected function staffPage(ServerRequestInterface $request, string $title, string $template, array $data = [], int $status = 200): ResponseInterface {
        $base = $this->getBasePath($request);
        $render = fn(string $file, array $vars) => (string) (new ViewFactory())
            ->phpTemplateView(__DIR__ . '/Pages/Staff/' . $file, $vars)->setRenderer(new PhpTemplateRenderer());
        $html = $render('_layout.php', [
            'title' => $title,
            'base' => $base,
            'messages' => $this->staffFlashMessages(),
            'body' => $render($template, $data + ['base' => $base]),
            'wide' => $data['wide'] ?? false,
            'adminNav' => ($data['adminNav'] ?? false) ? $this->staffAdminNav() : [],
        ]);
        // Druh odpovědi podle responseMode routy: stránka k tisku kartiček je výsledek POST (html_report),
        // odepření na POST formuláři (browser_form) je 401 bez stránky.
        $response = match ($this->boundResponseMode()) {
            MutationResponseMode::HTML_REPORT => $this->createHtmlReportResponse($html, $status),
            MutationResponseMode::BROWSER_FORM => $this->createUnauthorizedResponse(),
            default => $this->createStringOKResponse($html, $status),
        };
        return $response->withHeader('Cache-Control', 'no-store');
    }

    /** Navigace administrátorských stránek obsluhy (Obsluha veletrhu, Souhlasy, kartičky): zpět do Administrace a na web. */
    private function staffAdminNav(): array {
        $nav = [];
        if (FeatureFlags::fromConfiguration()->isEnabled('vp.administrace')) {
            $nav['web/v1/administrace'] = 'Administrace';
        }
        $nav[''] = 'Web';
        return $nav;
    }

    private function staffFlashMessages(): array {
        try {
            return $this->statusFlashRepo->get()?->getMessages() ?? [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    protected function staffParam(ServerRequestInterface $request, string $name, string $default = ''): string {
        $body = $request->getParsedBody();
        $value = is_array($body) && array_key_exists($name, $body) ? $body[$name] : $default;
        return is_scalar($value) ? trim((string) $value) : $default;
    }
}
