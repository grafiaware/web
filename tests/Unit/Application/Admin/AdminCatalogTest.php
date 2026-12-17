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
        $this->assertSame('Program', $sections['events']['groups']['program']['title']);
        $this->assertSame(['eventy', 'losovani'], array_keys($sections['events']['groups']['program']['pages']));
        $this->assertSame(['obsluha'], array_keys($sections['role']['groups']['ucty']['pages']));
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
        $this->assertSame('events/v1/administrace/a__administrace', AdminCatalog::indexContentHref());
        $this->assertSame('events/v1/administracemenu', AdminCatalog::menuHref());
        $this->assertSame('events/v1/administracemenu/eventy', AdminCatalog::menuHref('eventy'));
        $this->assertSame('events/v1/administracemenu/driver/g__events__program', AdminCatalog::menuHref('driver/g__events__program'));
    }

    private function configWithAreas(): array {
        $c = $this->config();
        $c['areas'] = [
            'administrace' => ['title' => 'Administrace', 'feature' => 'vp.administrace'],
            'navstevnik' => ['title' => 'Můj profil', 'button' => 'Můj profil', 'feature' => 'vp.profily'],
        ];
        $c['sections']['navstevnik'] = ['title' => 'Můj profil', 'area' => 'navstevnik', 'roles' => ['visitor'], 'groups' => ['profil' => 'Profil']];
        $c['pages']['profil'] = ['title' => 'Profil', 'section' => 'navstevnik', 'group' => 'profil', 'module' => 'events', 'template' => 'events/profil-navstevnika'];
        $c['pages']['vstupenka'] = ['title' => 'Vstupenka', 'section' => 'navstevnik', 'group' => 'profil', 'url' => 'events/v1/ticket/page'];
        return $c;
    }

    public function testAreasHaveOwnFeatureRolesAndAddresses(): void {
        $c = new AdminCatalog($this->configWithAreas(), new FeatureFlags(['vp.profily' => true]));
        $this->assertFalse($c->isEnabled(), 'administrace vypnutá');
        $this->assertTrue($c->isEnabled('navstevnik'));
        $this->assertSame(['navstevnik'], $c->areasFor('visitor'));
        $this->assertSame([], $c->areasFor('events_administrator'), 'administrace vypnutá, profil jen visitor');
        $this->assertSame(['profil', 'vstupenka'], array_keys($c->pagesFor('visitor', 'navstevnik')));
        $this->assertSame([], $c->pagesFor('visitor', 'administrace'));
        $this->assertTrue($c->canOpen('profil', 'visitor', 'events'));
        $this->assertSame('web/v1/navstevnik/profil', AdminCatalog::href($c->page('profil')));
        $this->assertSame('web/v1/navstevnik', AdminCatalog::indexHref('navstevnik'));
        $this->assertSame('events/v1/administrace/a__navstevnik', AdminCatalog::indexContentHref('navstevnik'));
        $this->assertSame('navstevnik', AdminCatalog::areaFromNavKey(AdminCatalog::areaNavKey('navstevnik')));
        $this->assertSame('navstevnik', $c->areaOf('profil'));
        $this->assertSame('navstevnik', $c->areaOf('s__navstevnik'));
        $this->assertSame('navstevnik', $c->areaOf('a__navstevnik'));
        $this->assertSame('Můj profil', $c->navTitle('a__navstevnik'));
        $this->assertSame('Můj profil', $c->areaButton('navstevnik'));

        $both = new AdminCatalog($this->configWithAreas(), new FeatureFlags(['vp.profily' => true, 'vp.administrace' => true]));
        $this->assertSame(['administrace'], $both->areasFor('events_administrator'));
        $this->assertSame(['eventy', 'obsluha'], array_keys($both->pagesFor('events_administrator', 'administrace')));

        $driver = \Application\Admin\AdminMenuDriver::html(null, 'Můj profil', false, 's__navstevnik', 'navstevnik');
        $this->assertStringContainsString('href="web/v1/navstevnik"', $driver);
        $this->assertStringContainsString('data-red-content="events/v1/administrace/a__navstevnik"', $driver);
    }

    public function testNavTitle(): void {
        $c = $this->catalog([AdminCatalog::FEATURE => true]);
        $this->assertSame('s__events', AdminCatalog::sectionNavKey('events'));
        $this->assertSame('g__events__program', AdminCatalog::groupNavKey('events', 'program'));
        $this->assertSame('Veletrh', $c->navTitle('s__events'));
        $this->assertSame('Program', $c->navTitle('g__events__program'));
        $this->assertNull($c->navTitle('g__events__neni'));
        $this->assertMatchesRegularExpression('/^[[:alnum:]_-]+$/', AdminCatalog::groupNavKey('events', 'program'), 'parametr routy');
        $this->assertNull($c->navTitle('eventy'));
    }

    public function testMenuDriverHasCascadeAttributesOnlyForTemplatePages(): void {
        $c = $this->catalog([AdminCatalog::FEATURE => true, 'vp.losovani' => true]);
        $html = \Application\Admin\AdminMenuDriver::html($c->page('ucty'), 'Účty', true);
        $this->assertStringContainsString('class="presented"', $html);
        $this->assertStringContainsString('href="web/v1/administrace/ucty"', $html);
        $this->assertStringContainsString('data-red-content="auth/v1/administrace/ucty"', $html);
        $this->assertStringContainsString('data-red-presenteddriver="events/v1/administracemenu/presenteddriver/ucty"', $html);

        $group = \Application\Admin\AdminMenuDriver::html(null, 'Program', false, 'g__events__program');
        $this->assertStringContainsString('data-red-content="events/v1/administrace/a__administrace"', $group);
        $this->assertStringContainsString('data-red-driver="events/v1/administracemenu/driver/g__events__program"', $group);

        $link = \Application\Admin\AdminMenuDriver::html($c->page('losovani'), 'Losování', false);
        $this->assertStringContainsString('href="events/v1/lottery"', $link);
        $this->assertStringNotContainsString('data-red-content', $link, 'samostatná stránka – menuSwap ji nepřepíná');
    }

    public function testNajdiSiCatalogTemplatesExist(): void {
        $config = \Site\NajdiSi\ConfigurationAdmin::admin();
        $static = dirname(__DIR__, 4) . '/local/site/najdisi/static/';
        foreach ($config['pages'] as $key => $page) {
            $this->assertArrayHasKey($page['section'], $config['sections'], "Stránka $key má neznámou sekci.");
            $this->assertArrayHasKey($page['group'], $config['sections'][$page['section']]['groups'], "Stránka $key má neznámou skupinu.");
            $this->assertTrue(isset($page['template']) xor isset($page['url']), "Stránka $key: buď šablona, nebo odkaz.");
            if (isset($page['template'])) {
                $this->assertContains($page['module'], ['events', 'auth', 'red'], "Stránka $key: modul.");
                $this->assertFileExists($static . $page['template'] . '/template.php', "Stránka $key: šablona.");
            }
        }
    }
}
