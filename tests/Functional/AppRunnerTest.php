<?php
declare(strict_types=1);
namespace Test\Functional;

use Test\AppRunner\AppRunner;

use Application\Api\ApiRegistrator;
use Application\WebAppFactory;
use Application\SelectorItems;
use Pes\Application\Middleware\Selector;
use Pes\Container\Container;
use Pes\Router\Resource\ResourceRegistry;

use Pes\Application\Middleware\NoMatchedRouteRequestHandler;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

use Container\AppContainerConfigurator;
use Site\ConfigurationCache;

/*
 * To change this license header, choose License Headers in Project Properties.
 * To change this template file, choose Tools | Templates
 * and open the template in the editor.
 */

/**
 * Description of AppRunner
 *
 * @author pes2704
 */
class AppRunnerTest extends AppRunner {

    public static function setUpBeforeClass(): void {
        self::bootstrapBeforeClass();
    }
    protected function setUp(): void {
        $this->container =
                       (new AppContainerConfigurator())->configure(new Container());
    }
    /**
     * PHPUnit v průběhu testů posílá znaky na stdout. Při volání funkcí v testu, které posílají hlavičky (header(), session_start() atd.)
     * Pak nastane chyba "headers already sent...". Při použití Session z PES frameworku chyba "nelze nastartovat session...".
     *
     * Je nutné použít anotaci @runInSeparateProcess, ta zajistí spuštění testu v samostatném procesu, který ještě nic
     * neposlal. Alternativou je v phpunit.xml konfiguraci přida atribut to tagu <phpunit>:
     * <phpunit
     *  processIsolation="true"
     *  ...
     * >
     * Pak jsou všechny testy spouštěny izolovaně, ale běží pomaleji.
     *
     */
    #[RunInSeparateProcess]
    public function testRun() {
        $app = (new WebAppFactory())->createFromEnvironment(self::mockEnvironment([
            'HTTP_USER_AGENT' => 'AppRunner',
            'REQUEST_URI' => '/',
            'SCRIPT_NAME' => '/index.php',
        ]));
        // Stejně jako index.php: kontejner se službami session + registrace API katalogů.
        $app->setAppContainer($this->container);
        $selector = $this->container->get(Selector::class);
        $selectorItems = new SelectorItems($app);
        $selectorItems->addItems($selector);
        $this->container->get(ApiRegistrator::class)->registerApi(
            $this->container->get(ResourceRegistry::class),
            $selectorItems->getEnabledApiModuleIds()
        );

        // Homepage čte red CMS. Bez tabulky block test přeskočí (stejně jako CI bez dumpu).
        $this->skipIfRedCmsTableMissing();

        $response = $app->run($selector, $this->container->get(NoMatchedRouteRequestHandler::class));
        $this->assertInstanceOf(\Pes\Http\Response::class, $response);
        $this->assertGreaterThan(0, $response->getBody()->getSize(), 'odpověď má mít tělo');
    }

    private function skipIfRedCmsTableMissing(): void
    {
        $db = ConfigurationCache::dbUpgrade();
        $web = ConfigurationCache::web();
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $db['red.db.connection.host'],
            $db['red.db.port'],
            $db['red.db.connection.name'],
            $db['red.db.charset']
        );
        try {
            $pdo = new \PDO(
                $dsn,
                $web['web.db.account.everyone.name'],
                $web['web.db.account.everyone.password']
            );
            $found = $pdo->query("SHOW TABLES LIKE 'block'")->fetch();
        } catch (\Throwable $e) {
            $this->markTestSkipped('AppRunner potřebuje red DB: ' . $e->getMessage());
        }
        if ($found === false) {
            $this->markTestSkipped('V red DB chybí tabulka block (CMS homepage).');
        }
    }
}
