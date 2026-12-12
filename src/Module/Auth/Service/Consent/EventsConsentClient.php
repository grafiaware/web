<?php

namespace Auth\Service\Consent;

use Access\AuthSync\AuthSyncKey;
use Pes\Http\Helper\UriInfoInterface;
use Pes\Http\Request;
use Psr\Http\Message\ServerRequestInterface;

/**
 * C1 (#263): volání events/v1/consent/sync ze serveru na server (opačný směr než Z1b AuthSyncClient, stejné tajemství).
 * Auth nesahá do DB events: zrcadlo stavu souhlasu, export údajů pro e-mail, smazání údajů.
 */
class EventsConsentClient {

    public function __construct(private ?string $secret, private int $timeoutSeconds = 20) {
    }

    public static function fromConfiguration(): self {
        $cfg = \Site\ConfigurationCache::auth()['authSync'] ?? null;
        return new self(AuthSyncKey::fromConfig(is_array($cfg) ? $cfg : null)->secret());
    }

    public function state(ServerRequestInterface $request, string $login, bool $granted, string $version): void {
        $this->call($request, ['action' => 'state', 'login' => $login, 'granted' => $granted, 'version' => $version]);
    }

    /** @return array{profile: array<string, string>, documents: list<array{name: string, mime: string, content: string}>, skipped: list<string>} */
    public function export(ServerRequestInterface $request, string $login, int $maxBytes): array {
        $data = $this->call($request, ['action' => 'export', 'login' => $login, 'maxBytes' => $maxBytes]);
        $docs = [];
        foreach ((array) ($data['documents'] ?? []) as $d) {
            $docs[] = ['name' => (string) ($d['name'] ?? ''), 'mime' => (string) ($d['mime'] ?? ''),
                'content' => (string) base64_decode((string) ($d['content'] ?? ''), true)];
        }
        return ['profile' => array_map('strval', (array) ($data['profile'] ?? [])), 'documents' => $docs,
            'skipped' => array_map('strval', (array) ($data['skipped'] ?? []))];
    }

    /** @return array<string, int> */
    public function erase(ServerRequestInterface $request, string $login): array {
        $data = $this->call($request, ['action' => 'erase', 'login' => $login]);
        return array_map('intval', (array) ($data['counts'] ?? []));
    }

    private function call(ServerRequestInterface $request, array $body): array {
        [$status, $content] = $this->post($this->baseUrl($request) . 'events/v1/consent/sync', (string) json_encode($body));
        if ($status !== 200 || $content === null) {
            throw new \RuntimeException('events/v1/consent/sync: volání events se nezdařilo (HTTP ' . ($status ?? '–') . ').');
        }
        $data = json_decode($content, true);
        if (!is_array($data) || empty($data['ok'])) {
            throw new \RuntimeException('events/v1/consent/sync: nečitelná odpověď events.');
        }
        return $data;
    }

    /** @return array{0: ?int, 1: ?string} */
    protected function post(string $url, string $json): array {
        $headers = "Content-type: application/json\r\n";
        if ($this->secret !== null) {
            $headers .= AuthSyncKey::HEADER . ': ' . $this->secret . "\r\n";
        }
        $context = stream_context_create(['http' => [
            'method' => 'POST', 'header' => $headers, 'content' => $json,
            'timeout' => $this->timeoutSeconds, 'ignore_errors' => true,
        ]]);
        $content = @file_get_contents($url, false, $context);
        $status = null;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('~^HTTP/\S+\s+(\d{3})~', $line, $m)) {
                $status = (int) $m[1];
            }
        }
        return [$status, $content === false ? null : $content];
    }

    private function baseUrl(ServerRequestInterface $request): string {
        $uriInfo = $request->getAttribute(Request::URI_INFO_ATTRIBUTE_NAME);
        $path = $uriInfo instanceof UriInfoInterface ? (string) $uriInfo->getSubdomainPath() : '/';
        $uri = $request->getUri();
        $port = $uri->getPort();
        return $uri->getScheme() . '://' . $uri->getHost() . ($port !== null ? ':' . $port : '') . $path;
    }
}
