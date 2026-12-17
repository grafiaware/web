<?php

namespace Build\Middleware\Build\Controler;

use Build\Migration\BaselineStructureGate;
use Build\Migration\BuildDbAccountResolver;
use Build\Migration\HandlerPdoUnwrapper;
use Build\Migration\ManipulatorSqlExecutor;
use Build\Migration\MigrationJournal;
use Build\Migration\MigrationPaths;
use Build\Migration\MigrationRunner;
use Build\Migration\MigrationScanner;
use Build\Migration\MigrationTarget;
use Build\Migration\ReleaseBaseline;
use Build\Migration\SchemaStructureMismatchException;
use Pes\Database\Handler\Account;
use Pes\Database\Handler\AttributesProvider\AttributesProvider;
use Pes\Database\Handler\ConnectionInfo;
use Pes\Database\Handler\DsnProvider\DsnProviderMysql;
use Pes\Database\Handler\Handler;
use Pes\Database\Handler\OptionsProvider\OptionsProviderMysql;
use Pes\Database\Manipulator\Manipulator;
use Pes\Logger\FileLogger;
use Psr\Http\Message\ServerRequestInterface;
use Site\ConfigurationCache;

/**
 * Spouštění verzovaných SQL migrací z Build panelu.
 *
 * Žurnál je vždy v připojené DB (per instance). Stejný modul může běžet
 * proti více serverům — baseline/migrate se musí spustit na každé relevantní DB.
 */
class MigrationControler extends BuildControlerAbstract
{
    public function status(ServerRequestInterface $request)
    {
        $target = $this->resolveTarget($request);
        try {
            $runner = $this->createRunner($target);
            $status = $runner->status($target);
        } catch (SchemaStructureMismatchException $e) {
            return $this->createHtmlReportResponse($this->renderStructureMismatch($e));
        }

        $html = [];
        $html[] = '<h3>Stav migrací — ' . htmlspecialchars($target->value) . '</h3>';
        $html[] = '<p>Kořen: <code>' . htmlspecialchars(MigrationPaths::defaultRoot()) . '/' . $target->value . '</code></p>';
        $html[] = '<p>Žurnál je <strong>per DB instance</strong> (tabulka <code>schema_migrations</code> v této databázi). '
            . 'Jeden modul webu může mít stejnou logickou DB na více serverech — stav se nešíří mezi servery.</p>';
        if ($status['release_baselines'] === [] && $status['applied'] === []) {
            $baseline = ReleaseBaseline::PRODUCTION;
            $html[] = '<p><strong>Stav: bez baseline</strong> — žurnál ještě nemá žádný záznam '
                . '(tabulka <code>schema_migrations</code> chybí nebo je prázdná; samotný „Stav“ ji nevytváří). '
                . 'Další krok v panelu <code>/build</code>: tlačítko '
                . '<em>Baseline ' . htmlspecialchars($baseline) . ' bez SQL ('
                . htmlspecialchars($target->value) . ')</em> — vytvoří žurnál a zapíše marker '
                . '<code>' . htmlspecialchars($baseline) . '</code> bez spuštění dumpu/SQL. '
                . 'Až potom <em>Spusť migrace (' . htmlspecialchars($target->value) . ')</em>.</p>';
        }
        $html[] = $this->renderVersionList('Release baseline markery', $status['release_baselines']);
        $html[] = $this->renderVersionList('Záznamy v žurnálu (applied)', $status['applied']);
        $html[] = $this->renderVersionList('Čekající soubory (pending)', $status['pending']);
        $html[] = $this->renderVersionList('V žurnálu bez souboru (unknown)', $status['unknown']);

        return $this->createHtmlReportResponse(implode(PHP_EOL, $html));
    }

    public function migrate(ServerRequestInterface $request)
    {
        $target = $this->resolveTarget($request);
        try {
            $runner = $this->createRunner($target);
            $applied = $runner->migrate($target);
        } catch (SchemaStructureMismatchException $e) {
            return $this->createHtmlReportResponse($this->renderStructureMismatch($e));
        }

        $html = [];
        $html[] = '<h3>Migrace dokončena — ' . htmlspecialchars($target->value) . '</h3>';
        if ($applied === []) {
            $html[] = '<p>Žádné pending migrace (soubory pokryté žurnálem nebo release baseline).</p>';
        } else {
            $html[] = $this->renderVersionList('Nově aplikované', $applied);
        }
        $status = $runner->status($target);
        $html[] = $this->renderVersionList('Stále pending', $status['pending']);

        return $this->createHtmlReportResponse(implode(PHP_EOL, $html));
    }

