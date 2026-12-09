<?php

namespace Auth\Middleware\Login\Controler;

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
        ]);
        return $this->createStringOKResponse($html, $status)->withHeader('Cache-Control', 'no-store');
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
