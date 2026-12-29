<?php

declare(strict_types=1);

namespace Deploy\Plan;

/**
 * Include / exclude / protect vzory (glob vůči relativní cestě s `/`).
 *
 * Vzor exclude/protect platí pro celou relativní cestu i pro samotný název souboru v libovolné hloubce.
 * Vzor s úvodním `/` (např. `/.htaccess`) platí jen pro cestu od kořene projektu.
 */
final class PathRules
{
    /**
     * @param list<string> $includePrefixes cesty/prefixy k zahrnutí (např. app/, vendor/)
     * @param list<string> $excludePatterns glob vzory vyloučené z uploadu i z managed stromu
     * @param list<string> $protectPatterns glob vzory, které sync-delete nikdy nesmaže
     * @param array<string, string> $denyFiles remote cesta => lokální zdroj; nahraje se i přes exclude/protect
     */
    public function __construct(
        private readonly array $includePrefixes,
        private readonly array $excludePatterns,
        private readonly array $protectPatterns,
        private readonly array $denyFiles = [],
    ) {
    }

    /**
     * @return array<string, string> remote cesta => lokální zdroj relativně ke kořeni projektu
     */
    public function denyFiles(): array
    {
        return $this->denyFiles;
    }

    /**
     * @return list<string>
     */
    public function includePrefixes(): array
    {
        return $this->includePrefixes;
    }

    /**
     * @return list<string>
     */
    public function excludePatterns(): array
    {
        return $this->excludePatterns;
    }

    /**
     * @return list<string>
     */
    public function protectPatterns(): array
    {
        return $this->protectPatterns;
    }

    public function isExcluded(string $relativePath): bool
    {
        return $this->matchesAny($relativePath, $this->excludePatterns);
    }

    public function isProtected(string $relativePath): bool
    {
        return $this->matchesAny($relativePath, $this->protectPatterns);
    }

    public function isManagedRelative(string $relativePath): bool
    {
        $relativePath = $this->normalize($relativePath);
        if ($relativePath === '' || $this->isExcluded($relativePath) || $this->isProtected($relativePath)) {
            return false;
        }

        foreach ($this->includePrefixes as $prefix) {
            $prefix = $this->normalize($prefix);
            if ($prefix === '') {
                continue;
            }
            if ($relativePath === rtrim($prefix, '/') || str_starts_with($relativePath, rtrim($prefix, '/') . '/')) {
                return true;
            }
            // kořenové soubory: include „index.php“
            if (!str_ends_with($prefix, '/') && $relativePath === $prefix) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $patterns
     */
    private function matchesAny(string $relativePath, array $patterns): bool
    {
        $relativePath = $this->normalize($relativePath);
        $basename = basename($relativePath);

        foreach ($patterns as $pattern) {
            // Vzor začínající „/“ je ukotvený ke kořeni projektu a neporovnává se se samotným názvem souboru.
            $anchored = str_starts_with(str_replace('\\', '/', $pattern), '/');
            $pattern = $this->normalize($pattern);
            if ($pattern === '') {
                continue;
            }
            if ($this->matchGlob($pattern, $relativePath) || (!$anchored && $this->matchGlob($pattern, $basename))) {
                return true;
            }
            // prefix adresáře „_files/“
            if (str_ends_with($pattern, '/') && str_starts_with($relativePath, $pattern)) {
                return true;
            }
        }

        return false;
    }

    private function matchGlob(string $pattern, string $path): bool
    {
        if (fnmatch($pattern, $path, FNM_PATHNAME | FNM_CASEFOLD)) {
            return true;
        }
        // fnmatch bez FNM_PATHNAME pro vzory typu **/*.local.php
        return fnmatch($pattern, $path, FNM_CASEFOLD);
    }

    private function normalize(string $path): string
    {
        return ltrim(str_replace('\\', '/', $path), '/');
    }
}
