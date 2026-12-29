<?php

namespace Container;

use Site\ConfigurationCache;

// kontejner
use Pes\Container\ContainerConfiguratorAbstract;
use Psr\Container\ContainerInterface;   // pro parametr closure function(ContainerInterface $c) {}

// logger
use Pes\Logger\FileLogger;

// session
use Pes\Session\SessionStatusHandler;
use Pes\Session\SessionStatusHandlerInterface;
use Pes\Session\SaveHandler\PhpLoggingSaveHandler;
use Pes\Session\SaveHandler\PhpSaveHandler;

// application
use Pes\Application\SessionServicesConfigurator;

// selector
use Pes\Application\Middleware\Selector;

use Pes\Application\Middleware\NoMatchedRouteRequestHandler;

// security context - použit v security status
use StatusManager\Observer\SecurityContextObjectsRemover;

//user - session
use Pes\Model\Entity\Credentials;
use Pes\Model\Entity\CredentialsInterface;

// entity
use Status\Model\Entity\Presentation;

// Access
use Access\AccessPresentation;
use Access\AccessPresentationInterface;
use Access\Enum\AccessPresentationEnum;

// dao
use Pes\Model\Dao\StatusDao;

// session unlock policy
use Status\Session\SessionUnlockPolicy;

// repo
use Status\Model\Repository\StatusSecurityRepo;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Model\Repository\StatusFlashRepo;

// viewmodel
use Component\ViewModel\StatusViewModel;
use Component\ViewModel\StatusViewModelInterface; //alias

// login aggregate ze session - přihlášený uživatel
use Auth\Model\Entity\LoginAggregateFullInterface;

// router
use Pes\Router\RouterInterface;
use Pes\Router\Router;
use Pes\Router\UrlPatternValidator;
use Pes\Router\MethodEnum;

use Pes\Router\Resource\ResourceRegistry;
use Pes\Router\Resource\ResourceRegistryInterface;
use Pes\Router\RouteSegmentGenerator;
use Application\Api\ApiRegistrator;

/**
 *
 *
 * @author pes2704
 */
class AppContainerConfigurator extends ContainerConfiguratorAbstract {

    public function getParams(): iterable {
        return ConfigurationCache::app();
    }

    public function getAliases(): iterable {
        return [
            SessionStatusHandlerInterface::class => SessionStatusHandler::class,
            CredentialsInterface::class => Credentials::class,
            RouterInterface::class => Router::class,
            ResourceRegistryInterface::class => ResourceRegistry::class,
            StatusViewModelInterface::class => StatusViewModel::class,
        ];
    }

