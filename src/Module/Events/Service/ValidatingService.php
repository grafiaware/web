<?php
namespace Events\Service;

use Events\Service\ValidatingServiceInterface;

use Events\Service\ValidatingException;

use Pes\Http\Helper\UriInfoInterface;
use Psr\Http\Message\ServerRequestInterface;

use Status\Model\Repository\StatusSecurityRepo;
use Status\Model\Repository\StatusFlashRepo;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Model\Entity\Security;
use Status\Model\Entity\SecurityInterface;
use Pes\Logger\FileLogger;

use Events\Model\Entity\LoginInterface;
use Events\Model\Entity\Login;
use Access\Enum\RoleEnum;

use Pes\Http\Request;
use LogicException;


use Status\Model\Enum\FlashSeverityEnum;
use Events\Service\LoginSync\AuthSyncClient;
use Events\Service\LoginSync\LoginSyncConfig;
use Status\Session\SessionUnlockPolicy;


/**
 * Description of Validate
 *
 * @author vlse2610
 */
class ValidatingService implements ValidatingServiceInterface {              
    private $statusSecurityRepo;
    private $statusFlashRepo;
    private $statusPresentationRepo;
    //private $loginRepo;
    private $loginService;    
    private $fileLogger;
    private AuthSyncClient $authClient;
    private LoginSyncConfig $syncConfig;
    private SessionUnlockPolicy $unlockPolicy;
   
     
    public function __construct(
            StatusSecurityRepo $statusSecurityRepo,
            StatusFlashRepo $statusFlashRepo,
            StatusPresentationRepo $statusPresentationRepo,               
            LoginServiceInterface $loginService,
            
            ?FileLogger $fileLogger = null,
            ?AuthSyncClient $authClient = null,     // Z1b (#249)
            ?LoginSyncConfig $syncConfig = null,
            ?SessionUnlockPolicy $unlockPolicy = null   // Z1b: následné požadavky stránky (kaskáda) auth nevolají
            ) {        
        $this->unlockPolicy = $unlockPolicy ?? new SessionUnlockPolicy();
        $this->syncConfig = $syncConfig ?? new LoginSyncConfig();
        $this->authClient = $authClient ?? new AuthSyncClient($this->syncConfig);
            
        $this->statusSecurityRepo = $statusSecurityRepo;
        $this->statusFlashRepo = $statusFlashRepo;
        $this->statusPresentationRepo = $statusPresentationRepo;                    
        $this->loginService = $loginService;
   
        $this->fileLogger = $fileLogger;        
    } 
    
 
    
      
    #[\Override]   
    public function validateUser (ServerRequestInterface $request): void {                   
             /** @var SecurityInterface $security */
        $security = $this->statusSecurityRepo->get();  //
        if (isset($security)) {
            $loginAgregate = $security->getLoginAggregate();                 
            $validatedUserName = $loginAgregate?->getLoginName();
            
            if (isset($validatedUserName) && $this->unlockPolicy->isFollowUpRequest($request)) {
                // Z1b: následný požadavek stránky (kaskáda) – ověření u auth (i synchronizaci administrátora) dělá jen hlavní
                // požadavek stránky. Souběžné požadavky kaskády drží PHP procesy i zámek session; volání auth by čekalo do timeoutu.
                return;
            }
            if (isset($validatedUserName))  {   
                // ověření u auth nejvýš jednou za validateIntervalSeconds (i po výpadku – každý pokus může čekat až do timeoutu);
                // mezi tím platí výsledek uložený v session
                $now = time();
                $last = $security->getInfo(LoginSyncConfig::INFO_LAST_VALIDATE);
                $last = is_array($last) && ($last['login'] ?? null) === $validatedUserName ? $last : null;
                if ($last !== null && !$this->syncConfig->isValidationDue((int) ($last['at'] ?? 0), $now)) {
                    $this->synchronizeForAdministrator($request, $security, isset($last['role']) ? (string) $last['role'] : null);
                    return;
                }
                try {
                    //validovat                    
                    $role = $this->validateUserByAuthServer($request, $validatedUserName);
                    $security->setInfo(LoginSyncConfig::INFO_LAST_VALIDATE, ['login' => $validatedUserName, 'at' => $now, 'role' => $role, 'ok' => true]);
                    // řádek events.login podle uživatele v session (oprávnění už drží session); Z1b: s rolí z auth
                    $this->loginService->setAddUserNameToEventsLogin($validatedUserName, $role);
//                    $this->fileLogger?->notice("* " . $validatedUserName . " je validní uživatel( je v single_login)," .
//                                       ' pokud nebyl v tabulce events.login. -> tak tam byl přidán.' ); 
                    // pokus o HTTP synchronizaci v této session už proběhl
                    if (!$security->isUserNameVerifiedWithinSession($validatedUserName)) {
                        $security->addUserNameVerifiedWithinSession($validatedUserName);
                    }                    
                    $this->synchronizeForAdministrator($request, $security, $role);
                }
                catch (ValidatingException $e) {
                    // auth účet výslovně nezná — session končí, events.login se označí
                    $security->removeContext();
                    $this->loginService->setDeleteUserNameFromEventsLogin($validatedUserName);
//                    $this->fileLogger?->notice("* " . $validatedUserName . " není validní uživatel (není v single_login)." .
//                                                       " - a byl 'vymazán' z tabulky events.login (byl-li tam)" );                         
                    $this->fileLogger?->error($e->getMessage());  
                }  
                catch (ConnectionException $e) {
                    // výpadek spojení není odhlášení; lokální řádek se doplní ze session; další pokus (a hláška) až po intervalu
                    $security->setInfo(LoginSyncConfig::INFO_LAST_VALIDATE, ['login' => $validatedUserName, 'at' => $now,
                        'role' => $last['role'] ?? null, 'ok' => false]);
                    $this->loginService->setAddUserNameToEventsLogin($validatedUserName);
                    $this->fileLogger?->error($e->getMessage());
                    $this->reportFailedHttpSync();
                }
            }
            else{   //neni  $validatedUserName                  
                $this->fileLogger?->notice("Nevalidováno - Nikdo není přihlašený." );                                
            }   
        }                
    }
                          
    
  
