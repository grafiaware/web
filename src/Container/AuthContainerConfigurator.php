<?php
namespace Container;

use Site\ConfigurationCache;

// kontejner
use Pes\Container\ContainerConfiguratorAbstract;
use Psr\Container\ContainerInterface;   // pro parametr closure function(ContainerInterface $c) {}





// logger
use Pes\Logger\FileLogger;

// user - ze session
use Auth\Model\Entity\Credentials;

// rowdata
use Pes\Model\RowData\PdoRowData;

//builder
use Pes\Model\Builder\Sql;

//login & credentials - db
use Auth\Model\Dao\CredentialsDao;
use Auth\Model\Hydrator\CredentialsHydrator;
use Auth\Model\Repository\CredentialsRepo;

use Auth\Model\Dao\LoginDao;
use Auth\Model\Hydrator\LoginHydrator;
use Auth\Model\Repository\LoginRepo;

use Auth\Model\Hydrator\LoginChildCredentialsHydrator;
use Auth\Model\Repository\LoginAggregateCredentialsRepo;
use Auth\Model\Repository\Association\CredentialsAssociation;

use Auth\Model\Dao\RegistrationDao;
use Auth\Model\Hydrator\RegistrationHydrator;
use Auth\Model\Repository\RegistrationRepo;
use Auth\Model\Dao\LoginTokenDao;
use Auth\Service\LoginTokenService;
use Auth\Service\Remember\RememberLoginService;
use Auth\Model\Dao\Consent\ConsentDao;
use Auth\Service\Consent\ConsentService;
use Auth\Service\Consent\EventsConsentClient;
use Auth\Service\Consent\ConsentDeletionService;
use Auth\Middleware\Login\Controler\ConsentAdminControler;
use Access\Consent\ConsentConfig;
use Auth\Service\LoginNameGenerator;
use Auth\Service\DisplayNameService;
use Auth\Service\AccountService;
use Auth\Service\EventsLoginWriter;
use Auth\Service\AuthSyncService;
use Access\AuthSync\AuthSyncKey;
use Auth\Service\UnconfirmedRegistrationCleaner;
use Auth\Model\Dao\LoginProfileDao;
use Auth\Model\Dao\RegistrationSourceDao;
use Auth\Service\RegistrationSourceService;
use Auth\Service\Source\VisitSourceStore;

use Auth\Model\Hydrator\LoginChildRegistrationHydrator;
use Auth\Model\Repository\LoginAggregateRegistrationRepo;
use Auth\Model\Repository\Association\RegistrationAssociation;

use Auth\Model\Repository\LoginAggregateFullRepo;

use Auth\Model\Dao\LoginAggregateReadonlyDao;
use Auth\Model\Hydrator\LoginAggregateHydrator;
use Auth\Model\Repository\LoginAggregateReadonlyRepo;

use Auth\Model\Dao\RoleDao;
use Auth\Model\Hydrator\RoleHydrator;
use Auth\Model\Repository\RoleRepo;

// database
use Pes\Database\Handler\Account;
use Pes\Database\Handler\AccountInterface;
use Pes\Database\Handler\ConnectionInfo;
use Pes\Database\Handler\DbTypeEnum;
use Pes\Database\Handler\DsnProvider\DsnProviderMysql;
use Pes\Database\Handler\OptionsProvider\OptionsProviderMysql;
use Pes\Database\Handler\AttributesProvider\AttributesProvider;
use Pes\Database\Handler\Handler;
use Pes\Database\Handler\HandlerInterface;


// controller
use Auth\Middleware\Login\Controler\LoginLogoutControler;
use Auth\Middleware\Login\Controler\LoginLinkControler;
use Auth\Middleware\Login\Controler\ConsentControler;
use Auth\Middleware\Login\Controler\DisplayNameControler;
use Auth\Middleware\Login\Controler\AccountControler;
use Auth\Middleware\Login\Controler\SetPasswordControler;
use Auth\Middleware\Login\Controler\UnconfirmedRegistrationControler;
use Auth\Middleware\AuthMail\Controler\AuthMailControler;
use Auth\Middleware\Login\Controler\RegistrationControler;
use Auth\Middleware\Login\Controler\ConfirmControler;
use Auth\Middleware\Login\Controler\PasswordControler;
use Auth\Middleware\Login\Controler\AuthControler;
use Auth\Middleware\Login\Controler\ComponentStaticControler;
use Auth\Middleware\Login\Controler\ComponentAuthControler;
use Auth\Middleware\Login\Controler\QrImageControler;
use Auth\Middleware\Login\Controler\SynchroControler;

