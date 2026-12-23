<?php

namespace Status\Session;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Jedno místo pro kontrakt cascade ↔ session unlock (finish / reopen) a související URI.
 *
 * Klient (cascade.js / menuSwap.js) dostane CASCADE_HEADER přes navConfig.
 * UnlockStatus / PresentationStatus používají metody této třídy místo magických stringů.
 */
final class SessionUnlockPolicy {

    public const CASCADE_HEADER = 'X-Cascade';

    /**
     * #284: atribut požadavku – výsledek rozpoznání následného požadavku stránky. Nastaví ho jednou UnlockStatus
     * (markRequest()), další middleware a služby (Events ValidateUser, později Red) čtou jen atribut.
     */
    public const ATTR_FOLLOW_UP = 'statusPageFollowUp';

    /**
     * Cascade URI flash komponenty (šablony data-red-apiuri).
     * Matchuje routu GET /web/v1/component/:name s name=flash.
     */
    public const URI_FLASH = 'web/v1/component/flash';

    /**
     * Dedikovaná flash routa (Web / Status Component middleware, ApiRegistrator).
     */
    public const ROUTE_PATTERN_FLASH = '/web/v1/flash';

    /**
     * Prefix presenteddriver API bez uid (ItemApiService doplní /{uid}).
     */
    public const URI_PRESENTED_DRIVER = 'red/v1/presenteddriver';

    /**
     * Routa presenteddriver (Redactor, ApiRegistrator).
     */
    public const ROUTE_PATTERN_PRESENTED_DRIVER = '/red/v1/presenteddriver/:uid';

    /**
     * Substringy path → po cascade finish udělat reopen (odložený zápis do statusu).
     * Musí sedět s URI_FLASH / ROUTE_PATTERN_FLASH / URI_PRESENTED_DRIVER.
     */
    public const REOPEN_PATH_MARKERS = [
        'component/flash',
        '/web/v1/flash',
        'presenteddriver',
    ];

    public function isCascadeGet(ServerRequestInterface $request): bool {
        return $request->getMethod() === 'GET'
            && $request->hasHeader(self::CASCADE_HEADER);
    }

    /**
     * Následný požadavek stránky (cascade.js / menuSwap.js): stránku už sestavil hlavní požadavek bez CASCADE_HEADER.
     * Moduly podle toho vynechají práci, kterou stačí udělat jednou za stránku – např. ověření uživatele u auth
     * (Events ValidatingService, Z1b). Jediné místo rozpoznání; po UnlockStatus z atributu ATTR_FOLLOW_UP (#284).
     */
    public function isFollowUpRequest(ServerRequestInterface $request): bool {
        $marked = $request->getAttribute(self::ATTR_FOLLOW_UP);
        return $marked !== null ? (bool) $marked : $this->isCascadeGet($request);   // bez UnlockStatus (testy, jiné stacky) podle hlavičky
    }

    /** #284: požadavek s atributem ATTR_FOLLOW_UP – volá UnlockStatus jednou pro celý stack. */
    public function markRequest(ServerRequestInterface $request): ServerRequestInterface {
        return $request->withAttribute(self::ATTR_FOLLOW_UP, $this->isCascadeGet($request));
    }

    /**
     * Soft invariant: nová session + Cascade (ztráta cookie, přímý hit, …).
     */
    public function isNewSessionCascadeAnomaly(ServerRequestInterface $request, bool $sessionIsNew): bool {
        return $sessionIsNew && $this->isCascadeGet($request);
    }

    /**
     * Finish session lock jen u běžného cascade GET (ne při anomálii isNew+Cascade).
     */
    public function shouldFinish(ServerRequestInterface $request, bool $sessionIsNew): bool {
        return $this->isCascadeGet($request)
            && !$this->isNewSessionCascadeAnomaly($request, $sessionIsNew);
    }

    /**
     * Po handle znovu otevřít session pro odložený zápis (flash / presenteddriver).
     */
    public function needsReopen(ServerRequestInterface $request): bool {
        if (!$this->isCascadeGet($request)) {
            return false;
        }
        $path = $request->getUri()->getPath();
        foreach (self::REOPEN_PATH_MARKERS as $marker) {
            if (strpos($path, $marker) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Konce cest GET, které vracejí soubor (dokument H2c/H2d, CSV exporty), ne stránku – neukládají se jako lastGet.
     */
    public const NO_LAST_GET_PATH_SUFFIXES = ['/file', '/csv', '-csv'];

    /**
     * Ukládat lastGet resource path (ne cascade fragmenty, background JSON fetch ani stažení souboru).
     *
     * GET s Accept: application/json (bez text/html) je typicky fetch – např. F1 ping
     * `events/v1/source` z vp-zdroj.js. Nesmí přepsat lastGet, jinak login/POST přes
     * redirectSeeLastGet otevře JSON `{"ok":true}` místo stránky, ze které uživatel odešel.
     */
    public function shouldRecordLastGet(ServerRequestInterface $request): bool {
        if ($request->getMethod() !== 'GET' || $request->hasHeader(self::CASCADE_HEADER)) {
            return false;
        }
        $path = rtrim($request->getUri()->getPath(), '/');
        foreach (self::NO_LAST_GET_PATH_SUFFIXES as $suffix) {
            if (str_ends_with($path, $suffix)) {
                return false;   // stažení souboru není stránka – redirectSeeLastGet by vedl na soubor (po smazání 404)
            }
        }
        $accept = $request->getHeaderLine('Accept');
        if ($accept !== ''
                && str_contains($accept, 'application/json')
                && !str_contains($accept, 'text/html')) {
            return false;
        }
        return true;
    }

    public static function presentedDriverUri(string $uid): string {
        return self::URI_PRESENTED_DRIVER . '/' . $uid;
    }
}
