<?php

namespace Template\Compiler;

/**
 * Najde čitelný soubor statické šablony i když se název na disku a v DB liší
 * kanonickým tvarem Unicode (NFC vs NFD) nebo když relativní cesta nezávisí na cwd.
 *
 * Linux bere „nabídka“ (U+00ED) a „nabídka“ (i + U+0301) jako dva různé názvy.
 * Složka na disku pak existuje, ale is_readable() složené cesty z DB selže.
 */
final class StaticTemplateFile {

    /**
     * Vrátí skutečnou čitelnou cestu k template.php, nebo null.
     */
    public static function resolveReadable(string $filePath): ?string {
        $filePath = str_replace('\\', '/', $filePath);
        if ($filePath === '') {
            return null;
        }
        foreach (self::candidatePaths($filePath) as $candidate) {
            if (is_readable($candidate)) {
                return $candidate;
            }
            $matched = self::matchUnicodePath($candidate);
            if ($matched !== null && is_readable($matched)) {
                return $matched;
            }
        }
        return null;
    }

    /**
     * Kanonický NFC tvar pro uložení path/template. Bez intl vrátí původní řetězec
     * po převodu známých českých/slovenských rozložených znaků.
     */
    public static function toNfc(string $value): string {
        if (class_exists(\Normalizer::class)) {
            $normalized = \Normalizer::normalize($value, \Normalizer::FORM_C);
            if (is_string($normalized)) {
                return $normalized;
            }
        }
        return strtr($value, self::DECOMPOSED_TO_NFC);
    }

    /**
     * @return list<string>
     */
    private static function candidatePaths(string $filePath): array {
        $candidates = [$filePath];
        if (!self::isAbsolute($filePath) && defined('PROJECT_PATH')) {
            $root = rtrim(str_replace('\\', '/', (string) PROJECT_PATH), '/') . '/';
            $candidates[] = $root . ltrim($filePath, '/');
        }
        return array_values(array_unique($candidates));
    }

    private static function isAbsolute(string $path): bool {
        return str_starts_with($path, '/') || preg_match('#^[A-Za-z]:/#', $path) === 1;
    }

    private static function matchUnicodePath(string $filePath): ?string {
        $absolute = str_starts_with($filePath, '/');
        $trimmed = trim($filePath, '/');
        if ($trimmed === '') {
            return null;
        }
        $parts = explode('/', $trimmed);
        $current = $absolute ? '/' : '';
        $last = count($parts) - 1;
        foreach ($parts as $index => $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            $direct = self::join($current, $part);
            $exists = $index === $last ? (is_file($direct) || is_readable($direct)) : is_dir($direct);
            if ($exists) {
                $current = $direct;
                continue;
            }
            $parent = $current === '' ? '.' : $current;
            $found = self::findCanonicalChild($parent, $part);
            if ($found === null) {
                return null;
            }
            $current = self::join($current, $found);
        }
        return $current === '' ? null : $current;
    }

    private static function join(string $current, string $part): string {
        if ($current === '') {
            return $part;
        }
        if ($current === '/') {
            return '/' . $part;
        }
        return $current . '/' . $part;
    }

    private static function findCanonicalChild(string $directory, string $wanted): ?string {
        if (!is_dir($directory) || !is_readable($directory)) {
            return null;
        }
        $wantedNfc = self::toNfc($wanted);
        $entries = scandir($directory);
        if ($entries === false) {
            return null;
        }
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            if ($entry === $wanted || self::toNfc($entry) === $wantedNfc) {
                return $entry;
            }
        }
        return null;
    }

    /**
     * Rozložené tvary písmen používaných v názvech šablon, když chybí ext-intl.
     *
     * @var array<string, string>
     */
    private const DECOMPOSED_TO_NFC = [
        "A\u{0301}" => 'Á', "a\u{0301}" => 'á',
        "C\u{0301}" => 'Ć', "c\u{0301}" => 'ć',
        "E\u{0301}" => 'É', "e\u{0301}" => 'é',
        "I\u{0301}" => 'Í', "i\u{0301}" => 'í',
        "L\u{0301}" => 'Ĺ', "l\u{0301}" => 'ĺ',
        "O\u{0301}" => 'Ó', "o\u{0301}" => 'ó',
        "U\u{0301}" => 'Ú', "u\u{0301}" => 'ú',
        "Y\u{0301}" => 'Ý', "y\u{0301}" => 'ý',
        "C\u{030C}" => 'Č', "c\u{030C}" => 'č',
        "D\u{030C}" => 'Ď', "d\u{030C}" => 'ď',
        "E\u{030C}" => 'Ě', "e\u{030C}" => 'ě',
        "N\u{030C}" => 'Ň', "n\u{030C}" => 'ň',
        "R\u{030C}" => 'Ř', "r\u{030C}" => 'ř',
        "S\u{030C}" => 'Š', "s\u{030C}" => 'š',
        "T\u{030C}" => 'Ť', "t\u{030C}" => 'ť',
        "Z\u{030C}" => 'Ž', "z\u{030C}" => 'ž',
        "U\u{030A}" => 'Ů', "u\u{030A}" => 'ů',
        "A\u{0308}" => 'Ä', "a\u{0308}" => 'ä',
        "O\u{0308}" => 'Ö', "o\u{0308}" => 'ö',
        "U\u{0308}" => 'Ü', "u\u{0308}" => 'ü',
        "O\u{0302}" => 'Ô', "o\u{0302}" => 'ô',
        "A\u{0302}" => 'Â', "a\u{0302}" => 'â',
    ];
}