    /**
     * 
     * @param ServerRequestInterface $request
     * @param SecurityInterface $security
     * @param string $validatedUserName
     * @return void
     */
    /**
     * Viditelnost protected kvůli testu reakce na výjimku bez skutečného HTTP.
     */
    protected function validateUserByAuthServer( ServerRequestInterface $request, string $validatedUserName ): ?string {
        $res = $this->authClient->validUser($request, $validatedUserName);     // ConnectionException při výpadku / odmítnutí
        if (!$res['valid']) {
            throw new ValidatingException("validateUserByAuthServer: Uživatel není validní.");
        }
        return $res['role'];
    }

    /**
     * Z1b (#249): přihlášený administrátor events (role z ConfigurationEvents::loginSync()['adminRoles']) spustí úplnou
     * synchronizaci účtů auth → events.login, nejvýš jednou za intervalSeconds (čas poslední v session). Výpadek auth
     * = upozornění, stránka se sestaví s dosavadními daty; další pokus až po intervalu.
     */
    private function synchronizeForAdministrator(ServerRequestInterface $request, SecurityInterface $security, ?string $role): void {
        if (!$this->syncConfig->isAdminRole($role)) {
            return;
        }
        $now = time();
        $last = $security->getInfo(LoginSyncConfig::INFO_LAST_SYNC);
        if (!$this->syncConfig->isDue(is_int($last) ? $last : null, $now)) {
            return;
        }
        $security->setInfo(LoginSyncConfig::INFO_LAST_SYNC, $now);
        try {
            $res = $this->loginService->synchronizeWithAuth($this->synchronizationLogins($request));
            $this->fileLogger?->info("Synchronizace účtů auth → events: přidáno {$res['added']}, označeno {$res['removed']}, role změněna {$res['roleChanged']}.");
        } catch (ConnectionException $e) {
            $this->fileLogger?->error($e->getMessage());
            $this->reportFailedHttpSync('Spojení s auth serverem se nezdařilo – seznam účtů nemusí být aktuální (synchronizace proběhne znovu za chvíli, nebo použijte Synchro).');
        }
    }

    /** Účty z auth; viditelnost protected kvůli testům bez skutečného HTTP. */
    protected function synchronizationLogins(ServerRequestInterface $request): array {
        return $this->authClient->logins($request);
    }

     /**
     * Pomocná metoda - získá base path z objektu UriInfo, který byl vložen do requestu jako atribut s jménem AppFactory::URI_INFO_ATTRIBUTE_NAME v AppFactory.
     *
     * @return UriInfoInterface
     */
     private function getUriInfo(ServerRequestInterface $request): UriInfoInterface {
        $uriInfo = $request->getAttribute(Request::URI_INFO_ATTRIBUTE_NAME);
        if (! $uriInfo instanceof UriInfoInterface) {
            throw new LogicException("Atribut requestu ".Request::URI_INFO_ATTRIBUTE_NAME." neobsahuje objekt typu ".UriInfoInterface::class.".");
        }
        return $uriInfo;
    }

    /**
     * Výpadek HTTP synchronizace. Zpráva se hned uloží do flash, protože cascade
     * požadavek session zavře dřív, než FlashStatus stihne storeMessages().
     */
    private function reportFailedHttpSync(string $message = 'Spojení s auth serverem se nezdařilo, účet se nepodařilo synchronizovat. Přihlášení zůstává.'): void {
        $flash = $this->statusFlashRepo->get();
        if ($flash === null) {
            return;
        }
        $flash->setMessage($message, FlashSeverityEnum::WARNING);
        $flash->storeMessages();
    }
    
     
}
