<?php

declare(strict_types=1);

namespace Test\Unit\Build\Controler;

use Firewall\Middleware\OperatorAccess\OperatorAccessPolicy;
use Firewall\Middleware\OperatorAccess\OperatorArea;
use PHPUnit\Framework\TestCase;

/**
 * Hosting (PES_RUNNING_ON_PRODUCTION_HOST): všechna tlačítka pod „Panel“ až po „Migrace databází“
 * jsou zakázaná (UI i přímý POST přes OperatorAccess).
 */
final class ControlPanelProductionGuardTest extends TestCase
{
    /** @return list<string> */
    private function legacyPanelActions(): array
    {
        return [
            'listconfig',
            'createdb',
            'dropdb',
            'createusers',
            'dropusers',
            'droptables',
            'convert',
            'make',
            'import',
        ];
    }

    public function testLegacyPanelActionsForbiddenOnProduction(): void
    {
        $policy = new OperatorAccessPolicy(OperatorArea::build());
        foreach ($this->legacyPanelActions() as $action) {
            $this->assertTrue(
                $policy->isForbiddenOnProduction('/build/' . $action),
                $action
            );
            $this->assertTrue(
                $policy->isForbiddenOnProduction('/web/build/' . $action . '/'),
                $action
            );
        }
    }

    public function testMigrationActionsRemainAllowedOnProduction(): void
    {
        $policy = new OperatorAccessPolicy(OperatorArea::build());
        foreach ([
            '/build',
            '/build/migrations/status',
            '/build/migrations/migrate',
            '/build/migrations/baseline',
            '/build/login',
            '/build/logout',
        ] as $path) {
            $this->assertFalse($policy->isForbiddenOnProduction($path), $path);
        }
    }

    public function testOperatorAreaBuildListsAllLegacyPanelActions(): void
    {
        $area = OperatorArea::build();
        foreach ($this->legacyPanelActions() as $action) {
            $this->assertContains($action, $area->forbiddenOnProduction, $action);
        }
    }
}
