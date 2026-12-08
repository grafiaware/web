<?php

/**
 * Seed účtů vrstvy C (Z14). Zakládá řádky do tabulek, které už migrace mají.
 * Schéma nemění. Heslo generuje na každý běh a zapíše ho jen do .seed.json
 * (gitignore). Do stdoutu heslo ani hash nedává.
 *
 *   php tests/e2e/fixture/seed-accounts.php
 *   php tests/e2e/fixture/seed-accounts.php --check-pages
 *
 * --check-pages jen ověří, že v DB jsou šablony admin-credentials a admin-role,
 * a přepíše .pages.json. Účty ani heslo nemění. Menu Red CMS nezakládá.
 */

declare(strict_types=1);

use Build\Migration\HandlerPdoUnwrapper;
use Build\Migration\MigrationConnectionFactory;
use Build\Migration\MigrationTarget;
use Pes\Core\Security\Password\Password;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Seed účtů je jen pro CLI.\n");
    exit(1);
}

$checkPages = false;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--check-pages') {
        $checkPages = true;
        continue;
    }
    fwrite(STDERR, "Neznámý argument: {$arg}\n");
    exit(2);
}

$projectRoot = dirname(__DIR__, 3);
chdir($projectRoot);

if (!isset($_SERVER['DOCUMENT_ROOT']) || $_SERVER['DOCUMENT_ROOT'] === '') {
    $_SERVER['DOCUMENT_ROOT'] = str_replace('\\', '/', $projectRoot);
}
$_SERVER['SERVER_NAME'] = $_SERVER['SERVER_NAME'] ?? 'localhost';
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';

$bootstrapEntryFile = $projectRoot . '/vendor/pes/pes-bootstrap/src/BootstrapEntry.php';
if (!is_readable($bootstrapEntryFile)) {
    fwrite(STDERR, "Chybí bootstrap: {$bootstrapEntryFile}\n");
    exit(1);
}
require_once $bootstrapEntryFile;
Pes\Bootstrap\BootstrapEntry::load();

$fixtureDir = __DIR__;
$factory = new MigrationConnectionFactory($projectRoot);
$auth = HandlerPdoUnwrapper::unwrap($factory->createHandler(MigrationTarget::Auth));
$events = HandlerPdoUnwrapper::unwrap($factory->createHandler(MigrationTarget::Events));
$red = HandlerPdoUnwrapper::unwrap($factory->createHandler(MigrationTarget::Red));
foreach ([$auth, $events, $red] as $pdo) {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // Nativní prepare: při chybě SQL se do hlášky nedostane hash hesla.
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
}

$pages = findAdminPages($red);
writeJson($fixtureDir . '/.pages.json', $pages);

if ($checkPages) {
    assertPages($pages);
    fwrite(STDOUT, "Stránky správy účtů: credentials {$pages['credentials']}, role {$pages['role']}.\n");
    exit(0);
}

$password = rtrim(strtr(base64_encode(random_bytes(12)), '+/', '-_'), '=');
$hash = (new Password())->getPasswordHash($password);

$accounts = [
    ['login' => 'e2e_supervisor', 'email' => 'e2e.supervisor@example.test', 'role' => 'supervisor'],
    ['login' => 'e2e_events_administrator', 'email' => 'e2e.events.administrator@example.test', 'role' => 'events_administrator'],
    ['login' => 'e2e_visitor', 'email' => 'e2e.visitor@example.test', 'role' => 'visitor'],
    ['login' => 'e2e_bezrole', 'email' => 'e2e.bezrole@example.test', 'role' => null],
    ['login' => 'e2e_auth_grantor', 'email' => 'e2e.auth.grantor@example.test', 'role' => 'auth_role_grantor'],
];

$roleNames = [
    'supervisor', 'events_administrator', 'visitor', 'representative', 'editor',
    'auth_role_grantor', 'red_role_grantor', 'events_role_grantor', 'red_administrator',
];
$insertRole = $auth->prepare('INSERT IGNORE INTO role (role) VALUES (:role)');
foreach ($roleNames as $roleName) {
    $insertRole->execute(['role' => $roleName]);
}

foreach ($accounts as $account) {
    seedAccount($auth, $events, $account['login'], $account['email'], $account['role'], $hash);
}

writeJson($fixtureDir . '/.seed.json', [
    'password' => $password,
    'accounts' => array_map(
        static fn (array $account): array => [
            'login' => $account['login'],
            'email' => $account['email'],
            'role' => $account['role'] ?? '',
        ],
        $accounts
    ),
]);

$logins = implode(', ', array_column($accounts, 'login'));
fwrite(STDOUT, "Seed účtů: {$logins}.\n");
fwrite(STDOUT, "Heslo je v tests/e2e/fixture/.seed.json (gitignore), do logu se nepíše.\n");
if ($pages['credentials'] === null || $pages['role'] === null) {
    fwrite(STDOUT, "Stránky admin-credentials nebo admin-role v DB nejsou. Seed menu Red CMS nezakládá.\n");
} else {
    fwrite(STDOUT, "Stránky správy účtů: credentials {$pages['credentials']}, role {$pages['role']}.\n");
}
exit(0);

/**
 * @return array{credentials: ?string, role: ?string}
 */
