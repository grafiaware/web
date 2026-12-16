<?php
namespace Test\Unit\Application\Admin;

use Application\Admin\AdminCatalog;
use Application\Feature\FeatureFlags;
use PHPUnit\Framework\TestCase;

/** #170 (ADR 004): katalog administrace – přepínače, role, adresy. */
class AdminCatalogTest extends TestCase {

    private function config(): array {
        return [
            'sections' => [
                'events' => ['title' => 'Veletrh', 'roles' => ['events_administrator'], 'groups' => ['program' => 'Program']],
                'role' => ['title' => 'Role', 'roles' => fn() => ['auth_role_grantor'], 'groups' => ['ucty' => 'Účty']],
            ],
            'pages' => [
                'eventy' => ['title' => 'Eventy', 'section' => 'events', 'group' => 'program', 'module' => 'events', 'template' => 'vp/event'],
                'losovani' => ['title' => 'Losování', 'section' => 'events', 'group' => 'program', 'url' => 'events/v1/lottery', 'feature' => 'vp.losovani'],
                'ucty' => ['title' => 'Účty', 'section' => 'role', 'group' => 'ucty', 'module' => 'auth', 'template' => 'auth/admin/admin-credentials'],
                'obsluha' => ['title' => 'Obsluha', 'section' => 'role', 'group' => 'ucty', 'url' => 'auth/v1/admin/staff', 'roles' => ['auth_role_grantor', 'events_administrator']],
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

    public function testSectionRolesFeaturesAndOverride(): void {
        $c = $this->catalog([AdminCatalog::FEATURE => true]);
        $this->assertSame(['eventy', 'obsluha'], array_keys($c->pagesFor('events_administrator')), 'role sekce; losování bez přepínače; obsluha vlastní role');
        $this->assertSame(['ucty', 'obsluha'], array_keys($c->pagesFor('auth_role_grantor')), 'role sekce z funkce');
        $this->assertSame([], $c->pagesFor('visitor'));
        $this->assertSame([], $c->pagesFor(null), 'nepřihlášený nevidí nic');

        $c = $this->catalog([AdminCatalog::FEATURE => true, 'vp.losovani' => true]);
        $sections = $c->sectionsFor('events_administrator');
        $this->assertSame(['events', 'role'], array_keys($sections));
        $this->assertSame('Veletrh', $sections['events']['title']);
        $this->assertSame(['Program' => ['eventy', 'losovani']], array_map('array_keys', $sections['events']['groups']));
        $this->assertSame(['Účty' => ['obsluha']], array_map('array_keys', $sections['role']['groups']));
        $this->assertSame(['role'], array_keys($c->sectionsFor('auth_role_grantor')), 'jiná role = jiné menu');
    }

    public function testCanOpenOnlyTemplatePageOfItsModule(): void {
        $c = $this->catalog([AdminCatalog::FEATURE => true, 'vp.losovani' => true]);
        $this->assertTrue($c->canOpen('eventy', 'events_administrator', 'events'));
        $this->assertFalse($c->canOpen('eventy', 'events_administrator', 'auth'), 'stránka jiného modulu');
        $this->assertFalse($c->canOpen('ucty', 'events_administrator', 'auth'), 'stránka sekce, kterou role nemá');
        $this->assertTrue($c->canOpen('ucty', 'auth_role_grantor', 'auth'));
        $this->assertFalse($c->canOpen('ucty', 'auth_role_grantor', 'events'));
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
            $this->assertArrayHasKey($page['section'], $config['sections'], "Stránka $key má neznámou sekci.");
            $this->assertArrayHasKey($page['group'], $config['sections'][$page['section']]['groups'], "Stránka $key má neznámou skupinu.");
            $this->assertTrue(isset($page['template']) xor isset($page['url']), "Stránka $key: buď šablona, nebo odkaz.");
            if (isset($page['template'])) {
                $this->assertContains($page['module'], ['events', 'auth'], "Stránka $key: modul.");
                $this->assertFileExists($static . $page['template'] . '/template.php', "Stránka $key: šablona.");
            }
        }
    }
}
