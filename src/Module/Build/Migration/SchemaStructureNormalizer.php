<?php

declare(strict_types=1);

namespace Build\Migration;

/**
 * Sjednocuje MySQL 5.6 / 8 / MariaDB odchylky pro strukturální porovnání.
 */
final class SchemaStructureNormalizer
{
    public static function ident(string $name): string
    {
        return strtolower(trim($name, " \t\n\r\0\x0B`\"'"));
    }

    public static function charset(?string $charset): ?string
    {
        if ($charset === null || $charset === '') {
            return null;
        }
        $c = strtolower(trim($charset));
        // MySQL 8: utf8 je alias utf8mb3
        if ($c === 'utf8') {
            return 'utf8mb3';
        }

        return $c;
    }

    public static function collation(?string $collation): ?string
    {
        if ($collation === null || $collation === '') {
            return null;
        }
        $c = strtolower(trim($collation));
        if (str_starts_with($c, 'utf8_')) {
            return 'utf8mb3_' . substr($c, strlen('utf8_'));
        }

        return $c;
    }

    public static function dataType(string $type): string
    {
        $t = strtolower(trim($type));
        $t = preg_replace('/\s+/', ' ', $t) ?? $t;
        // MySQL 8.0.17+ bere display width u integerů jako deprecated / často bez něj v information_schema.
        // Dump z 5.6/MariaDB má int(11); sjednotíme na int (kromě ZEROFILL, kde šířka zůstává).
        if (!str_contains($t, 'zerofill')) {
            $t = preg_replace(
                '/\b(tinyint|smallint|mediumint|int|integer|bigint)\(\d+\)/',
                '$1',
                $t
            ) ?? $t;
        }

        return $t;
    }

    /**
     * Normalizuje COLUMN_DEFAULT / dump DEFAULT pro porovnání.
     *
     * MySQL 5.6/8 quirks:
     * - information_schema vrací prázdný default jako '' (ne NULL) — DEFAULT '' musí zůstat '';
     * - u NOT NULL bez explicitního DEFAULT často hlásí '' (implicitní) — sjednotíme na null,
     *   stejně jako dump parser bez klauzule DEFAULT.
     *
     * @param bool $nullable true = sloupec IS NULLABLE / bez NOT NULL
     */
    public static function defaultValue(?string $default, bool $nullable = true): ?string
    {
        if ($default === null) {
            return null;
        }
        $d = trim($default);
        if (strcasecmp($d, 'NULL') === 0) {
            return null;
        }
        // Dump: DEFAULT '' → token "''"; live IS: COLUMN_DEFAULT = '' (bez uvozovek).
        $d = trim($d, "'\"");
        $upper = strtoupper($d);
        if ($upper === 'CURRENT_TIMESTAMP' || $upper === 'CURRENT_TIMESTAMP()') {
            return 'current_timestamp()';
        }
        if (preg_match('/^current_timestamp(?:\(\d*\))?$/i', $d) === 1) {
            return 'current_timestamp()';
        }
        // NOT NULL + '' z information_schema ≈ chybějící DEFAULT v dumpu (implicitní '').
        // Nullable DEFAULT '' musí zůstat '' — jinak false positive (NULL ≠ dump '').
        if ($d === '' && !$nullable) {
            return null;
        }

        return strtolower($d);
    }

    public static function extra(string $extra): string
    {
        $e = strtolower(trim($extra));
        $e = str_replace('current_timestamp()', 'current_timestamp', $e);
        // auto_increment pořadí / default_generated — bereme jen známé tokeny
        $parts = preg_split('/\s+/', $e) ?: [];
        $keep = [];
        foreach ($parts as $part) {
            if ($part === 'auto_increment') {
                $keep[] = 'auto_increment';
            }
            if (str_starts_with($part, 'on') && str_contains($e, 'on update')) {
                // handled below
            }
        }
        if (str_contains($e, 'on update current_timestamp')) {
            $keep[] = 'on update current_timestamp';
        }
        if (in_array('auto_increment', $keep, true) === false && str_contains($e, 'auto_increment')) {
            array_unshift($keep, 'auto_increment');
        }

        return implode(' ', array_unique($keep));
    }

    public static function fkAction(string $action): string
    {
        $a = strtoupper(trim($action));
        return match ($a) {
            'NO ACTION', 'RESTRICT', '' => 'RESTRICT',
            default => $a,
        };
    }