function findAdminPages(PDO $red): array
{
    $sql = 'SELECT m.uid_fk AS uid
            FROM static s
            INNER JOIN menu_item m ON m.id = s.menu_item_id_fk
            WHERE s.template = :template AND m.lang_code_fk = \'cs\'
            ORDER BY s.id
            LIMIT 1';
    $pages = ['credentials' => null, 'role' => null];
    foreach (['credentials' => 'admin-credentials', 'role' => 'admin-role'] as $key => $template) {
        try {
            $stmt = $red->prepare($sql);
            $stmt->execute(['template' => $template]);
            $uid = $stmt->fetchColumn();
            $stmt->closeCursor();
        } catch (Throwable $e) {
            fwrite(STDERR, "Stránku {$template} se nepodařilo najít: " . $e->getMessage() . "\n");
            $uid = false;
        }
        if (is_string($uid) && preg_match('/^[A-Za-z0-9]+$/', $uid) === 1) {
            $pages[$key] = '/web/v1/page/item/' . $uid;
        }
    }
    return $pages;
}

/**
 * @param array{credentials: ?string, role: ?string} $pages
 */
function assertPages(array $pages): void
{
    $missing = [];
    if ($pages['credentials'] === null) {
        $missing[] = 'admin-credentials';
    }
    if ($pages['role'] === null) {
        $missing[] = 'admin-role';
    }
    if ($missing === []) {
        return;
    }
    fwrite(STDERR, 'V DB chybí šablona: ' . implode(', ', $missing) . '. '
        . "Třetí vlna menu Red CMS nezakládá a dump neimportuje. "
        . "Účty ve fixture jsou. Stránky jsou v DB po rebuildu z baseline.\n");
    exit(1);
}

function seedAccount(PDO $auth, PDO $events, string $login, string $email, ?string $role, string $hash): void
{
    $auth->beginTransaction();
    try {
        if (!rowExists($auth, 'SELECT login_name FROM login WHERE login_name = :login', $login)) {
            $auth->prepare('INSERT INTO login (login_name) VALUES (:login)')->execute(['login' => $login]);
        }
        if (!rowExists($auth, 'SELECT login_name_fk FROM registration WHERE login_name_fk = :login', $login)) {
            $auth->prepare(
                'INSERT INTO registration (login_name_fk, password_hash, email, uid, confirmed)
                 VALUES (:login, \'\', :email, :uid, NOW())'
            )->execute([
                'login' => $login,
                'email' => $email,
                'uid' => bin2hex(random_bytes(8)),
            ]);
        } else {
            $auth->prepare(
                'UPDATE registration
                 SET email = :email, password_hash = \'\', confirmed = IFNULL(confirmed, NOW())
                 WHERE login_name_fk = :login'
            )->execute(['login' => $login, 'email' => $email]);
        }
        $roleValue = $role;
        if (!rowExists($auth, 'SELECT login_name_fk FROM credentials WHERE login_name_fk = :login', $login)) {
            $insert = $auth->prepare(
                'INSERT INTO credentials (login_name_fk, password_hash, role_fk) VALUES (:login, :hash, :role)'
            );
            $insert->bindValue(':login', $login);
            $insert->bindValue(':hash', $hash);
            bindNullable($insert, ':role', $roleValue);
            $insert->execute();
        } else {
            $update = $auth->prepare(
                'UPDATE credentials SET password_hash = :hash, role_fk = :role WHERE login_name_fk = :login'
            );
            $update->bindValue(':login', $login);
            $update->bindValue(':hash', $hash);
            bindNullable($update, ':role', $roleValue);
            $update->execute();
        }
        $auth->prepare(
            'INSERT INTO login_profile (login_name_fk, origin) VALUES (:login, \'admin\')
             ON DUPLICATE KEY UPDATE origin = \'admin\', updated = updated'
        )->execute(['login' => $login]);
        $auth->commit();
    } catch (Throwable $e) {
        if ($auth->inTransaction()) {
            $auth->rollBack();
        }
        fwrite(STDERR, "Účet {$login} se nepodařilo založit: " . $e->getMessage() . "\n");
        exit(1);
    }

    try {
        if (!rowExists($events, 'SELECT login_name FROM login WHERE login_name = :login', $login)) {
            $events->prepare(
                'INSERT INTO login (login_name, deleted_due_to_auth) VALUES (:login, 0)'
            )->execute(['login' => $login]);
        } else {
            $events->prepare(
                'UPDATE login SET deleted_due_to_auth = 0 WHERE login_name = :login'
            )->execute(['login' => $login]);
        }
    } catch (Throwable $e) {
        fwrite(STDERR, "Účet {$login} se nepodařilo zapsat do events.login: " . $e->getMessage() . "\n");
        exit(1);
    }
}

function rowExists(PDO $pdo, string $sql, string $login): bool
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['login' => $login]);
    return $stmt->fetchColumn() !== false;
}

function bindNullable(PDOStatement $stmt, string $name, ?string $value): void
{
    if ($value === null) {
        $stmt->bindValue($name, null, PDO::PARAM_NULL);
        return;
    }
    $stmt->bindValue($name, $value);
}

/**
 * @param array<string, mixed> $data
 */
function writeJson(string $path, array $data): void
{
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    if (file_put_contents($path, $json . "\n") === false) {
        fwrite(STDERR, "Nepodařilo se zapsat {$path}.\n");
        exit(1);
    }
    chmod($path, 0644);
}