    public function baseline(ServerRequestInterface $request)
    {
        $target = $this->resolveTarget($request);
        $release = $this->resolveRelease($request);
        try {
            $runner = $this->createRunner($target);
            $recorded = $runner->baseline($target, $release);
        } catch (SchemaStructureMismatchException $e) {
            return $this->createHtmlReportResponse($this->renderStructureMismatch($e));
        }

        $html = [];
        $html[] = '<h3>Baseline ' . htmlspecialchars($release) . ' — ' . htmlspecialchars($target->value) . '</h3>';
        $html[] = '<p>Do <code>schema_migrations</code> se zapisuje release marker <code>'
            . htmlspecialchars($release) . '</code> (rok YYYY, ne timestamp souboru). SQL se nespouští.</p>';
        $html[] = '<p>Souborové migrace s rokem ≤ ' . htmlspecialchars($release)
            . ' se považují za pokryté. Novější (např. 2026…) zůstanou pending.</p>';
        if ($recorded === []) {
            $html[] = '<p>Marker už v žurnálu byl — nic nového.</p>';
        } else {
            $html[] = $this->renderVersionList('Nově zapsané', $recorded);
        }
        $status = $runner->status($target);
        $html[] = $this->renderVersionList('Pending po baseline', $status['pending']);

        return $this->createHtmlReportResponse(implode(PHP_EOL, $html));
    }

    private function resolveTarget(ServerRequestInterface $request): MigrationTarget
    {
        $body = $request->getParsedBody();
        $raw = is_array($body) ? ($body['target'] ?? 'red') : 'red';
        $target = MigrationTarget::tryFromString(is_string($raw) ? $raw : 'red');
        if ($target === null) {
            throw new \InvalidArgumentException(
                'Neplatný target migrace. Povolené: red, auth, events.'
            );
        }

        return $target;
    }

    private function resolveRelease(ServerRequestInterface $request): string
    {
        $body = $request->getParsedBody();
        $raw = is_array($body) ? ($body['release'] ?? ReleaseBaseline::PRODUCTION) : ReleaseBaseline::PRODUCTION;
        $release = is_string($raw) ? trim($raw) : ReleaseBaseline::PRODUCTION;
        if (!ReleaseBaseline::isValid($release)) {
            throw new \InvalidArgumentException(
                'Release baseline musí být rok YYYY (produkční výchozí: ' . ReleaseBaseline::PRODUCTION . ').'
            );
        }

        return $release;
    }

    /**
     * Sestaví runner proti cílové DB. Protected kvůli unit testům (podstrčení runneru bez MySQL).
     */
    protected function createRunner(MigrationTarget $target): MigrationRunner
    {
        $connectionInfo = $this->connectionInfoFor($target);
        $handler = $this->createHandler($target);
        $logger = FileLogger::getInstance(
            $this->container->get('build.db.logs.directory'),
            'Migrations.log',
            FileLogger::REWRITE_LOG
        );
        $manipulator = new Manipulator($handler, $logger);
        $this->manipulator = $manipulator;

        // Handler (pes-database) už není PDO — žurnál bere raw PDO přes unwrap (všechny targety).
        $pdo = HandlerPdoUnwrapper::unwrap($handler);
        $dbName = (string) $connectionInfo->getDbName();

        return new MigrationRunner(
            new MigrationScanner(MigrationPaths::defaultRoot()),
            new MigrationJournal($pdo),
            new ManipulatorSqlExecutor($manipulator),
            new BaselineStructureGate($pdo, null, true, $dbName !== '' ? $dbName : null)
        );
    }

    private function renderStructureMismatch(SchemaStructureMismatchException $e): string
    {
        $lines = htmlspecialchars($e->getMessage());
        $lines = nl2br($lines, false);

        $dumpLabel = htmlspecialchars(basename($e->dumpPath));

        return '<h3>Blokováno — struktura DB ≠ baseline dump</h3>'
            . '<p>První zápis do <code>schema_migrations</code> vyžaduje shodu struktury '
            . '(ne dat) s baseline dumpem <code>' . $dumpLabel . '</code> '
            . '(cíl <code>' . htmlspecialchars($e->target->value) . '</code>, '
            . 'cesta <code>docker/migrations/{site}/baseline/2025/</code>).</p>'
            . '<pre style="white-space:pre-wrap">' . $lines . '</pre>';
    }