    public static function indexType(string $type): string
    {
        $t = strtoupper(trim($type));
        return match ($t) {
            'PRIMARY' => 'PRIMARY',
            'UNIQUE' => 'UNIQUE',
            'FULLTEXT' => 'FULLTEXT',
            'SPATIAL' => 'SPATIAL',
            default => 'INDEX',
        };
    }

    /**
     * Signature indexu bez jména (pro párování při rozdílných názvech).
     *
     * @param list<string> $columns
     */
    public static function indexSignature(string $type, array $columns): string
    {
        $cols = array_map([self::class, 'ident'], $columns);

        return self::indexType($type) . ':' . implode(',', $cols);
    }

    /**
     * @param list<string> $columns
     * @param list<string> $refColumns
     */
    public static function fkSignature(
        array $columns,
        string $refTable,
        array $refColumns,
        string $onUpdate,
        string $onDelete
    ): string {
        return implode(',', array_map([self::class, 'ident'], $columns))
            . '>' . self::ident($refTable)
            . '(' . implode(',', array_map([self::class, 'ident'], $refColumns)) . ')'
            . '|u=' . self::fkAction($onUpdate)
            . '|d=' . self::fkAction($onDelete);
    }

    /**
     * Fingerprint těla view pro porovnání baseline dump vs live DB.
     *
     * Bere vstup jako celý {@code CREATE … VIEW … AS …} (SHOW CREATE VIEW / dump)
     * nebo jen SELECT ({@code information_schema.VIEWS.VIEW_DEFINITION}).
     * Ignoruje vše před klíčovým slovem VIEW (CREATE, OR REPLACE, ALGORITHM,
     * DEFINER, SQL SECURITY) i jméno view a AS — porovnává sémantiku SELECT.
     *
     * Sjednocuje formální odchylky MySQL ↔ MariaDB: whitespace, case mimo řetězce,
     * backticks, 3dílné identifikátory, kvalifikaci aktuálního schématu a redundantní
     * závorky kolem výrazů (např. {@code (count(x) - 1)} vs {@code count(x) - 1},
     * {@code on((a = b))} vs {@code on(a = b)}). Závorky volání funkcí a subdotazy
     * {@code (select …)} zůstávají.
     */
    public static function viewDefinition(string $definition, ?string $schemaName = null): string
    {
        $d = trim($definition);
        $d = rtrim($d, "; \t\n\r");

        // Odřízni CREATE / ALGORITHM / DEFINER / SQL SECURITY — ber od VIEW name AS …
        if (preg_match(
            '/\bVIEW\b\s+(?:IF\s+NOT\s+EXISTS\s+)?(?:`[^`]+`|[a-zA-Z0-9_]+)\s+AS\s+/i',
            $d,
            $m,
            PREG_OFFSET_CAPTURE
        ) === 1) {
            $d = trim(substr($d, $m[0][1] + strlen($m[0][0])));
        }

        $d = self::lowercaseOutsideStrings($d);
        $d = preg_replace('/\s+/', ' ', $d) ?? $d;
        $d = str_replace('`', '', $d);

        // schema.alias.column / schema.table.column → alias.column / table.column
        $d = preg_replace('/\b([a-z0-9_]+)\.([a-z0-9_]+)\.([a-z0-9_]+)\b/', '$2.$3', $d) ?? $d;

        if ($schemaName !== null && $schemaName !== '') {
            $db = self::ident($schemaName);
            if ($db !== '') {
                $quoted = preg_quote($db, '/');
                $d = preg_replace('/\b' . $quoted . '\./', '', $d) ?? $d;
            }
        }

        $d = self::stripRedundantGroupingParens($d);
        // Po odstranění závorek sjednoť mezery (on(x)→on x, ,(x)→,x vs , x)
        $d = preg_replace('/\s*,\s*/', ',', $d) ?? $d;
        $d = preg_replace('/\s+/', ' ', $d) ?? $d;

        return trim($d);
    }

