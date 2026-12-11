<?php

namespace Events\Middleware\Events\Controler\Consent;

use Access\AuthSync\AuthSyncKey;
use Events\Service\Consent\VisitorConsentService;
use FrontControler\FrontControlerAbstract;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Status\Model\Repository\StatusFlashRepo;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Model\Repository\StatusSecurityRepo;

/**
 * C1 (#263): volání auth → events ze serveru na server (sdílené tajemství Z1b v hlavičce AuthSyncKey::HEADER).
 * Auth nesahá do DB events – stav souhlasu, export údajů a smazání provede events.
 *
 * POST /events/v1/consent/sync  JSON {action, login, …}
 *  - state  {granted: bool, version} – zrcadlo kroku 1 (skrytí údajů před firmami během lhůty)
 *  - export {maxBytes}               – profil a dokumenty profilu (base64) pro e-mail před smazáním
 *  - erase                           – smazání osobních údajů, vrací počty
 */
class EventsConsentControler extends FrontControlerAbstract {

    public function __construct(
            StatusSecurityRepo $statusSecurityRepo,
            StatusFlashRepo $statusFlashRepo,
            StatusPresentationRepo $statusPresentationRepo,
            private VisitorConsentService $consents,
            private AuthSyncKey $syncKey) {
        parent::__construct($statusSecurityRepo, $statusFlashRepo, $statusPresentationRepo);
    }

    public function sync(ServerRequestInterface $request): ResponseInterface {
        $presented = $request->getHeaderLine(AuthSyncKey::HEADER);
        if (!$this->syncKey->accepts($presented === '' ? null : $presented, AuthSyncKey::isProduction())) {
            return $this->createJsonOKResponse(['error' => 'forbidden'], 403);
        }
        $data = $request->getParsedBody();
        if (!is_array($data)) {
            $data = json_decode((string) $request->getBody(), true);
        }
        $login = is_array($data) ? trim((string) ($data['login'] ?? '')) : '';
        if ($login === '') {
            return $this->createJsonOKResponse(['error' => 'login'], 400);
        }
        switch ((string) ($data['action'] ?? '')) {
            case 'state':
                $this->consents->mirror($login, (bool) ($data['granted'] ?? false), (string) ($data['version'] ?? ''));
                return $this->createJsonOKResponse(['ok' => true], 200);
            case 'export':
                $export = $this->consents->exportData($login, max(0, (int) ($data['maxBytes'] ?? 0)));
                foreach ($export['documents'] as &$d) {
                    $d['content'] = base64_encode($d['content']);
                }
                unset($d);
                return $this->createJsonOKResponse(['ok' => true] + $export, 200);
            case 'erase':
                return $this->createJsonOKResponse(['ok' => true, 'counts' => $this->consents->erase($login)], 200);
            default:
                return $this->createJsonOKResponse(['error' => 'action'], 400);
        }
    }
}
