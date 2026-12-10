<?php
namespace Events\Service;

use Events\Service\LoginServiceInterface;
use Events\Model\Repository\LoginRepoInterface;
use Events\Model\Entity\Login;
use Events\Model\Entity\LoginInterface;
use Pes\Logger\FileLogger;


/**
 * Description of LoginService
 *
 * @author vlse2610
 */
class LoginService implements LoginServiceInterface {
    private $loginRepo;
    private $fileLogger;    
    
    public function __construct(                        
            LoginRepoInterface $loginRepo,  
            ?FileLogger $fileLogger = null           
            ) {        
        $this->loginRepo = $loginRepo;
        $this->fileLogger = $fileLogger;     
    } 
    
     
    #[\Override]
    public function setDeleteUserNameFromEventsLogin(string $loginName): void {            
        $login = $this->loginRepo->get($loginName);
        if ($login) {                                                
            $login->setDeletedDueToAuth('1');
            $login->setLoginName($loginName . '_deleted_' . date("Ymd_His") );    
        }                  
//        $this->fileLogger?->notice("* " .$loginName . " není validní uživatel (není v single_login)." .
//                                   " - a byl 'vymazán' z tabulky events.login (byl-li tam)" );                   
    }
        
    
    /**
     * Přidá přihlašovací jméno do events.login (když tam není); Z1b: $role = role z auth – uloží / aktualizuje auth_role
     * (null = role neznámá, ponechá uloženou).
     */
    #[\Override]
    public function setAddUserNameToEventsLogin(string $loginName, ?string $role = null): void {
        $login = $this->loginRepo->get($loginName);
        if ($login) {     //je v tabulce events.login
            if ($role !== null && $login->getAuthRole() !== $role) {
                $login->setAuthRole($role);
            }
        }
        else {    //neni v tabulce events.login
            /**  @var LoginInterface $login */
            $login =  new Login();
            $login->setDeletedDueToAuth(0);
            $login->setLoginName($loginName);
            $login->setAuthRole($role);
            $this->loginRepo->add($login);
        }
    }

    /**
     * Z1b (#249): úplná synchronizace events.login podle seznamu účtů z auth (AuthSyncClient::logins()).
     * Chybějící přidá (s rolí), změněnou roli aktualizuje, přebývající platné označí deleted_due_to_auth (a přejmenuje
     * jako dosud). Účty už označené jako smazané nechá.
     *
     * @param array<string, ?string> $authLogins přihlašovací jméno => role
     * @return array{added: int, removed: int, roleChanged: int}
     */
    #[\Override]
    public function synchronizeWithAuth(array $authLogins): array {
        $result = ['added' => 0, 'removed' => 0, 'roleChanged' => 0];
        $present = [];
        foreach ($this->loginRepo->findAll() as $login) {
            /** @var LoginInterface $login */
            if ((string) $login->getDeletedDueToAuth() !== '0') {
                continue;
            }
            $name = $login->getLoginName();
            if (!array_key_exists($name, $authLogins)) {
                $this->setDeleteUserNameFromEventsLogin($name);
                $result['removed']++;
                continue;
            }
            $present[$name] = true;
            if ($login->getAuthRole() !== $authLogins[$name]) {
                $login->setAuthRole($authLogins[$name]);
                $result['roleChanged']++;
            }
        }
        $this->loginRepo->flush();     // přejmenované (smazané) a změněné role před přidáním nových – jako dosud Synchro
        foreach ($authLogins as $name => $role) {
            if (!isset($present[$name])) {
                $this->setAddUserNameToEventsLogin((string) $name, $role);
                $result['added']++;
            }
        }
        return $result;
    }

}
