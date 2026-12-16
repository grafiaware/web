<?php
namespace Test\Unit\Application\Admin;

use Application\Admin\AdminCatalog;
use Application\Feature\FeatureFlags;
use PHPUnit\Framework\TestCase;

/** #170 (ADR 004): katalog administrace – přepínače, role, adresy. */
class AdminCatalogTest extends TestCase {

    private function config(): array {
        return [
            'groups' => ['program' => 'Program', 'ucty' => 'Účty'],
            'pages' => [
                'eventy' => ['title' => 'Eventy', 'group' => 'program', 'module' => 'events', 'template' => 'vp/event', 'roles' => ['events_administrator']],
                'losovani' => ['title' => 'Losování', 'group' => 'program', 'url' => 'events/v1/lottery', 'roles' => ['events_administrator'], 'feature' => 'vp.losovani'],
                'ucty' => ['title' => 'Účty', 'group' => 'ucty', 'module' => 'auth', 'template' => 'auth/admin/admin-credentials', 'roles' => fn() => ['auth_role_grantor', 'events_administrator']],
            ],
        ];
    }

    private function catalog(array $flags): AdminCatalog {
        return new AdminCatalog($this->config(), new FeatureFlags($flags));
    }

    public function testDisabledCatalogHasNoPages(): void {
        $c = $this->catalog([]);
        $this->assertFalse($c->isEnabled());
        $this->assertSame([], $c->pagesFor('events_administrator'));
        $this->assertFalse($c->hasAnyPage('events_administrator'));
        $this->assertFalse($c->canOpen('eventy', 'events_administrator', 'events'));
    }

    public function testRolesFeaturesAndGroups(): void {
        $c = $this->catalog([AdminCatalog::FEATURE => true]);
        $this->assertSame(['eventy', 'ucty'], array_keys($c->pagesFor('events_administrator')), 'losování bez svého přepínače není');
        $this->assertSame(['ucty'], array_keys($c->pagesFor('auth_role_grantor')), 'role z funkce (politika modulu)');
        $this->assertSame([], $c->pagesFor('visitor'));
        $this->assertSame([], $c->pagesFor(null), 'nepřihlášený nevidí nic');

        $c = $this->catalog([AdminCatalog::FEATURE => true, 'vp.losovani' => true]);
        $this->assertSame(['Program' => ['eventy', 'losovani'], 'Účty' => ['ucty']],
            array_map('array_keys', $c->groupedFor('events_administrator')));
    }

    public function testCanOpenOnlyTemplatePageOfItsModule(): void {
        $c = $this->catalog([AdminCatalog::FEATURE => true, 'vp.losovani' => true]);
        $this->assertTrue($c->canOpen('eventy', 'events_administrator', 'events'));
        $this->assertFalse($c->canOpen('eventy', 'events_administrator', 'auth'), 'stránka jiného modulu');
        $this->assertFalse($c->canOpen('ucty', 'events_administrator', 'events'));
        $this->assertTrue($c->canOpen('ucty', 'events_administrator', 'auth'));
        $this->assertFalse($c->canOpen('losovani', 'events_administrator', 'events'), 'odkaz se neotevírá jako šablona');
        $this->assertFalse($c->canOpen('eventy', 'visitor', 'events'));
        $this->assertFalse($c->canOpen('neni', 'events_administrator', 'events'));
    }

    public function testHref(): void {
        $c = $this->catalog([AdminCatalog::FEATURE => true, 'vp.losovani' => true]);
        $this->assertSame('web/v1/administrace/eventy', AdminCatalog::href($c->page('eventy')));
        $this->assertSame('web/v1/administrace/ucty', AdminCatalog::href($c->page('ucty')));
        $this->assertSame('events/v1/lottery', AdminCatalog::href($c->page('losovani')));
        $this->assertSame('auth/v1/administrace/ucty', AdminCatalog::contentHref('auth', 'ucty'));
        $this->assertSame('web/v1/administrace', AdminCatalog::indexHref());
        $this->assertSame('events/v1/administrace', AdminCatalog::indexContentHref());
        $this->assertSame('events/v1/administracemenu', AdminCatalog::menuHref());
        $this->assertSame('events/v1/administracemenu/eventy', AdminCatalog::menuHref('eventy'));
    }

    public function testNajdiSiCatalogTemplatesExist(): void {
        $config = \Site\NajdiSi\ConfigurationAdmin::admin();
        $static = dirname(__DIR__, 4) . '/local/site/najdisi/static/';
        foreach ($config['pages'] as $key => $page) {
            $this->assertArrayHasKey($page['group'], $config['groups'], "Stránka $key má neznámou skupinu.");
            $this->assertTrue(isset($page['template']) xor isset($page['url']), "Stránka $key: buď šablona, nebo odkaz.");
            if (isset($page['template'])) {
                $this->assertContains($page['module'], ['events', 'auth'], "Stránka $key: modul.");
                $this->assertFileExists($static . $page['template'] . '/template.php', "Stránka $key: šablona.");
            }
        }
    }
}