    /**
     * Lowercase mimo simple/double quoted literály (identifikátory a keywords ano —
     * MySQL/MariaDB je u běžných collations case-insensitive; COUNT vs count).
     */
    private static function lowercaseOutsideStrings(string $sql): string
    {
        $out = '';
        $len = strlen($sql);
        $quote = null;
        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            if ($quote !== null) {
                $out .= $ch;
                if ($ch === '\\' && $i + 1 < $len) {
                    $out .= $sql[++$i];
                    continue;
                }
                if ($ch === $quote) {
                    // SQL '' escape uvnitř řetězce
                    if (($quote === "'" || $quote === '"') && $i + 1 < $len && $sql[$i + 1] === $quote) {
                        $out .= $sql[++$i];
                        continue;
                    }
                    $quote = null;
                }
                continue;
            }
            if ($ch === "'" || $ch === '"') {
                $quote = $ch;
                $out .= $ch;
                continue;
            }
            // backticks: obsah identifikátoru lowercase (později se backticks odříznou)
            if ($ch === '`') {
                $out .= '`';
                $i++;
                while ($i < $len && $sql[$i] !== '`') {
                    $out .= strtolower($sql[$i]);
                    $i++;
                }
                if ($i < $len) {
                    $out .= '`';
                }
                continue;
            }
            $out .= strtolower($ch);
        }