// authenticator
use Auth\Authenticator\AuthenticatorInterface;
use Auth\Authenticator\DbAuthenticator;
use Auth\Authenticator\DbHashAuthenticator;

// QR code
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Factory\QrCodeFactory;
use Endroid\QrCode\Writer\PngWriter;
use Auth\Service\Qr\QrImageGenerator;

// repo
use Status\Model\Repository\StatusSecurityRepo;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Model\Repository\StatusFlashRepo;

// Access
use Access\AccessPresentation;
use Access\AccessPresentationInterface;
use Access\Enum\AccessPresentationEnum;

//components
use Component\View\ElementComponent;
use Component\Renderer\Html\NoPermittedContentRenderer;
use Component\Renderer\Html\NoContentForStatusRenderer;

use Auth\Component\View\LoginComponent;
use Auth\Component\View\LogoutComponent;
use Auth\Component\View\RegisterComponent;

//view model
use Component\ViewModel\StatusViewModel;
use Auth\Component\ViewModel\LoginViewModel;
use Auth\Component\ViewModel\LogoutViewModel;

// configuration
use Configuration\ComponentConfiguration;
use Configuration\ComponentConfigurationInterface;

// renderer kontejner
use Pes\Container\Container;
use Container\RendererContainerConfigurator;

// template renderer container
use Pes\View\Renderer\Container\TemplateRendererContainer;
// template
use Pes\View\Template\PhpTemplate;
use Template\Compiler\TemplateCompiler;

use Pes\View\View;

/**
 *
 *
 * @author pes2704
 */
class AuthContainerConfigurator extends ContainerConfiguratorAbstract {

    public function getParams(): iterable {
        return array_merge(
            ConfigurationCache::login(),
            ConfigurationCache::webComponent(), // hodnoty jsou použity v kontejneru pro službu, která generuje ComponentConfiguration objekt (viz getSrvicecDefinitions)
        );
    }

    public function getAliases(): iterable {
        return [
            AccountInterface::class => Account::class,
            HandlerInterface::class => Handler::class,
            AuthenticatorInterface::class => DbHashAuthenticator::class,
            // components
            'login' => LoginComponent::class,
            'logout' => LogoutComponent::class,
            'register' => RegisterComponent::class
        ];
    }

    public function getServicesOverrideDefinitions(): iterable {
        return [
            //
//            'AuthDbLogger' => function(ContainerInterface $c) {
//                return FileLogger::getInstance($c->get('auth.logs.database.directory'), $c->get('auth.logs.database.file'), FileLogger::REWRITE_LOG); //new NullLogger();
//            },

            ## !!!!!! Objekty Account a Handler musí být v kontejneru vždy definovány jako service (tedy vytvářeny jako singleton) a nikoli
            #         jako factory. Pokud definuji jako factory, múže vzniknou řada objektů Account a Handler, které vznikly s použití
            #         údajů jméno a hesli k databázovému účtu. Tyto údaje jsou obvykle odvozovány od uživatele přihlášeného  k aplikaci.
            #         Při odhlášení uživatele, tedy při změně bezpečnostního kontextu je pak nutné smazat i takové objety, jinak může dojít
            #         k přístupu k databázi i po odhlášení uživatele. Takové smazání není možné zajistit, pokud objektů Account a Handler vznikne více.
            ##
            // database account
            Account::class => function(ContainerInterface $c) {
                return new Account($c->get('auth.db.account.everyone.name'), $c->get('auth.db.account.everyone.password'));
            },

            // database
                ## konfigurována dvě připojení k databázi - jedno pro vývoj a druhé pro běh na produkčním stroji
                ## pro loginmiddleware se používá zde definovaný Account, ostatní objekty jsou společné - z App kontejneru
            Handler::class => function(ContainerInterface $c) : HandlerInterface {
                return new Handler(
                        $c->get(Account::class),
                        $c->get(ConnectionInfo::class),
                        $c->get(DsnProviderMysql::class),
                        $c->get(OptionsProviderMysql::class),
                        $c->get(AttributesProvider::class),
                        $c->get('AuthDbLogger'));
            },
        ];
    }

