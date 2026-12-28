<?php
/**
 * Hash hesla pro účty, které existují jen v konfiguraci na serveru:
 * global_role_grantor (sekce roleGrantor, A9) a global_build_operator (sekce buildOperator, ADR 003)
 * v ConfigurationRoot.local.php, a účet testerů schránek (testerPasswordHash) v ConfigurationMail.local.php.
 *
 * Použití (na serveru nebo lokálně, PHP 8.4) – pro každý účet zvlášť:
 *     php scripts/global-account-hash.php
 * Skript se zeptá na heslo (dvakrát, bez zobrazení) a vypíše řádek 'passwordHash' pro sekci účtu. Heslo se nikam neukládá.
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

$minLength = 12;
$password = readHidden('Heslo: ');
if (mb_strlen($password) < $minLength) {
    fwrite(STDERR, "Heslo musí mít nejméně {$minLength} znaků." . PHP_EOL);
    exit(1);
}
if (readHidden('Heslo znovu: ') !== $password) {
    fwrite(STDERR, 'Hesla se neshodují.' . PHP_EOL);
    exit(1);
}
$hash = password_hash($password, PASSWORD_DEFAULT);
fwrite(STDOUT, PHP_EOL . "Do ConfigurationRoot.local.php, do sekce účtu (roleGrantor / buildOperator), vložte:" . PHP_EOL . PHP_EOL
    . "    'passwordHash' => '" . $hash . "'," . PHP_EOL . PHP_EOL
    . "Do ConfigurationMail.local.php (účet testerů schránek) vložte:" . PHP_EOL . PHP_EOL
    . "    'testerPasswordHash' => '" . $hash . "'," . PHP_EOL . PHP_EOL);
