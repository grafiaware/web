<?php

declare(strict_types=1);

namespace Test\Unit\Build\Migration;

use PHPUnit\Framework\TestCase;

/**
 * InnoDB bez innodb_large_prefix (typicky MySQL 5.6 Antelope/COMPACT) odmítne index > 767 B.
 * utf8mb4 VARCHAR(n) = 4×n; unit test hlídá CREATE TABLE ve verzovaných migracích.
 */
final class MigrationInnoDbIndexBudgetTest extends TestCase
{
    private const MAX_INDEX_BYTES = 767;

    public function testVersionedMigrationsStayWithinInnoDbCompactIndexLimit(): void
    {
        $root = dirname(__DIR__, 4) . '/migrations';
        $this->assertDirectoryExists($root);

        $violations = [];
        foreach (['red', 'auth', 'events'] as $target) {
            $dir = $root . '/' . $target;
            if (!is_dir($dir)) {
                continue;
            }
            foreach (glob($dir . '/*.sql') ?: [] as $path) {
                foreach ($this->indexBudgets(file_get_contents($path) ?: '', basename($path)) as $row) {
                    if ($row['bytes'] > self::MAX_INDEX_BYTES) {
                        $violations[] = sprintf(
                            '%s.%s key=%s bytes=%d (%s)',
                            $target,
                            $row['file'],
                            $row['key'],
                            $row['bytes'],
                            $row['parts']
                        );
                    }
                }
            }
        }

        $this->assertSame([], $violations, "Indexy nad " . self::MAX_INDEX_BYTES . " B:\n" . implode("\n", $violations));
    }

    public function testR1SchoolReservationUsesPrefixEmailIndexAndConditionalCapacity(): void
    {
        $path = dirname(__DIR__, 4) . '/migrations/events/20261122000001_r1_school_reservation.sql';
        $this->assertFileExists($path);
        $sql = file_get_contents($path);
        $this->assertIsString($sql);
        $this->assertStringContainsString('contact_email(190)', $sql);
        $this->assertStringContainsString('information_schema.COLUMNS', $sql);
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS reservation_offer', $sql);
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS school_reservation', $sql);
        $this->assertDoesNotMatchRegularExpression(
            '/KEY\s+school_reservation_offer_email_idx\s*\(\s*offer_id_fk\s*,\s*contact_email\s*\)/i',
            $sql,
            'R1 nesmí mít plný utf8mb4 index na contact_email bez prefixu'
        );
    }

    /**
     * @return list<array{file: string, key: string, bytes: int, parts: string}>
     */
    private function indexBudgets(string $sql, string $file): array
    {
        $out = [];
        if (!preg_match_all(
            '/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?(\w+)`?\s*\((.*?)\)\s*ENGINE.*?CHARSET=(\w+)/is',
            $sql,
            $tables,
            PREG_SET_ORDER
        )) {
            return $out;
        }

        foreach ($tables as $tableMatch) {
            $body = $tableMatch[2];
            $charset = strtolower($tableMatch[3]);
            $cols = $this->parseColumns($body);

            foreach ($this->parseKeyColumnLists($body) as $keyName => $columnsSql) {
                $total = 0;
                $parts = [];
                foreach (explode(',', $columnsSql) as $part) {
                    $part = trim($part);
                    if (!preg_match('/`?(\w+)`?(?:\((\d+)\))?/', $part, $pm)) {
                        continue;
                    }
                    $bytes = $this->columnIndexBytes($cols[$pm[1]] ?? 'INT', $charset, $pm[2] ?? null);
                    $total += $bytes;
                    $parts[] = $pm[1] . ':' . $bytes;
                }
                $out[] = [
                    'file' => $file,
                    'key' => $keyName,
                    'bytes' => $total,
                    'parts' => implode(', ', $parts),
                ];
            }
        }

        return $out;
    }

    /**
     * KEY … (col, col(190)) — závorky v prefixu nesmí oříznout seznam sloupců.
     *
     * @return array<string, string> key name => raw column list
     */
    private function parseKeyColumnLists(string $body): array
    {
        $keys = [];
        if (!preg_match_all('/(?:UNIQUE\s+)?KEY\s+`?(\w+)`?\s*\(/i', $body, $matches, PREG_OFFSET_CAPTURE)) {
            return $keys;
        }
        foreach ($matches[1] as $i => [$name, $nameOffset]) {
            $openParen = (int) $matches[0][$i][1] + strlen($matches[0][$i][0]) - 1;
            $depth = 0;
            $end = $openParen;
            $len = strlen($body);
            for ($p = $openParen; $p < $len; $p++) {
                $ch = $body[$p];
                if ($ch === '(') {
                    $depth++;
                } elseif ($ch === ')') {
                    $depth--;
                    if ($depth === 0) {
                        $end = $p;
                        break;
                    }
                }
            }
            $keys[$name] = substr($body, $openParen + 1, $end - $openParen - 1);
        }

        return $keys;
    }

    /**
     * @return array<string, string>
     */
    private function parseColumns(string $body): array
    {
        $cols = [];
        foreach (preg_split("/\r\n|\n|\r/", $body) ?: [] as $line) {
            $line = rtrim(trim($line), ',');
            if ($line === '' || !preg_match('/^`?(\w+)`?\s+(.+)$/i', $line, $m)) {
                continue;
            }
            if (in_array(strtoupper($m[1]), ['PRIMARY', 'UNIQUE', 'KEY', 'CONSTRAINT', 'INDEX', 'FOREIGN'], true)) {
                continue;
            }
            $cols[$m[1]] = $m[2];
        }

        return $cols;
    }

    private function columnIndexBytes(string $definition, string $tableCharset, ?string $prefix): int
    {
        if ($prefix !== null) {
            return (int) $prefix * $this->bytesPerChar($definition, $tableCharset);
        }
        if (preg_match('/(?:VARCHAR|CHAR)\((\d+)\)/i', $definition, $m) === 1) {
            return (int) $m[1] * $this->bytesPerChar($definition, $tableCharset);
        }
        if (preg_match('/\bBIGINT\b/i', $definition) === 1) {
            return 8;
        }
        if (preg_match('/\bINT\b/i', $definition) === 1) {
            return 4;
        }
        if (preg_match('/\bSMALLINT\b/i', $definition) === 1) {
            return 2;
        }
        if (preg_match('/\bTINYINT\b/i', $definition) === 1) {
            return 1;
        }
        if (preg_match('/\bDATE\b/i', $definition) === 1) {
            return 3;
        }
        if (preg_match('/\b(?:DATETIME|TIMESTAMP)\b/i', $definition) === 1) {
            return 8;
        }

        return 0;
    }

    private function bytesPerChar(string $definition, string $tableCharset): int
    {
        if (preg_match('/CHARACTER\s+SET\s+ascii/i', $definition) === 1) {
            return 1;
        }
        if (preg_match('/CHARACTER\s+SET\s+utf8mb3|\bCHARACTER\s+SET\s+utf8\b/i', $definition) === 1) {
            return 3;
        }
        if (preg_match('/CHARACTER\s+SET\s+utf8mb4/i', $definition) === 1) {
            return 4;
        }

        return match ($tableCharset) {
            'ascii' => 1,
            'utf8', 'utf8mb3' => 3,
            default => 4,
        };
    }
}