        return $out;
    }

    /**
     * Odstraní seskupovací závorky, které nemění precedenci operátorů.
     * Závorky volání funkce (identifikátor těsně před '(') a subdotazy '(select …)' nechá.
     */
    private static function stripRedundantGroupingParens(string $sql): string
    {
        $guard = 0;
        while ($guard++ < 64) {
            $pairs = self::findGroupingParenPairs($sql);
            $removed = false;
            // Od zadu, ať indexy sedí; po jedné změně restart
            for ($p = count($pairs) - 1; $p >= 0; $p--) {
                [$open, $close] = $pairs[$p];
                if (self::isRedundantGroupingPair($sql, $open, $close)) {
                    $sql = self::removeParenPairKeepingTokens($sql, $open, $close);
                    $removed = true;
                    break;
                }
            }
            if (!$removed) {
                break;
            }
        }

        return $sql;
    }

    /**
     * @return list<array{0: int, 1: int}> páry [openIndex, closeIndex] jen u seskupovacích '('
     */
    private static function findGroupingParenPairs(string $sql): array
    {
        $pairs = [];
        $stack = [];
        $len = strlen($sql);
        $quote = null;
        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            if ($quote !== null) {
                if ($ch === '\\' && $i + 1 < $len) {
                    $i++;
                    continue;
                }
                if ($ch === $quote) {
                    if (($quote === "'" || $quote === '"') && $i + 1 < $len && $sql[$i + 1] === $quote) {
                        $i++;
                        continue;
                    }
                    $quote = null;
                }
                continue;
            }
            if ($ch === "'" || $ch === '"') {
                $quote = $ch;
                continue;
            }
            if ($ch === '`') {
                $i++;
                while ($i < $len && $sql[$i] !== '`') {
                    $i++;
                }
                continue;
            }
            if ($ch === '(') {
                $stack[] = $i;
                continue;
            }
            if ($ch === ')' && $stack !== []) {
                $open = array_pop($stack);
                if (!self::isFunctionCallParen($sql, $open)) {
                    $pairs[] = [$open, $i];
                }
            }
        }

        return $pairs;
    }

    /**
     * Odstraní jednu dvojici závorek; pokud by se slepily dva identifikátory
     * ({@code on(}{@code node} → {@code onnode}), vloží mezeru.
     */
    private static function removeParenPairKeepingTokens(string $sql, int $open, int $close): string
    {
        $before = substr($sql, 0, $open);
        $inner = substr($sql, $open + 1, $close - $open - 1);
        $after = substr($sql, $close + 1);

        if ($before !== '' && $inner !== '') {
            $leftCh = $before[strlen($before) - 1];
            $rightTrim = ltrim($inner);
            $rightCh = $rightTrim !== '' ? $rightTrim[0] : '';
            if ($rightCh !== '' && self::isWordChar($leftCh) && self::isWordChar($rightCh)) {
                $before .= ' ';
            }
        }
        $innerForJoin = rtrim($inner);
        if ($innerForJoin !== '' && $after !== '') {
            $leftCh = $innerForJoin[strlen($innerForJoin) - 1];
            $rightTrim = ltrim($after);
            $rightCh = $rightTrim !== '' ? $rightTrim[0] : '';
            if ($rightCh !== '' && self::isWordChar($leftCh) && self::isWordChar($rightCh)) {
                $after = ' ' . $rightTrim;
            }
        }

        return $before . $inner . $after;
    }

    private static function isWordChar(string $ch): bool
    {
        return (bool) preg_match('/[a-z0-9_]/i', $ch);
    }

    private static function isFunctionCallParen(string $sql, int $openPos): bool
    {
        $j = $openPos - 1;
        while ($j >= 0 && ctype_space($sql[$j])) {
            $j--;
        }
        if ($j < 0) {
            return false;
        }
        // identifikátor/keyword těsně před '(' → volání funkce (count, ifnull, …)
        if (!preg_match('/[a-z0-9_]$/', $sql[$j])) {
            return false;
        }
        $end = $j;
        while ($j >= 0 && preg_match('/[a-z0-9_]/', $sql[$j])) {
            $j--;
        }
        $token = substr($sql, $j + 1, $end - $j);
        // Klauzule ON/WHERE/… mají volitelné závorky — nejsou volání funkce
        static $notFunction = [
            'on' => true,
            'where' => true,
            'having' => true,
            'when' => true,
            'set' => true,
            'values' => true,
            'from' => true,
            'join' => true,
            'and' => true,
            'or' => true,
            'as' => true,
            'select' => true,
            'by' => true,
            'in' => true, // "IN (" je seznam, ne funkce — závorky nutí; necháme přes precedenci
        ];

        return !isset($notFunction[$token]);
    }

    private static function isRedundantGroupingPair(string $sql, int $open, int $close): bool
    {
        $inner = substr($sql, $open + 1, $close - $open - 1);
        $trimmed = trim($inner);
        if ($trimmed === '') {
            return false;
        }
        // Subdotaz musí zůstat v závorkách
        if (preg_match('/^select\b/', $trimmed) === 1) {
            return false;
        }

        $innerPrec = self::topLevelOperatorPrecedence($trimmed);
        $leftPrec = self::neighborOperatorPrecedence($sql, $open, true);
        $rightPrec = self::neighborOperatorPrecedence($sql, $close, false);

        // Striktní > kvůli asociativitě: a-(b-c) nesmí přijít o závorky (8 ≯ 8).
        return $innerPrec > $leftPrec && $innerPrec > $rightPrec;
    }

    /**
     * Precedence nejslabšího operátoru na hloubce 0; atom / jen funkční volání → vysoká.
     */
    private static function topLevelOperatorPrecedence(string $expr): int
    {
        $expr = trim($expr);
        $len = strlen($expr);
        $depth = 0;
        $quote = null;
        $minPrec = 100;
        $foundOp = false;

        for ($i = 0; $i < $len; $i++) {
            $ch = $expr[$i];
            if ($quote !== null) {
                if ($ch === '\\' && $i + 1 < $len) {
                    $i++;
                    continue;
                }
                if ($ch === $quote) {
                    if (($quote === "'" || $quote === '"') && $i + 1 < $len && $expr[$i + 1] === $quote) {
                        $i++;
                        continue;
                    }
                    $quote = null;
                }
                continue;
            }
            if ($ch === "'" || $ch === '"') {
                $quote = $ch;
                continue;
            }
            if ($ch === '(') {
                $depth++;
                continue;
            }
            if ($ch === ')') {
                $depth = max(0, $depth - 1);
                continue;
            }
            if ($depth !== 0) {
                continue;
            }

            // Víceznakové / slovní operátory (substr — \G+offset v PHP není spolehlivé)
            $rest = substr($expr, $i);
            if (preg_match(
                '/^(?:<=>|<>|!=|<=|>=|<<|>>|\bor\b|\bxor\b|\band\b|\bnot\b|\bbetween\b|\blike\b|\bin\b|\bis\b|\bdiv\b|\bmod\b|\brlike\b|\bregexp\b|[+\-*\/%=&|<>^])/i',
                $rest,
                $m
            ) === 1) {
                $op = strtolower($m[0]);
                // Unární +/- / NOT na začátku nebo po operátoru — přeskoč jako unární
                if (($op === '+' || $op === '-' || $op === 'not') && self::isUnaryContext($expr, $i)) {
                    $i += strlen($m[0]) - 1;
                    continue;
                }
                $prec = self::operatorPrecedence($op);
                if ($prec < $minPrec) {
                    $minPrec = $prec;
                }
                $foundOp = true;
                $i += strlen($m[0]) - 1;
            }
        }

        return $foundOp ? $minPrec : 100;
    }

    private static function isUnaryContext(string $expr, int $opPos): bool
    {
        $j = $opPos - 1;
        while ($j >= 0 && ctype_space($expr[$j])) {
            $j--;
        }
        if ($j < 0) {
            return true;
        }
        $prev = $expr[$j];
        return $prev === '(' || $prev === ',' || $prev === '=' || $prev === '<' || $prev === '>'
            || $prev === '+' || $prev === '-' || $prev === '*' || $prev === '/' || $prev === '%'
            || $prev === '&' || $prev === '|' || $prev === '^' || $prev === '!';
    }

    private static function operatorPrecedence(string $op): int
    {
        return match ($op) {
            'or', 'xor' => 1,
            'and' => 2,
            'not' => 3,
            '=', '<=>', '<>', '!=', '<', '>', '<=', '>=',
            'between', 'like', 'in', 'is', 'rlike', 'regexp' => 4,
            '|' => 5,
            '&' => 6,
            '<<', '>>' => 7,
            '+', '-' => 8,
            '*', '/', '%', 'div', 'mod' => 9,
            '^' => 10,
            default => 4,
        };
    }

    /**
     * Precedence operátoru těsně vlevo od pozice (lookingLeft=true: před open)
     * nebo vpravo (za close). Žádný operátor / oddělovač klauzule → 0.
     */
    private static function neighborOperatorPrecedence(string $sql, int $pos, bool $lookingLeft): int
    {
        $len = strlen($sql);
        if ($lookingLeft) {
            $j = $pos - 1;
            while ($j >= 0 && ctype_space($sql[$j])) {
                $j--;
            }
            if ($j < 0) {
                return 0;
            }
            // Oddělovače select-listu / klauzulí
            if (in_array($sql[$j], [',', '(', ')'], true)) {
                return 0;
            }
            // Slovní token vlevo
            if (preg_match('/[a-z0-9_]$/', $sql[$j])) {
                $end = $j;
                while ($j >= 0 && preg_match('/[a-z0-9_]/', $sql[$j])) {
                    $j--;
                }
                $token = substr($sql, $j + 1, $end - $j);
                return self::clauseOrOperatorPrecedence($token);
            }
            // Symbolický operátor (ber nejdelší shodu končící na $j)
            $slice = substr($sql, max(0, $j - 2), $j - max(0, $j - 2) + 1);
            foreach (['<=>', '<>', '!=', '<=', '>=', '<<', '>>'] as $multi) {
                if (str_ends_with($slice, $multi)) {
                    return self::operatorPrecedence($multi);
                }
            }
            return self::operatorPrecedence($sql[$j]);
        }

        $j = $pos + 1;
        while ($j < $len && ctype_space($sql[$j])) {
            $j++;
        }
        if ($j >= $len) {
            return 0;
        }
        if (in_array($sql[$j], [',', '(', ')'], true)) {
            return 0;
        }
        $rest = substr($sql, $j);
        if (preg_match('/^([a-z0-9_]+)/', $rest, $m) === 1) {
            return self::clauseOrOperatorPrecedence($m[1]);
        }
        if (preg_match('/^(<=>|<>|!=|<=|>=|<<|>>|[+\-*\/%=&|<>^])/', $rest, $m) === 1) {
            return self::operatorPrecedence($m[1]);
        }

        return 0;
    }

    /** Klauzule SELECT/AS/FROM/… mají vazební sílu 0 (neoperátor). */
    private static function clauseOrOperatorPrecedence(string $token): int
    {
        static $clauses = [
            'select' => true, 'from' => true, 'where' => true, 'group' => true, 'order' => true,
            'having' => true, 'limit' => true, 'offset' => true, 'union' => true, 'as' => true,
            'join' => true, 'inner' => true, 'left' => true, 'right' => true, 'outer' => true,
            'cross' => true, 'on' => true, 'using' => true, 'by' => true, 'asc' => true,
            'desc' => true, 'distinct' => true, 'all' => true, 'case' => true, 'when' => true,
            'then' => true, 'else' => true, 'end' => true,
        ];
        if (isset($clauses[$token])) {
            return 0;
        }
        if (in_array($token, ['or', 'xor', 'and', 'not', 'between', 'like', 'in', 'is', 'div', 'mod', 'rlike', 'regexp'], true)) {
            return self::operatorPrecedence($token);
        }

        // Identifikátor (alias tabulky, název sloupce, …) — neoperátor
        return 0;
    }
}
