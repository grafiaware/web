<?php

declare(strict_types=1);

namespace Deploy\Transport;

/**
 * Přenos souborů na remote app root (doménová složka). Cesty jsou relativní k remote rootu.
 */
interface TransportInterface
{
    public function connect(): void;

    public function disconnect(): void;

    public function put(string $localAbsolutePath, string $remoteRelativePath): void;

    public function mkdir(string $remoteRelativePath): void;

    public function exists(string $remoteRelativePath): bool;

    /** Velikost remote souboru v bajtech, nebo null, když soubor neexistuje či nejde zjistit. */
    public function fileSize(string $remoteRelativePath): ?int;

    /**
     * Zda server umí vrátit velikost souboru. $probeRelativePath je právě nahraný soubor,
     * na kterém se podpora vyzkouší. Výsledek platí pro celé spojení.
     */
    public function supportsFileSize(string $probeRelativePath): bool;

    /**
     * Rekurzivní výpis souborů pod danou relativní cestou (prázdná = celý app root).
     * Vrací relativní cesty se `/` oddělovačem, bez úvodního lomítka.
     *
     * @return list<string>
     */
    public function listFiles(string $remoteRelativePath = ''): array;

    public function delete(string $remoteRelativePath): void;
}
