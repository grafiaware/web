<?php
declare(strict_types=1);

// Pokud potřebujete zobrazovat či logovat chyby PHP, změňte si příslušné nastavení PHP v klientské sekci ve správě domény v části Webserver » Nastavení PHP. 


 
use Application\WebAppFactory;

use Application\Api\ApiRegistrator;
use Pes\Router\Resource\ResourceRegistry;

use Container\AppContainerConfigurator;
use Pes\Container\Container;
use Pes\Container\AutowiringContainer;

use Pes\Application\Middleware\Selector;
use Application\SelectorItems;

use Pes\Http\Factory\EnvironmentFactory;
use Pes\Application\Middleware\UnprocessedRequestHandler;
use Pes\Application\Middleware\NoMatchedRouteRequestHandler;

use Pes\Http\ResponseSender;

$deploy = false;

// Docker / Linux: když je projekt DocumentRoot, výpočet z DOCUMENT_ROOT dá "/" a include selžou (Z11).
// Kontejner nastaví WEB_PROJECT_PATH=/var/www/html/ (env nebo Apache SetEnv).
$webProjectPath = getenv('WEB_PROJECT_PATH');
if ($webProjectPath === false || $webProjectPath === '') {
    $webProjectPath = $_SERVER['WEB_PROJECT_PATH'] ?? '';
}
if (is_string($webProjectPath) && $webProjectPath !== '') {
    define('PROJECT_PATH', rtrim(str_replace('\\', '/', $webProjectPath), '/') . '/');
} else {
    define('PROJECT_PATH', str_replace("\\", "/", preg_replace('/^'.preg_quote($_SERVER['DOCUMENT_ROOT'], '/') . '/', '', __DIR__))."/");
}
//define('PROJECT_PATH', realpath(__DIR__ . '/..'));

// Nouzový log. Bootstrap ho předá FileLoggeru, ten soubor neotevírá dopředu
// a při zavřeném handle jen připíše řádek. Soubor je v .gitignore.
define('PES_PANIC_LOG_FILE', PROJECT_PATH . 'panic.log');

if ($deploy) {
    require __DIR__ . '/deploy-diagnostics.php';
    exit;
}

$bootstrapEntryFile = __DIR__ . '/vendor/pes/pes-bootstrap/src/BootstrapEntry.php';
if (!is_readable($bootstrapEntryFile)) {
    throw new RuntimeException('Missing bootstrap entry file: ' . $bootstrapEntryFile);
}
require_once $bootstrapEntryFile;
Pes\Bootstrap\BootstrapEntry::load();

$environment = (new EnvironmentFactory())->createFromGlobals();
$app = (new WebAppFactory())->createFromEnvironment($environment);
$appContainer =(new AppContainerConfigurator())->configure(new Container());  //(new AppContainerConfigurator())->configure(new Container(new AutowiringContainer()));
$app->setAppContainer($appContainer);

$selector = $appContainer->get(Selector::class);
$selectorItems = new SelectorItems($app);
$selectorItems->addItems($selector);

//TODO: ApiRegistrator do pes / AppFactory
// whitelist ResourceRegistry = API katalogy zapnutých modulů (DeployComposition ← SiteModules)
$app->getAppContainer()->get(ApiRegistrator::class)->registerApi(
    $app->getAppContainer()->get(ResourceRegistry::class),
    $selectorItems->getEnabledApiModuleIds()
);

$noMatchHandler = $appContainer->get(NoMatchedRouteRequestHandler::class);
$response = $app->run($selector, $noMatchHandler);

(new ResponseSender())->send($response);
