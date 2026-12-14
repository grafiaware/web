<?php

namespace Events\Service\LoginSync;

use Access\AuthSync\AuthSyncKey;
use Events\Service\ConnectionException;
use LogicException;
use Pes\Http\Helper\UriInfoInterface;
use Pes\Http\Request;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Z1b (#249): volání auth ze serveru events – auth/v1/validuser a auth/v1/synchro – se sdíleným tajemstvím
 * v hlavičce AuthSyncKey::HEADER. Adresa auth = stejný host a podadresář jako aktuální požadavek (jako dřív v
 * ValidatingService; adresa z konfigurace se Z12, #68).
 *
 * Výpadek, odmítnutí (403) i nečitelná odpověď = ConnectionException (uživatel zůstane přihlášený).
 */
class AuthSyncClient {

    public function __construct(private LoginSyncConfig $config) {
    }

    /** @return array{valid: bool, role: ?string} */
    public function validUser(ServerRequestInterface $request, string $loginName): array {
        $data = $this->call($request, 'auth/v1/validuser', [$loginName]);
        if (!isset($data['validFromAuth'])) {
            throw new ConnectionException('validuser: nečitelná odpověď auth.');
        }
        return ['valid' => $data['validFromAuth'] === 'validUser', 'role' => isset($data['role']) ? (string) $data['role'] : null];
    }

    /** @return array<string, ?string> všechny účty v auth: přihlašovací jméno => role */
    public function logins(ServerRequestInterface $request): array {
        $data = $this->call($request, 'auth/v1/synchro', []);
        if (!isset($data['logins']) || !is_array($data['logins'])) {
            throw new ConnectionException('synchro: nečitelná odpověď auth.');
        }
        $logins = [];
        foreach ($data['logins'] as $name => $role) {
            $logins[(string) $name] = $role === null ? null : (string) $role;
        }
        return $logins;
    }

    private function call(ServerRequestInterface $request, string $path, array $body): array {
        [$status, $content] = $this->post($this->baseUrl($request) . $path, json_encode($body));
        if ($status === 403) {
            throw new ConnectionException("$path: auth odmítl volání (sdílené tajemství authSync).");
        }
        if ($status !== 200 || $content === null) {
            throw new ConnectionException("$path: spojení s auth se nezdařilo (HTTP " . ($status ?? '–') . ').');
        }
        $data = json_decode($content, true);
        if (!is_array($data)) {
            throw new ConnectionException("$path: nečitelná odpověď auth.");
        }
        return $data;
    }

    /**
     * HTTP POST; viditelnost protected kvůli testům bez skutečného HTTP.
     *
     * @return array{0: ?int, 1: ?string} stavový kód a tělo odpovědi (null = spojení se nezdařilo)
     */
    protected function post(string $url, string $json): array {
        $headers = "Content-type: application/json\r\n";
        if ($this->config->secret !== null) {
            $headers .= AuthSyncKey::HEADER . ': ' . $this->config->secret . "\r\n";
        }
        if ($this->config->authHost !== null) {
            $headers .= 'Host: ' . $this->config->authHost . "\r\n";   // volání na vnitřní adresu (authBaseUrl) pro tento web
        }
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => $headers,
            'content' => $json,
            'timeout' => $this->config->timeoutSeconds,
            'ignore_errors' => true,    // tělo i u 4xx / 5xx, stav z hlavičky
        ]]);
        $content = @file_get_contents($url, false, $context);
        $status = null;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('~^HTTP/\S+\s+(\d{3})~', $line, $m)) {
                $status = (int) $m[1];     // poslední stavový řádek (po přesměrování)
            }
        }
        return [$status, $content === false ? null : $content];
    }

    private function baseUrl(ServerRequestInterface $request): string {
        if ($this->config->authBaseUrl !== null) {
            return $this->config->authBaseUrl;   // konfigurace – vnitřní adresa nebo samostatná doména auth
        }
        $uriInfo = $request->getAttribute(Request::URI_INFO_ATTRIBUTE_NAME);
        if (!$uriInfo instanceof UriInfoInterface) {
            throw new LogicException("Atribut requestu " . Request::URI_INFO_ATTRIBUTE_NAME . " neobsahuje objekt typu " . UriInfoInterface::class . ".");
        }
        $uri = $request->getUri();
        $port = $uri->getPort();    // null u výchozího portu schématu
        return $uri->getScheme() . '://' . $uri->getHost() . ($port !== null ? ':' . $port : '') . $uriInfo->getSubdomainPath();
    }
}
