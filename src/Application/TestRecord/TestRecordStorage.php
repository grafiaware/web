<?php

namespace Application\TestRecord;

use PDO;
use RuntimeException;

/**
 * T3 (docs/vp/zadani/T3.md): úložiště záznamů průchodů testu v SQLite (sqlite/test/test_record.sqlite),
 * mimo DB auth, red a events – na produkci (přepínač vypnutý) soubor nevznikne. Schéma se založí při prvním použití.
 */
class TestRecordStorage {

    /** Typy událostí; request zapisuje middleware, ostatní tlačítko „Záznam testu“. */
    public const TYPES = ['request', 'flash', 'step_start', 'step_done', 'hint1', 'hint2', 'stuck', 'note', 'js_error'];

    private PDO $pdo;

    public function __construct(string $dbFilePath) {
        $directory = dirname($dbFilePath);
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException("Nelze vytvořit adresář pro záznam testu: $directory");
        }
        // Kořen aplikace je i kořen webu – soubor se záznamy nesmí jít stáhnout (vzor složky session, Apache 2.4).
        $deny = $directory . '/.htaccess';
        if (!is_file($deny) && @file_put_contents($deny, "Require all denied\n") === false && !is_file($deny)) {
            throw new RuntimeException("Nelze zapsat zákaz přístupu k záznamu testu: $deny");
        }
        $this->pdo = new PDO('sqlite:' . $dbFilePath);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec('PRAGMA busy_timeout = 3000');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS test_run (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            tester TEXT NOT NULL,
            scenario TEXT NOT NULL,
            device TEXT NOT NULL DEFAULT \'\',
            user_agent TEXT NOT NULL DEFAULT \'\',
            screen TEXT NOT NULL DEFAULT \'\',
            started TEXT NOT NULL,
            ended TEXT NULL)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS test_event (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            run_id INTEGER NOT NULL,
            created TEXT NOT NULL,
            type TEXT NOT NULL,
            step TEXT NULL,
            method TEXT NULL,
            path TEXT NULL,
            status INTEGER NULL,
            duration_ms INTEGER NULL,
            text TEXT NULL)');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_test_event_run ON test_event(run_id, id)');
    }

    private static function now(): string {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Prague')))->format('Y-m-d H:i:s');
    }

    private static function cut(?string $s, int $max): ?string {
        return $s === null ? null : mb_substr($s, 0, $max);
    }

    public function startRun(string $tester, string $scenario, string $device, string $userAgent, string $screen): int {
        $stmt = $this->pdo->prepare('INSERT INTO test_run (tester, scenario, device, user_agent, screen, started)
            VALUES (:t, :s, :d, :u, :sc, :st)');
        $stmt->execute(['t' => self::cut($tester, 30), 's' => self::cut($scenario, 30), 'd' => self::cut($device, 60),
            'u' => self::cut($userAgent, 300), 'sc' => self::cut($screen, 20), 'st' => self::now()]);
        return (int) $this->pdo->lastInsertId();
    }

    public function endRun(int $runId): void {
        $this->pdo->prepare('UPDATE test_run SET ended = :e WHERE id = :id AND ended IS NULL')->execute(['e' => self::now(), 'id' => $runId]);
    }

    /** Průchod, do kterého se dá zapisovat (existuje a není ukončený). */
    public function openRun(int $runId): ?array {
        $stmt = $this->pdo->prepare('SELECT * FROM test_run WHERE id = :id AND ended IS NULL');
        $stmt->execute(['id' => $runId]);
        return $stmt->fetch() ?: null;
    }

    public function run(int $runId): ?array {
        $stmt = $this->pdo->prepare('SELECT * FROM test_run WHERE id = :id');
        $stmt->execute(['id' => $runId]);
        return $stmt->fetch() ?: null;
    }

    /** @return list<array<string, mixed>> nejnovější nahoře, s počty událostí */
    public function runs(): array {
        return $this->pdo->query('SELECT r.*,
                (SELECT COUNT(*) FROM test_event e WHERE e.run_id = r.id AND e.type = \'request\') AS requests,
                (SELECT MAX(created) FROM test_event e WHERE e.run_id = r.id) AS last_event
            FROM test_run r ORDER BY r.id DESC')->fetchAll();
    }

    public function addEvent(int $runId, string $type, ?string $step = null, ?string $method = null, ?string $path = null,
            ?int $status = null, ?int $durationMs = null, ?string $text = null): void {
        if (!in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException("Neznámý typ události: $type");
        }
        $this->pdo->prepare('INSERT INTO test_event (run_id, created, type, step, method, path, status, duration_ms, text)
            VALUES (:r, :c, :t, :s, :m, :p, :st, :d, :x)')->execute([
            'r' => $runId, 'c' => self::now(), 't' => $type, 's' => self::cut($step, 20), 'm' => self::cut($method, 10),
            'p' => self::cut($path, 300), 'st' => $status, 'd' => $durationMs, 'x' => self::cut($text, 2000)]);
    }

    /** @return list<array<string, mixed>> v pořadí vzniku */
    public function events(int $runId): array {
        $stmt = $this->pdo->prepare('SELECT * FROM test_event WHERE run_id = :r ORDER BY id');
        $stmt->execute(['r' => $runId]);
        return $stmt->fetchAll();
    }
}
