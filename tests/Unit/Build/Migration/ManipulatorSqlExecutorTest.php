<?php

declare(strict_types=1);

namespace Test\Unit\Build\Migration;

use Build\Migration\ManipulatorSqlExecutor;
use Pes\Database\Manipulator\Manipulator;
use PHPUnit\Framework\TestCase;

final class ManipulatorSqlExecutorTest extends TestCase
{
    public function testStripsLineCommentsBeforeSequenceSoSemicolonInCommentDoesNotSplit(): void
    {
        $sql = <<<'SQL'
-- komentář; se středníkem
ALTER TABLE t ADD COLUMN note VARCHAR(100) NOT NULL DEFAULT 'a;b';
SQL;

        $captured = null;
        $manipulator = $this->createMock(Manipulator::class);
        $manipulator->expects($this->once())
            ->method('executeSequence')
            ->willReturnCallback(static function (string $sanitized) use (&$captured): void {
                $captured = $sanitized;
            });

        (new ManipulatorSqlExecutor($manipulator))->executeScript($sql);

        $this->assertIsString($captured);
        $this->assertStringNotContainsString('komentář', $captured);
        $this->assertStringContainsString("'a;b'", $captured);
        $this->assertSame(1, $this->countStatementsTerminatorSemicolons($captured));
    }

    /**
     * Stejná intent jako Manipulator::sqlExplode — počítá `;` mimo jednoduché/ dvojité uvozovky.
     */
    private function countStatementsTerminatorSemicolons(string $sql): int
    {
        $inSingle = false;
        $inDouble = false;
        $count = 0;
        $len = strlen($sql);
        for ($i = 0; $i < $len; ++$i) {
            $c = $sql[$i];
            if ($c === '\\' && ($inSingle || $inDouble) && $i + 1 < $len) {
                ++$i;
                continue;
            }
            if (!$inDouble && $c === "'") {
                $inSingle = !$inSingle;
                continue;
            }
            if (!$inSingle && $c === '"') {
                $inDouble = !$inDouble;
                continue;
            }
            if (!$inSingle && !$inDouble && $c === ';') {
                ++$count;
            }
        }

        return $count;
    }
}