    /** A9: logger pro auditní logy Auth (FileLogger, připojuje do jednoho souboru). */
    private static function auditLogger(ContainerInterface $c, string $file): \Pes\Logger\FileLogger {
        return \Pes\Logger\FileLogger::getInstance(
            $c->has('auth.logs.directory') ? $c->get('auth.logs.directory') : 'Logs/Auth',
            $file, \Pes\Logger\FileLogger::APPEND_TO_LOG);
    }

    public function getServicesDefinitions(): iterable {
        return [
            Sql::class => function(ContainerInterface $c) {
                return new Sql();
            },

            // db login & credentials repo

            LoginDao::class => function(ContainerInterface $c) {
                return new LoginDao(
                        $c->get(Handler::class),
                        $c->get(Sql::class),
                        PdoRowData::class);
            },
            LoginHydrator::class => function(ContainerInterface $c) {
                return new LoginHydrator();
            },
            LoginRepo::class => function(ContainerInterface $c) {
                   return new LoginRepo($c->get(LoginDao::class), $c->get(LoginHydrator::class));
            },            

            CredentialsDao::class => function(ContainerInterface $c) {
                return new CredentialsDao(
                        $c->get(Handler::class),
                        $c->get(Sql::class),
                        PdoRowData::class);
            },
            CredentialsHydrator::class => function(ContainerInterface $c) {
                return new CredentialsHydrator();
            },
            CredentialsRepo::class => function(ContainerInterface $c) {
                return new CredentialsRepo($c->get(CredentialsDao::class), $c->get(CredentialsHydrator::class));
            },

            LoginAggregateReadonlyDao::class => function(ContainerInterface $c) {
                return new LoginAggregateReadonlyDao(
                        $c->get(Handler::class),
                        $c->get(Sql::class),
                        PdoRowData::class);
            },
            LoginAggregateHydrator::class => function(ContainerInterface $c) {
                return new LoginAggregateHydrator();
            },
            LoginAggregateReadonlyRepo::class => function(ContainerInterface $c) {
                return new LoginAggregateReadonlyRepo(
                        $c->get(LoginAggregateReadonlyDao::class),
                        $c->get(LoginAggregateHydrator::class),
                        $c->get(CredentialsHydrator::class)
                        );
            },

            LoginAggregateCredentialsRepo::class => function(ContainerInterface $c) {
                        $repo = new LoginAggregateCredentialsRepo(
                        $c->get(LoginDao::class),
                        $c->get(LoginHydrator::class)
                        );
                $assotiation = new CredentialsAssociation($c->get(CredentialsRepo::class));
                $repo->registerOneToOneAssociation($assotiation);
                return $repo;
            },

            RegistrationDao::class => function(ContainerInterface $c) {
                return new RegistrationDao(
                        $c->get(Handler::class),
                        $c->get(Sql::class),
                        PdoRowData::class);
            },
            RegistrationHydrator::class => function(ContainerInterface $c) {
                return new RegistrationHydrator();
            },
            RegistrationRepo::class => function(ContainerInterface $c) {
                return new RegistrationRepo($c->get(RegistrationDao::class), $c->get(RegistrationHydrator::class));
            },
            LoginTokenDao::class => function(ContainerInterface $c) {
                return new LoginTokenDao(
                        $c->get(Handler::class),
                        $c->get(Sql::class),
                        PdoRowData::class);
            },
            LoginTokenService::class => function(ContainerInterface $c) {
                return new LoginTokenService($c->get(LoginTokenDao::class));
            },
            ConsentDao::class => function(ContainerInterface $c) {   // C1 souhlasy
                return new ConsentDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            ConsentService::class => function(ContainerInterface $c) {
                return new ConsentService($c->get(ConsentDao::class), ConsentConfig::fromConfiguration());
            },
            RememberLoginService::class => function(ContainerInterface $c) {   // A10 Zůstat přihlášen
                return RememberLoginService::fromConfiguration($c->get(LoginTokenService::class), $c->get(LoginTokenDao::class));
            },
            LoginProfileDao::class => function(ContainerInterface $c) {
                return new LoginProfileDao(
                        $c->get(Handler::class),
                        $c->get(Sql::class),
                        PdoRowData::class);
            },
            DisplayNameService::class => function(ContainerInterface $c) {
                return new DisplayNameService($c->get(LoginProfileDao::class));
            },
            // F1 (#47): zdroj registrace
            RegistrationSourceDao::class => function(ContainerInterface $c) {
                return new RegistrationSourceDao(
                        $c->get(Handler::class),
                        $c->get(Sql::class),
                        PdoRowData::class);
            },
            RegistrationSourceService::class => function(ContainerInterface $c) {
                return new RegistrationSourceService($c->get(RegistrationSourceDao::class));
            },
            VisitSourceStore::class => function(ContainerInterface $c) {
                return new VisitSourceStore($c->get(\Pes\Session\SessionStatusHandlerInterface::class),
                    max(1, (int) (\Site\ConfigurationCache::promo()['sourceCookieDays'] ?? 30)));
            },
            AccountService::class => function(ContainerInterface $c) {
                $auth = \Site\ConfigurationCache::auth();
                return new AccountService(
                        $c->get(LoginDao::class),
                        $c->get(CredentialsDao::class),
                        $c->get(RegistrationDao::class),
                        $c->get(RoleDao::class),
                        $c->get(LoginNameGenerator::class),
                        $c->get(DisplayNameService::class),
                        $c->get(LoginTokenService::class),
                        new EventsLoginWriter(),
                        $auth['passwordPattern'],
                        $auth['passwordInfo'],
                        \Auth\Service\RoleGrantPolicy::fromConfiguration(),   // A9
                        $c->get(LoginProfileDao::class),
                        $c->get(\Auth\Service\AccountChangeLog::class),
                        $c->get(\Auth\Service\RoleChangeLog::class));
            },
            UnconfirmedRegistrationCleaner::class => function(ContainerInterface $c) {
                return new UnconfirmedRegistrationCleaner(
                        $c->get(RegistrationDao::class),
                        \Pes\Logger\FileLogger::getInstance(
                            $c->has('auth.logs.directory') ? $c->get('auth.logs.directory') : 'Logs/Auth',
                            'UnconfirmedRegistrations.log', \Pes\Logger\FileLogger::APPEND_TO_LOG));
            },
            LoginNameGenerator::class => function(ContainerInterface $c) {
                $loginDao = $c->get(LoginDao::class);
                return new LoginNameGenerator(fn(string $loginName) => $loginDao->get(['login_name' => $loginName]) !== null);
            },
                    
           //-------------------------------------------------------------         
            RoleDao::class => function(ContainerInterface $c) {
                return new RoleDao(
                        $c->get(Handler::class),
                        $c->get(Sql::class),
                        PdoRowData::class);                
            },
            RoleHydrator::class => function(ContainerInterface $c) {
                return new RoleHydrator();
            },
                    
            RoleRepo::class => function(ContainerInterface $c) {
                return new RoleRepo($c->get(RoleDao::class), $c->get(RoleHydrator::class));
            },
                                        
                   

            LoginAggregateRegistrationRepo::class => function(ContainerInterface $c) {
                $repo = new LoginAggregateRegistrationRepo(
                        $c->get(LoginDao::class),
                        $c->get(LoginHydrator::class)
                        );
                $assotiation = new RegistrationAssociation($c->get(RegistrationRepo::class));
                $repo->registerOneToOneAssociation($assotiation);
                return $repo;
            },

            LoginAggregateFullRepo::class => function(ContainerInterface $c) {
                $repo = new LoginAggregateFullRepo(
                        $c->get(LoginDao::class),
                        $c->get(LoginHydrator::class));

//                        $c->get(CredentialsRepo::class),
//                        $c->get(LoginChildCredentialsHydrator::class),
//                        $c->get(RegistrationRepo::class),
                $assotiation = new RegistrationAssociation($c->get(RegistrationRepo::class));
                $repo->registerOneToOneAssociation($assotiation);
                $assotiation = new CredentialsAssociation($c->get(CredentialsRepo::class));
                $repo->registerOneToOneAssociation($assotiation);
                return $repo;
            },

                    
//--------------------------------------------------------                    
            DbAuthenticator::class => function(ContainerInterface $c) {
                return new DbAuthenticator($c->get(CredentialsDao::class));
            },
            DbHashAuthenticator::class => function(ContainerInterface $c) {
                return new DbHashAuthenticator($c->get(CredentialsDao::class));
            },
//---------------------------------------------------------------------------
//QR
            QrImageGenerator::class => function(ContainerInterface $c) {
                return new QrImageGenerator();
            },
//---------------------------------------------------------------------------
            // front kontrolery
            // #170 (ADR 004): administrace mimo menu Red
            \Auth\Middleware\Login\Controler\AdminPageControler::class => function(ContainerInterface $c) {
                return (new \Auth\Middleware\Login\Controler\AdminPageControler($c->get(StatusSecurityRepo::class), $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class), $c->get(AccessPresentation::class)))->injectContainer($c);
            },
            ComponentStaticControler::class => function(ContainerInterface $c) {
                return (new ComponentStaticControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
                        $c->get(AccessPresentation::class)
                        )
                    )->injectContainer($c);  // inject component kontejner
            },
            ComponentAuthControler::class => function(ContainerInterface $c) {
                return (new ComponentAuthControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
                        $c->get(AccessPresentation::class)
                        )
                    )->injectContainer($c);  // inject component kontejner
            },

