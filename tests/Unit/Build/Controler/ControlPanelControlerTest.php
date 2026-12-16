<?php

declare(strict_types=1);

namespace Test\Unit\Build\Controler;

use Build\Middleware\Build\Controler\ControlPanelControler;
use Build\Migration\ReleaseBaseline;
use PHPUnit\Framework\TestCase;
use Test\Unit\Build\Controler\Support\BuildControlerTestTrait;

final class ControlPanelControlerTest extends TestCase
{
    use BuildControlerTestTrait;

    public function testPanelListsLegacyActionsAndMigrationForms(): void
    {
        $ctrl = $this->makeBuildControler(ControlPanelControler::class);
        $response = $ctrl->panel($this->buildRequest(null, '/web/'));
        $html = $this->responseBody($response);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('<h3>Panel</h3>', $html);
        $this->assertStringContainsString('build/listconfig', $html);
        $this->assertStringContainsString('build/dropdb', $html);
        $this->assertStringContainsString('build/createdb', $html);
        $this->assertStringContainsString('<h3>Migrace databází</h3>', $html);
        $this->assertStringContainsString('build/migrations/status', $html);
        $this->assertStringContainsString('build/migrations/migrate', $html);
        $this->assertStringContainsString('build/migrations/baseline', $html);
        $this->assertStringContainsString('name="target" value="events"', $html);
        $this->assertStringContainsString(
            'name="release" value="' . ReleaseBaseline::PRODUCTION . '"',
            $html
        );
        $this->assertStringContainsString('href="/web/"', $html);
        $this->assertStringContainsString('Vývoj:', $html);
        $production = defined('PES_RUNNING_ON_PRODUCTION_HOST') && PES_RUNNING_ON_PRODUCTION_HOST;
        $this->assertFalse($production, 'Unit bootstrap nemá běžet jako produkční host.');
    }
}
