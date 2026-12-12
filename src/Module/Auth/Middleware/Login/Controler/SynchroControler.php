<?php
namespace Auth\Middleware\Login\Controler;

use Access\AuthSync\AuthSyncKey;
use Auth\Service\AuthSyncService;
use FrontControler\FrontControlerAbstract;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Status\Model\Repository\StatusFlashRepo;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Model\Repository\StatusSecurityRepo;

/**
 * Rozhraní auth pro synchronizaci účtů do events (volání ze serveru na server).
 *
 * Z1b (#249, docs/vp/zadani/Z1b.md): obě routy přijmou jen volání se sdíleným tajemstvím v hlavičce
 * AuthSyncKey::HEADER (bez nastaveného tajemství projde, na produkci NajdiSi odmítne – 403 bez dat).
 *
 * POST auth/v1/synchro   – všechny účty s rolí: {"logins": {"jmeno": "role"|null, …}} (+ dřívější addItems / remItems
 *                          vůči seznamu jmen z events v těle požadavku, kvůli souběhu starší verze events)
 * POST auth/v1/validuser – tělo ["jmeno"]: {"validFromAuth": "validUser"|"invalidUser", "role": "…"|null}
 */
class SynchroControler extends FrontControlerAbstract {

    public function __construct(
            StatusSecurityRepo $statusSecurityRepo,
            StatusFlashRepo $statusFlashRepo,
            StatusPresentationRepo $statusPresentationRepo,
            private AuthSyncService $syncService,
            private AuthSyncKey $syncKey
            ) {
        parent::__construct($statusSecurityRepo, $statusFlashRepo, $statusPresentationRepo);
    }

    private function denied(ServerRequestInterface $request): ?ResponseInterface {
        $presented = $request->getHeaderLine(AuthSyncKey::HEADER);
        if ($this->syncKey->accepts($presented === '' ? null : $presented, AuthSyncKey::isProduction())) {
            return null;
        }
        return $this->createJsonOKResponse(['error' => 'forbidden'], 403);
    }

    /**
     * z routy '/auth/v1/synchro'
     */
    public function synchro(ServerRequestInterface $request) {
        if ($denied = $this->denied($request)) {
            return $denied;
        }
        $logins = $this->syncService->loginsWithRoles();
        $result = ['logins' => $logins];
        $loginsDep = $request->getParsedBody();     // jména z events.login (starší verze events), jinak prázdné
        if (is_array($loginsDep) && $loginsDep) {
            $loginsRef = array_combine(array_keys($logins), array_keys($logins));
            $result['addItems'] = array_diff($loginsRef, $loginsDep);
            $result['remItems'] = array_diff($loginsDep, $loginsRef);
        }
        return $this->createJsonOKResponse($result, 200);
    }

    /**
     * z routy '/auth/v1/validuser'
     */
    public function validUser(ServerRequestInterface $request) {
        if ($denied = $this->denied($request)) {
            return $denied;
        }
        $body = $request->getParsedBody();
        $name = is_array($body) ? (string) (array_values($body)[0] ?? '') : '';
        $account = $this->syncService->account($name);
        return $this->createJsonOKResponse([
            'validFromAuth' => $account['exists'] ? 'validUser' : 'invalidUser',
            'role' => $account['role'],
        ], 200);
    }
}