    public function getServicesDefinitions(): iterable {
        return [

            #################################
            # Konfigurace proměnné pro ukládání údajů bezpečnostního kontextu do session
            #
//            'security_session_variable_name' => 'security_context',
            #
            #################################
            # Služby pro objekty session musí být vždy v aplikačním kontejneru.
            # Data session jsou používána jako globální a objekty SessionStatusHandler ani SaveHandler nejsou připraveny
            # na používání ve více instancích - používají interně PHP funkce pro práci se session a docházelo by ke kolizím při práci se session.
            // session handler
            'sessionLogger' => function(ContainerInterface $c) {
                return FileLogger::getInstance( $c->get('app.logs.directory'), $c->get('app.logs.session.file'), $c->get('app.logs.session.type'));
            },
            SessionStatusHandler::class => function(ContainerInterface $c) {
                ## startuje session ##
                // A10: délka session z konfigurace site (ConfigurationWeb::app() – app.session.*); bez klíčů beze změny
                $cookieParams = self::sessionLifetimeSetup($c);
                if (PES_DEVELOPMENT) {
                    $logger = $c->get('sessionLogger');
                    $sessionHandler = new SessionStatusHandler(
                        $c->get(SessionServicesConfigurator::SESSION_NAME_SERVICE),
                        new PhpLoggingSaveHandler($logger),
                        true, true, false, $cookieParams
//                            new PhpSaveHandler()
                    );
                    $sessionHandler->setLogger($logger);
                } else {
                    $sessionHandler = new SessionStatusHandler(
                        $c->get(SessionServicesConfigurator::SESSION_NAME_SERVICE),
                        new PhpSaveHandler(),
                        true, true, false, $cookieParams
                    );
                }
                return $sessionHandler;
            },

            // security context remover
            SecurityContextObjectsRemover::class => function(ContainerInterface $c) {
                return new SecurityContextObjectsRemover();
            },

            // model - pro data v session - dao používají všechny session repo v kontejnerech
            StatusDao::class => function(ContainerInterface $c) {
                return new StatusDao($c->get(SessionStatusHandler::class));
            },
            SessionUnlockPolicy::class => function(ContainerInterface $c) {
                return new SessionUnlockPolicy();
            },
            // session security status
            StatusSecurityRepo::class => function(ContainerInterface $c) {
                return new StatusSecurityRepo($c->get(StatusDao::class));
            },
            // session presentation status
            StatusPresentationRepo::class => function(ContainerInterface $c) {
                return new StatusPresentationRepo($c->get(StatusDao::class));
            },
            StatusFlashRepo::class => function(ContainerInterface $c) {
                return new StatusFlashRepo($c->get(StatusDao::class));
            },
        ####
        # StatusViewModel
        #
            StatusViewModel::class => function(ContainerInterface $c) {
                return new StatusViewModel(
                            $c->get(StatusSecurityRepo::class),
                            $c->get(StatusPresentationRepo::class),
                            $c->get(StatusFlashRepo::class)
//                        ,
//                            $c->get(ItemActionRepo::class)
                    );
            },
        ####
        # Access
        #
            AccessPresentation::class => function(ContainerInterface $c) {
                return new AccessPresentation($c->get(StatusViewModel::class));
            },
                    
            // session user - tato služba se používá pro vytvoření objetu Account a tedy pro připojení k databázi
            LoginAggregateFullInterface::class => function(ContainerInterface $c) {
                /** @var StatusSecurityRepo $securityStatusRepo */
                $securityStatusRepo = $c->get(StatusSecurityRepo::class);
                return $securityStatusRepo->getClone()->getLoginAggregate();    // jen ke čtení
            },

            // router
            MethodEnum::class => function(ContainerInterface $c) {
                return new MethodEnum();
            },
            UrlPatternValidator::class => function(ContainerInterface $c) {
                return new UrlPatternValidator();
            },
            Selector::class => function(ContainerInterface $c) {
                // middleware selector
                $selector = new Selector();
                if (PES_DEVELOPMENT) {
                    $selector->setLogger(FileLogger::getInstance($c->get('app.logs.directory'), $c->get('app.logs.selector.file'), $c->get('app.logs.selector.type')));
                }
                return $selector;
            },
            'noMatchedRouteLogger' => function(ContainerInterface $c) {
                return FileLogger::getInstance( $c->get('app.logs.directory'), $c->get('app.logs.nomatch.file'), $c->get('app.logs.nomatch.type'));
            },                    
            NoMatchedRouteRequestHandler::class => function(ContainerInterface $c) {
                return new NoMatchedRouteRequestHandler($c->get('noMatchedRouteLogger'));
            },
            Router::class => function(ContainerInterface $c) {
                $router = new Router();
                if (PES_DEVELOPMENT) {
                    $router->setLogger(FileLogger::getInstance($c->get('app.logs.directory'), $c->get('app.logs.router.file'), $c->get('app.logs.router.type')));
                }
                return $router;
            },
            ResourceRegistry::class => function(ContainerInterface $c) {
                return new ResourceRegistry();
            },
            ApiRegistrator::class => function(ContainerInterface $c) {
                return new ApiRegistrator($c->get(MethodEnum::class), $c->get(UrlPatternValidator::class));
            },
            RouteSegmentGenerator::class => function(ContainerInterface $c) {
                return new RouteSegmentGenerator($c->get(ResourceRegistry::class));
            },
        ];
    }

    /**
     * A10 (docs/vp/zadani/A10.md): dlouhá session (např. na den veletrhu) – klíče v ConfigurationWeb::app() site:
     * - `app.session.lifetime` – životnost cookie session v sekundách (0 = do zavření prohlížeče, výchozí pes-session),
     * - `app.session.gcMaxLifetime` – po kolika sekundách nečinnosti smí PHP data session smazat (výchozí php.ini, typicky 1440),
     * - `app.session.savePath` – vlastní složka pro soubory session (relativně ke kořeni aplikace); na sdíleném hostingu
     *   nutná, jinak data smaže úklid jiného webu s kratší dobou. Kořen aplikace je i kořen webu – do složky se zapíše
     *   .htaccess „Require all denied“; lépe je zadat absolutní cestu mimo kořen webu.
     * Bez klíčů (ostatní sites) se nic nemění. Vrací parametry cookie pro SessionStatusHandler.
     *
     * @return array<string, mixed>
     */
    public static function sessionLifetimeSetup(ContainerInterface $c): array {
        $lifetime = $c->has('app.session.lifetime') ? (int) $c->get('app.session.lifetime') : 0;
        $gc = $c->has('app.session.gcMaxLifetime') ? (int) $c->get('app.session.gcMaxLifetime') : 0;
        $savePath = $c->has('app.session.savePath') ? (string) $c->get('app.session.savePath') : '';
        if ($savePath !== '' && session_status() !== PHP_SESSION_ACTIVE) {
            if (is_dir($savePath) || @mkdir($savePath, 0770, true)) {
                // kořen webu je kořen aplikace – soubory session nesmí jít stáhnout (Apache 2.4)
                $deny = rtrim($savePath, '/\\') . '/.htaccess';
                $current = is_file($deny) ? @file_get_contents($deny) : false;
                if ($current === false || !str_contains($current, 'Require all denied')) {
                    $content = "Require all denied\n";
                    if (@file_put_contents($deny, $content) !== strlen($content)) {
                        // Z16: bez zákazu přístupu se do složky session neukládá
                        throw new \RuntimeException("Nelze zapsat zákaz přístupu ke složce session: $deny");
                    }
                }
                ini_set('session.save_path', $savePath);
            }
        }
        if ($gc > 0 && session_status() !== PHP_SESSION_ACTIVE) {
            ini_set('session.gc_maxlifetime', (string) $gc);
        }
        return $lifetime > 0 ? ['lifetime' => $lifetime] : [];
    }
}
