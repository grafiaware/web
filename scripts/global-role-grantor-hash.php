<?php
/**
 * Hash hesla pro účty z konfigurace (app/Site/<Site>/ConfigurationRoot.local.php):
 * - roleGrantor   – global_role_grantor (A9, docs/vp/zadani/A9.md) – výchozí,
 * - buildOperator – global_build_operator (ADR 003, docs/architektura/003-pristup-build.md).
 *
 * Použití (na serveru nebo lokálně, PHP 8.4):
 *     php scripts/global-role-grantor-hash.php [roleGrantor|buildOperator]
 * Skript se zeptá na heslo (dvakrát, bez zobrazení) a vypíše řádek do příslušné sekce souboru.
 * Heslo se nikam neukládá.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function readHidden(string $prompt): string {
    fwrite(STDOUT, $prompt);
    $isTty = function_exists('posix_isatty') ? @posix_isatty(STDIN) : true;
    if ($isTty && DIRECTORY_SEPARATOR === '/') {
        @shell_exec('stty -echo');
        $value = fgets(STDIN);
        @shell_exec('stty echo');
        fwrite(STDOUT, PHP_EOL);
    } else {
        $value = fgets(STDIN);   // Windows: heslo se zobrazí – spusťte v soukromí
    }
    return rtrim((string) $value, "\r\n");
}

$sections = ['roleGrantor' => 'global_role_grantor', 'buildOperator' => 'global_build_operator'];
$section = $argv[1] ?? 'roleGrantor';
if (!isset($sections[$section])) {
    fwrite(STDERR, 'Neznámý účet. Použití: php scripts/global-role-grantor-hash.php [roleGrantor|buildOperator]' . PHP_EOL);
    exit(1);
}
$minLength = 12;
$password = readHidden('Heslo pro ' . $sections[$section] . ': ');
if (mb_strlen($password) < $minLength) {
    fwrite(STDERR, "Heslo musí mít nejméně {$minLength} znaků." . PHP_EOL);
    exit(1);
}
if (readHidden('Heslo znovu: ') !== $password) {
    fwrite(STDERR, 'Hesla se neshodují.' . PHP_EOL);
    exit(1);
}
$hash = password_hash($password, PASSWORD_DEFAULT);
fwrite(STDOUT, PHP_EOL . "Do ConfigurationRoot.local.php, sekce '{$section}', vložte:" . PHP_EOL . PHP_EOL
    . "    'passwordHash' => '" . $hash . "'," . PHP_EOL . PHP_EOL);
