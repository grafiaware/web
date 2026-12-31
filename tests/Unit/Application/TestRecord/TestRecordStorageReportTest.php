<?php
declare(strict_types=1);

namespace Test\Unit\Application\TestRecord;

use Application\TestRecord\SimpleXlsx;
use Application\TestRecord\TestRecordReport;
use Application\TestRecord\TestRecordStorage;
use PHPUnit\Framework\TestCase;

/** T3: úložiště SQLite, kroky z událostí, návrh hodnocení A–E, protokol .md a .xlsx. */
final class TestRecordStorageReportTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite chybí');
        }
        $this->file = sys_get_temp_dir() . '/t3-' . uniqid() . '/test_record.sqlite';
    }

    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
            unlink(dirname($this->file) . '/.htaccess');
            rmdir(dirname($this->file));
        }
    }

    public function testStorageRunsAndEvents(): void
    {
        $s = new TestRecordStorage($this->file);
        $id = $s->startRun('T1', 'S1', 'Návštěvník', 'UA', '390×844');
        $this->assertNotNull($s->openRun($id));
        $s->addEvent($id, 'step_start', 'S1.1');
        $s->addEvent($id, 'request', null, 'GET', '/web/v1/navstevnik', 200, 12);
        $this->assertCount(2, $s->events($id));
        $this->assertSame(1, (int) $s->runs()[0]['requests']);
        $s->endRun($id);
        $this->assertNull($s->openRun($id), 'ukončený průchod nepřijímá události');
        $this->assertNotNull($s->run($id));
        $this->expectException(\InvalidArgumentException::class);
        $s->addEvent($id, 'neznamy');
    }

    private static function e(string $time, string $type, ?string $step = null, array $more = []): array
    {
        return ['created' => '2027-01-05 10:' . $time, 'type' => $type, 'step' => $step, 'method' => $more['method'] ?? null,
            'path' => $more['path'] ?? null, 'status' => $more['status'] ?? null, 'text' => $more['text'] ?? null];
    }

    /** Stejná chyba JS se v poznámkách kroku sloučí s počtem; různé chyby zvlášť, každá se počítá (hodnocení B). */
    public function testRepeatedJsErrorsAreMerged(): void
    {
        $err = 'TypeError: editor is undefined @ editorSetup.js:192';
        $events = [self::e('00:00', 'step_start', 'S1.4')];
        foreach (['00:10', '00:11', '00:12'] as $t) {
            $events[] = self::e($t, 'js_error', 'S1.4', ['text' => $err]);
        }
        $events[] = self::e('00:20', 'js_error', 'S1.4', ['text' => 'Jiná chyba @ x.js:1']);
        $events[] = self::e('00:30', 'step_done', 'S1.4');
        $step = array_column(TestRecordReport::steps($events, ['S1.4' => ['title' => 'Profil']]), null, 'step')['S1.4'];
        $this->assertSame(['Chyba JS (×3): ' . $err, 'Chyba JS: Jiná chyba @ x.js:1'], $step['notes']);
        $this->assertSame(4, $step['jsErrors']);
        $this->assertSame('B', $step['grade']);
    }

    public function testStepsAndGrades(): void
    {
        $get = fn(string $path, int $status = 200) => ['method' => 'GET', 'path' => $path, 'status' => $status];
        $events = [
            self::e('00:00', 'request', null, $get('/')),                                   // před prvním krokem
            self::e('00:10', 'step_start', 'S1.1'),
            self::e('00:20', 'request', null, $get('/auth/v1/registration')),
            self::e('01:00', 'step_done', 'S1.1'),                                          // A: 50 s, na cestě
            self::e('01:10', 'step_start', 'S1.2'),
            self::e('01:20', 'request', null, $get('/web/v1/muj-ucet')),                    // mimo cestu → B
            self::e('02:00', 'step_done', 'S1.2'),
            self::e('02:10', 'step_start', 'S1.3'),
            self::e('02:30', 'hint1', 'S1.3'),
            self::e('03:00', 'flash', null, ['text' => 'Souhlas uložen.']),
            self::e('03:10', 'step_done', 'S1.3'),                                          // C
            self::e('03:20', 'step_start', 'S1.4'),
            self::e('03:30', 'hint2', 'S1.4'),
            self::e('04:00', 'step_start', 'S1.5'),                                         // S1.4 bez Hotovo, D
            self::e('04:10', 'stuck', 'S1.5', ['text' => 'Nevím, kde nahrát']),
            self::e('04:20', 'note', null, ['text' => 'tlačítko je mimo obrazovku']),
            self::e('04:30', 'request', null, $get('/events/v1/x', 500)),
        ];
        $defs = ['S1.1' => ['title' => 'Registrace', 'area' => 'registrace', 'paths' => ['auth/v1/registration']],
            'S1.2' => ['title' => 'Přihlášení', 'paths' => ['auth/v1/login']]];
        $steps = TestRecordReport::steps($events, $defs);
        $byStep = array_column($steps, null, 'step');
        $this->assertSame(['–', 'S1.1', 'S1.2', 'S1.3', 'S1.4', 'S1.5'], array_column($steps, 'step'));
        $this->assertSame('A', $byStep['S1.1']['grade']);
        $this->assertSame(50, $byStep['S1.1']['seconds']);
        $this->assertSame('Registrace', $byStep['S1.1']['title']);
        $this->assertSame('B', $byStep['S1.2']['grade']);
        $this->assertSame(1, $byStep['S1.2']['offPath']);
        $this->assertSame('C', $byStep['S1.3']['grade']);
        $this->assertSame(['Souhlas uložen.'], $byStep['S1.3']['flashes']);
        $this->assertSame('D', $byStep['S1.4']['grade']);
        $this->assertFalse($byStep['S1.4']['done']);
        $this->assertSame(40, $byStep['S1.4']['seconds'], 'konec kroku = začátek dalšího');
        $this->assertSame('E', $byStep['S1.5']['grade']);
        $this->assertSame(['Nevím, kde nahrát', 'tlačítko je mimo obrazovku'], $byStep['S1.5']['notes']);
        $this->assertSame(1, $byStep['S1.5']['errors']);
        $this->assertSame('', $byStep['–']['grade']);

        $md = TestRecordReport::markdown(['id' => 7, 'tester' => 'T1', 'scenario' => 'S1', 'device' => 'Návštěvník', 'started' => '2027-01-05 10:00:00',
            'ended' => null, 'user_agent' => 'UA', 'screen' => '390×844'], $steps, $events, 'Návštěvník před veletrhem');
        $this->assertStringContainsString('| S1.1 | Registrace | A | 0:50 | 1 | 0 | 0 |', $md);
        $this->assertStringContainsString('| S1.4 |  | D | 0:40 (bez Hotovo) |', $md);
        $this->assertStringContainsString('| S1.5 |  | E |', $md);
        $this->assertStringContainsString('nápověda 1', $md);

        $rows = TestRecordReport::overviewRows([['run' => ['id' => 7, 'tester' => 'T1', 'scenario' => 'S1', 'device' => 'Návštěvník'], 'steps' => $steps]]);
        $this->assertCount(6, $rows, 'hlavička + 5 kroků (bez „–“)');
        $xlsx = SimpleXlsx::build($rows);
        $tmp = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($tmp, $xlsx);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tmp));
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($tmp);
        $this->assertStringContainsString('<autoFilter ref="A1:P6"/>', $sheet);
        $this->assertStringContainsString('Nevím, kde nahrát', $sheet);
        $this->assertNotFalse(simplexml_load_string($sheet));
    }
}
