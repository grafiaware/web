<?php
declare(strict_types=1);

namespace Test\Unit\Application\TestRecord;

use PHPUnit\Framework\TestCase;
use Site\NajdiSi\ConfigurationTestRecord;

/**
 * T3: kroky scénářů v konfiguraci (výběr kroku v tlačítku záznamu) odpovídají krokům v textech scénářů
 * docs/vp/testy/simulace/ – při úpravě jednoho je nutné upravit i druhé.
 */
final class TestRecordScenariosTest extends TestCase
{
    private const DOCS = __DIR__ . '/../../../../docs/vp/testy/simulace';

    public function testStepsInConfigurationMatchScenarioTexts(): void
    {
        $docSteps = [];
        foreach (glob(self::DOCS . '/S*.md') as $file) {
            preg_match_all('/^\| (S\d\.\d+) \|/m', (string) file_get_contents($file), $m);
            foreach ($m[1] as $key) {
                $docSteps[$key] = true;   // tabulka kroků a tabulka nápověd mají stejné číslo
            }
        }
        $configSteps = [];
        foreach (ConfigurationTestRecord::scenarios() as $code => $scenario) {
            $this->assertNotSame('', $scenario['title'], $code);
            foreach ($scenario['steps'] as $key => $step) {
                $this->assertStringStartsWith($code . '.', $key);
                $this->assertNotSame('', $step['title'], $key);
                $configSteps[$key] = true;
            }
        }
        $this->assertNotEmpty($docSteps, 'Texty scénářů nenalezeny v ' . self::DOCS);
        $this->assertSame([], array_keys(array_diff_key($docSteps, $configSteps)), 'Kroky v textech chybí v konfiguraci');
        $this->assertSame([], array_keys(array_diff_key($configSteps, $docSteps)), 'Kroky v konfiguraci chybí v textech');
    }

    public function testEveryStepHasHint(): void
    {
        foreach (glob(self::DOCS . '/S*.md') as $file) {
            $text = (string) file_get_contents($file);
            [$steps, $hints] = array_pad(preg_split('/^## Nápovědy/m', $text, 2), 2, '');
            preg_match_all('/^\| (S\d\.\d+) \|/m', $steps, $s);
            preg_match_all('/^\| (S\d\.\d+) \|/m', $hints, $h);
            $this->assertSame($s[1], $h[1], basename($file) . ': každý krok má nápovědu ve stejném pořadí');
        }
    }
}
