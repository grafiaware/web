<?php
namespace Events\Middleware\Events\Controler;

use Events\Service\ConnectionException;
use Events\Service\LoginServiceInterface;
use Events\Service\LoginSync\AuthSyncClient;
use Events\Service\LoginSync\LoginSyncConfig;
use FrontControler\FrontControlerAbstract;
use Psr\Http\Message\ServerRequestInterface;
use Status\Model\Enum\FlashSeverityEnum;
use Status\Model\Repository\StatusFlashRepo;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Model\Repository\StatusSecurityRepo;

/**
 * Tlačítka na statické stránce events/synchro.
 *
 * POST events/v1/synchro      – úplná synchronizace účtů auth → events.login (přidá chybějící s rolí, aktualizuje roli,
 *                               přebývající označí deleted_due_to_auth); Z1b (#249): logika v LoginService, volání auth
 *                               přes AuthSyncClient se sdíleným tajemstvím; jen administrátor events (adminRoles).
 * POST events/v1/validateuser – ověří přihlášeného uživatele v auth (validUser / invalidUser / noUser).
 *
 * @author vlse2610
 */
class SynchroControler extends FrontControlerAbstract {

    public function __construct(
            StatusSecurityRepo $statusSecurityRepo,
            StatusFlashRepo $statusFlashRepo,
            StatusPresentationRepo $statusPresentationRepo,
            private LoginServiceInterface $loginService,
            private AuthSyncClient $authClient,
            private LoginSyncConfig $syncConfig
            ) {
        parent::__construct($statusSecurityRepo, $statusFlashRepo, $statusPresentationRepo);
    }

    /**
     * volani routy "events/v1/synchro", button Synchro
     */
    public function synchro(ServerRequestInterface $request) {
        $role = $this->statusSecurityRepo->get()?->getLoginAggregate()?->getCredentials()?->getRoleFk();
        if (!$this->syncConfig->isAdminRole($role)) {
            $this->addFlashMessage("Synchronizaci účtů smí spustit jen administrátor veletrhu.", FlashSeverityEnum::WARNING);
            return $this->redirectSeeLastGet($request);
        }
        try {
            $res = $this->loginService->synchronizeWithAuth($this->authClient->logins($request));
            $this->statusSecurityRepo->get()->setInfo(LoginSyncConfig::INFO_LAST_SYNC, time());
            $this->addFlashMessage("Účty synchronizovány: přidáno {$res['added']}, označeno jako smazané {$res['removed']}, "
                . "změněna role {$res['roleChanged']}.", FlashSeverityEnum::SUCCESS);
        } catch (ConnectionException $e) {
            $this->addFlashMessage("Spojení s auth serverem se nezdařilo. Nelze synchronizovat uživatele.", FlashSeverityEnum::ERROR);
        }
        return $this->redirectSeeLastGet($request); // 303 See Other
    }

    /**
     * volano z routy "events/v1/validateuser", button ValidateUser
     */
    public function validateUser(ServerRequestInterface $request) {
        $loginName = $this->statusSecurityRepo->get()?->getLoginAggregate()?->getLoginName();
        if ($loginName === null) {
            $this->addFlashMessage("Nikdo není přihlášen.", FlashSeverityEnum::ERROR);
            return $this->redirectSeeLastGet($request);
        }
        try {
            $res = $this->authClient->validUser($request, $loginName);
            if ($res['valid']) {
                $this->addFlashMessage("Přihlášený je platný uživatel v auth (role " . ($res['role'] ?? '–') . ").", FlashSeverityEnum::SUCCESS);
            } else {
                $this->addFlashMessage("Přihlášený není platný uživatel v auth.", FlashSeverityEnum::ERROR);
            }
        } catch (ConnectionException $e) {
            $this->addFlashMessage("Spojení s auth serverem se nezdařilo.", FlashSeverityEnum::ERROR);
        }
        return $this->redirectSeeLastGet($request); // 303 See Other
    }
}