    private function createHandler(MigrationTarget $target): Handler
    {
        [$name, $password] = BuildDbAccountResolver::credentials(
            $target,
            ConfigurationCache::build(),
            $target === MigrationTarget::Red ? ConfigurationCache::web() : [],
            $target === MigrationTarget::Auth ? ConfigurationCache::login() : [],
            $target === MigrationTarget::Events ? ConfigurationCache::dbEvents() : [],
        );
        $account = new Account($name, $password);
        $connectionInfo = $this->connectionInfoFor($target);
        $logger = FileLogger::getInstance(
            $this->container->get('build.db.logs.directory'),
            'Migrations.log',
            FileLogger::REWRITE_LOG
        );

        $dsnProvider = new DsnProviderMysql();
        $optionsProvider = new OptionsProviderMysql();
        $attributesProvider = new AttributesProvider();
        if (defined('PES_DEVELOPMENT') && PES_DEVELOPMENT) {
            $dsnProvider->setLogger($logger);
            $optionsProvider->setLogger($logger);
            $attributesProvider->setLogger($logger);
        }

        return new Handler(
            $account,
            $connectionInfo,
            $dsnProvider,
            $optionsProvider,
            $attributesProvider,
            $logger
        );
    }

    private function connectionInfoFor(MigrationTarget $target): ConnectionInfo
    {
        return match ($target) {
            MigrationTarget::Red => new ConnectionInfo(
                $this->cfg('red.db.type', ConfigurationCache::dbUpgrade()),
                $this->cfg('red.db.connection.host', ConfigurationCache::dbUpgrade()),
                $this->cfg('red.db.connection.name', ConfigurationCache::dbUpgrade()),
                $this->cfg('red.db.charset', ConfigurationCache::dbUpgrade()),
                $this->cfg('red.db.collation', ConfigurationCache::dbUpgrade()),
                $this->cfg('red.db.port', ConfigurationCache::dbUpgrade())
            ),
            MigrationTarget::Auth => new ConnectionInfo(
                $this->cfg('auth.db.type', ConfigurationCache::dbOld()),
                $this->cfg('auth.db.connection.host', ConfigurationCache::dbOld()),
                $this->cfg('auth.db.connection.name', ConfigurationCache::dbOld()),
                $this->cfg('auth.db.charset', ConfigurationCache::dbOld()),
                $this->cfg('auth.db.collation', ConfigurationCache::dbOld()),
                $this->cfg('auth.db.port', ConfigurationCache::dbOld())
            ),
            MigrationTarget::Events => new ConnectionInfo(
                $this->cfg('dbEvents.db.type', ConfigurationCache::dbEvents()),
                $this->cfg('dbEvents.db.connection.host', ConfigurationCache::dbEvents()),
                $this->cfg('dbEvents.db.connection.name', ConfigurationCache::dbEvents()),
                $this->cfg('dbEvents.db.charset', ConfigurationCache::dbEvents()),
                $this->cfg('dbEvents.db.collation', ConfigurationCache::dbEvents()),
                $this->cfg('dbEvents.db.port', ConfigurationCache::dbEvents())
            ),
        };
    }

    /**
     * @param array<string, mixed> $cfg
     */
    private function cfg(string $key, array $cfg): mixed
    {
        if (!array_key_exists($key, $cfg)) {
            throw new \RuntimeException("Chybí konfigurační klíč pro migrace: {$key}");
        }

        return $cfg[$key];
    }

    /**
     * @param list<string> $versions
     */
    private function renderVersionList(string $title, array $versions): string
    {
        $items = $versions === []
            ? '<li><em>(prázdné)</em></li>'
            : implode('', array_map(
                static fn (string $v): string => '<li><code>' . htmlspecialchars($v) . '</code></li>',
                $versions
            ));

        return '<h4>' . htmlspecialchars($title) . ' (' . count($versions) . ')</h4><ul>' . $items . '</ul>';
    }
}
