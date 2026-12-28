<?php

namespace Application\TestRecord;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Status\Session\SessionUnlockPolicy;

/**
 * T3 (docs/vp/zadani/T3.md): zapíše požadavek do záznamu průchodu testu – jen se zapnutým `vp.zaznam-testu`
 * a s cookie průchodu. Ukládá metodu, cestu bez query stringu a bez tokenů, HTTP stav, cíl přesměrování a dobu;
 * tělo požadavku nikdy. Následné požadavky stránky (kaskády) se nezapisují, jen text hlášek z `web/v1/flash`.
 * Chyba záznamu nikdy nezastaví požadavek.
 */
class TestRecordMiddleware implements MiddlewareInterface {

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface {
        $runId = TestRecordContext::runIdFromRequest($request);
        if ($runId === 0 || !TestRecordContext::enabled()) {
            return $handler->handle($request);
        }
        $start = microtime(true);
        $response = $handler->handle($request);
        try {
            $this->record($runId, $request, $response, (int) round((microtime(true) - $start) * 1000));
        } catch (\Throwable $e) {
            // záznam testu je jen pomůcka
        }
        return $response;
    }

    private function record(int $runId, ServerRequestInterface $request, ResponseInterface $response, int $ms): void {
        $path = TestRecordPath::mask($request->getUri()->getPath());
        if (str_contains($path, 'zaznam-testu/udalost')) {
            return;   // události tlačítka zapisuje kontrolér
        }
        $storage = TestRecordContext::storage();
        if ($storage->openRun($runId) === null) {
            return;
        }
        if ((new SessionUnlockPolicy())->isCascadeGet($request)) {
            if (str_ends_with(rtrim($path, '/'), 'web/v1/flash')) {
                $text = self::flashText($response);
                if ($text !== '') {
                    $storage->addEvent($runId, 'flash', null, 'GET', $path, $response->getStatusCode(), $ms, $text);
                }
            }
            return;
        }
        $location = $response->getHeaderLine('Location');
        $storage->addEvent($runId, 'request', null, $request->getMethod(), $path, $response->getStatusCode(), $ms,
            $location !== '' ? '→ ' . TestRecordPath::mask($location) : null);
    }

    private static function flashText(ResponseInterface $response): string {
        $body = $response->getBody();
        $html = (string) $body;
        if ($body->isSeekable()) {
            $body->rewind();
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        return mb_substr($text, 0, 500);
    }
}