            QrImageControler::class => function(ContainerInterface $c) {
                return new QrImageControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
                        $c->get(AccessPresentation::class)
                )->injectContainer($c);  // inject component kontejner
            },
            // Z1b (#249): synchronizace účtů do events – data z auth DB, sdílené tajemství z konfigurace
            AuthSyncService::class => function(ContainerInterface $c) {
                return new AuthSyncService($c->get(LoginDao::class), $c->get(CredentialsDao::class));
            },
            SynchroControler::class =>   function(ContainerInterface $c) {
                return (new SynchroControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
                        $c->get(AuthSyncService::class),
                        AuthSyncKey::fromConfig(ConfigurationCache::auth()['authSync'] ?? null)
                        )
                    )->injectContainer($c);  // inject component kontejner
            },        
                    
                    
            // FrontControler (POST)
            LoginLogoutControler::class => function(ContainerInterface $c) {
                return (new LoginLogoutControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
                        $c->get(LoginAggregateFullRepo::class),
                        $c->get(DbHashAuthenticator::class),
                        $c->get(DbAuthenticator::class))
                    )->injectContainer($c);  // inject component kontejner
                    ;
            },
            AuthMailControler::class => function(ContainerInterface $c) {      // #201: /authmail
                return (new AuthMailControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class))
                    )->injectContainer($c);
            },
            RegistrationControler::class => function(ContainerInterface $c) {
                return (new RegistrationControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
                        $c->get(LoginAggregateRegistrationRepo::class))
                    )->injectContainer($c);  // inject component kontejner
                    ;
            },
            AccountControler::class => function(ContainerInterface $c) {
                return (new AccountControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
                        $c->get(AccountService::class))
                    )->injectContainer($c);  // inject component kontejner
            },
            UnconfirmedRegistrationControler::class => function(ContainerInterface $c) {
                return (new UnconfirmedRegistrationControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
                        $c->get(UnconfirmedRegistrationCleaner::class),
                        \Auth\Service\RoleGrantPolicy::fromConfiguration())   // A3 + A9: kdo smí spustit úklid
                    )->injectContainer($c);  // inject component kontejner
            },
            SetPasswordControler::class => function(ContainerInterface $c) {
                return (new SetPasswordControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
                        $c->get(LoginTokenService::class),
                        $c->get(LoginAggregateFullRepo::class))
                    )->injectContainer($c);  // inject component kontejner
            },
            DisplayNameControler::class => function(ContainerInterface $c) {
                return (new DisplayNameControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
                        $c->get(DisplayNameService::class))
                    )->injectContainer($c);  // inject component kontejner
            },
            // B1 (#234): obsluha veletrhu
            \Auth\Model\Dao\Staff\StaffDao::class => function(ContainerInterface $c) {
                return new \Auth\Model\Dao\Staff\StaffDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            \Auth\Service\Staff\StaffAccessService::class => function(ContainerInterface $c) {
                return new \Auth\Service\Staff\StaffAccessService($c->get(\Auth\Model\Dao\Staff\StaffDao::class), $c->get(LoginTokenService::class));
            },
            \Auth\Middleware\Login\Controler\StaffControler::class => function(ContainerInterface $c) {
                return (new \Auth\Middleware\Login\Controler\StaffControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
                        $c->get(\Auth\Service\Staff\StaffAccessService::class),
                        $c->get(LoginAggregateFullRepo::class))
                    )->injectContainer($c);
            },
            \Auth\Middleware\Login\Controler\StaffAdminControler::class => function(ContainerInterface $c) {
                return (new \Auth\Middleware\Login\Controler\StaffAdminControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
                        $c->get(\Auth\Service\Staff\StaffAccessService::class),
                        $c->get(QrImageGenerator::class))
                    )->injectContainer($c);
            },
            EventsConsentClient::class => function(ContainerInterface $c) {   // C1 – volání events
                return EventsConsentClient::fromConfiguration();
            },
            ConsentDeletionService::class => function(ContainerInterface $c) {
                return new ConsentDeletionService($c->get(ConsentService::class), $c->get(ConsentDao::class), $c->get(EventsConsentClient::class));
            },
            ConsentAdminControler::class => function(ContainerInterface $c) {
                return (new ConsentAdminControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
                        $c->get(ConsentService::class),
                        $c->get(ConsentDeletionService::class))
                    )->injectContainer($c);
            },
            ConsentControler::class => function(ContainerInterface $c) {   // C1 souhlasy
                return (new ConsentControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
                        $c->get(ConsentService::class))
                    )->injectContainer($c);
            },
            LoginLinkControler::class => function(ContainerInterface $c) {
                return (new LoginLinkControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
                        $c->get(LoginTokenService::class),
                        $c->get(LoginAggregateFullRepo::class))
                    )->injectContainer($c);  // inject component kontejner
            },
            ConfirmControler::class => function(ContainerInterface $c) {
                return (new ConfirmControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
                        $c->get(LoginAggregateCredentialsRepo::class),
                        $c->get(RegistrationRepo::class))
                    )->injectContainer($c);  // inject component kontejner
                    ;
            },
            PasswordControler::class => function(ContainerInterface $c) {
                return (new PasswordControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
//                        $c->get(LoginAggregateCredentialsRepo::class),
//                        $c->get(LoginAggregateRegistrationRepo::class),
                        $c->get(LoginAggregateFullRepo::class) ,
                        $c->get(AuthenticatorInterface::class))
                    )->injectContainer($c);  // inject component kontejner
                    ;
            },
                    
            AuthControler::class => function(ContainerInterface $c) {
                return (new AuthControler(
                        $c->get(StatusSecurityRepo::class),
                        $c->get(StatusFlashRepo::class),
                        $c->get(StatusPresentationRepo::class),
                        $c->get(RoleRepo::class ),                       
                        $c->get(CredentialsRepo::class ))          
                    )->injectContainer($c)  // inject component kontejner
                    ->setRoleChangeLog($c->get(\Auth\Service\RoleChangeLog::class));
            },        
            // A9: logy (docs/vp/zadani/A9.md) – bez hesel, tokenů a e-mailů
            \Auth\Service\RoleChangeLog::class => function(ContainerInterface $c) {
                return new \Auth\Service\RoleChangeLog(self::auditLogger($c, 'RoleChanges.log'));
            },
            \Auth\Service\AccountChangeLog::class => function(ContainerInterface $c) {
                return new \Auth\Service\AccountChangeLog(self::auditLogger($c, 'AccountChanges.log'));
            },
            \Auth\Service\LoginThrottle::class => function(ContainerInterface $c) {
                $auth = \Site\ConfigurationCache::auth();
                return new \Auth\Service\LoginThrottle($c->get(LoginProfileDao::class),
                        (int) ($auth['loginThrottleFreeAttempts'] ?? 5),
                        (int) ($auth['loginThrottleBaseSeconds'] ?? 30),
                        (int) ($auth['loginThrottleMaxSeconds'] ?? 900));
            },
            \Auth\Service\GlobalRoleGrantor::class => function(ContainerInterface $c) {
                return \Auth\Service\GlobalRoleGrantor::fromConfiguration();
            },
            \Auth\Service\LoginLog::class => function(ContainerInterface $c) {
                return new \Auth\Service\LoginLog(self::auditLogger($c, 'LoginSelf.log'), self::auditLogger($c, 'LoginAdmin.log'));
            },

            // configuration - používá parametry nastavené metodou getParams()
            ComponentConfiguration::class => function(ContainerInterface $c) {
                return new ComponentConfiguration(
                        $c->get('logs.directory'),
                        $c->get('logs.render'),
                        $c->get('logs.type'),
                        $c->get('templates')
                    );
            },
            LoginViewModel::class => function(ContainerInterface $c) {
                return new LoginViewModel(
                        $c->get(StatusViewModel::class)
                    );
            },
            LogoutViewModel::class => function(ContainerInterface $c) {
                return new LogoutViewModel(
                        $c->get(StatusViewModel::class)
                    );
            },                    
        ####
        # renderer container
        #
            'rendererContainer' => function(ContainerInterface $c) {
                // POZOR - TemplateRendererContainer "má" - (->has() vrací true) - pro každé jméno service, pro které existuje třída!
                // služby RendererContainerConfigurator, které jsou přímo jménem třídy (XxxRender::class) musí být konfigurovány v metodě getServicesOverrideDefinitions()
                return (new RendererContainerConfigurator())->configure(new Container(new TemplateRendererContainer()));
            },                    
            TemplateCompiler::class => function(ContainerInterface $c) {
                return new TemplateCompiler();
            },                    
            View::class => function(ContainerInterface $c) {
                return new View();
            },                        
        ];
    }
    
    public function getFactoriesDefinitions(): iterable {
        return [

            LoginComponent::class => function(ContainerInterface $c) {
                /** @var ComponentConfigurationInterface $configuration */
                $configuration = $c->get(ComponentConfiguration::class);
                $component = new LoginComponent($configuration);
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                if($accessPresentation->isAllowed(LoginComponent::class, AccessPresentationEnum::DISPLAY)) {
                    $component->setData($c->get(LoginViewModel::class));
                    $component->setTemplate(new PhpTemplate($configuration->getTemplate('login')));
                } else {
                    $component->setRendererName(NoContentForStatusRenderer::class);
                }
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
            LogoutComponent::class => function(ContainerInterface $c) {
                /** @var ComponentConfigurationInterface $configuration */
                $configuration = $c->get(ComponentConfiguration::class);
                $component = new LogoutComponent($configuration);
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                if($accessPresentation->isAllowed(LogoutComponent::class, AccessPresentationEnum::DISPLAY)) {
                    $component->setData($c->get(LogoutViewModel::class));
                    $component->setTemplate(new PhpTemplate($configuration->getTemplate('logout')));
                } else {
                    $component->setRendererName(NoContentForStatusRenderer::class);
                }
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
            RegisterComponent::class => function(ContainerInterface $c) {
                /** @var ComponentConfigurationInterface $configuration */
                $configuration = $c->get(ComponentConfiguration::class);
                $component = new RegisterComponent($configuration);
                /** @var AccessPresentationInterface $accessPresentation */
                $accessPresentation = $c->get(AccessPresentation::class);
                if($accessPresentation->isAllowed(RegisterComponent::class, AccessPresentationEnum::DISPLAY)) {
                    $component->setTemplate(new PhpTemplate($configuration->getTemplate('register')));
                } else {
                    $component->setRendererName(NoContentForStatusRenderer::class);
                }
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },       
        ####
        # Element komponenty - vždy zobrazeny
        #
        #
            ElementComponent::class => function(ContainerInterface $c) {
                $component = new ElementComponent($c->get(ComponentConfiguration::class));
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },
            ElementInheritDataComponent::class => function(ContainerInterface $c) {
                $component = new ElementInheritDataComponent($c->get(ComponentConfiguration::class));
                $component->setRendererContainer($c->get('rendererContainer'));
                return $component;
            },                                        
        ];
    }    
}
