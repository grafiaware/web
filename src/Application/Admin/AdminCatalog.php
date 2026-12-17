<?php
namespace Application\Admin;

use Application\Feature\FeatureFlags;
use Site\ConfigurationCache;

/**
 * #170 (ADR 004): katalog administrace – které administrační stránky existují, komu patří a kde jsou.
 *
 * Zdroj: konfigurace site (Site\{Site}\ConfigurationAdmin::admin()), celé za přepínačem vp.administrace.
 * Stránka je buď šablona modulu (module + template) – stránka webu web/v1/administrace/{klíč} (layout webu, místo
 * svislého menu Red menu administrace), obsah kaskádou z {module}/v1/administrace/{klíč} – nebo odkaz na hotovou
 * stránku s vlastním kontrolérem (url).
 * Stránky jsou rozdělené do **sekcí** = samostatných administračních menu (odpovídají menu Red: přidělování rolí,
 * administrace events, administrace red). Oprávnění plyne ze zařazení stránky do sekce: stránku vidí role sekce;
 * stránka může role sekce nahradit vlastními (odkaz na hotovou stránku, jejíž kontrolér má jiné role).
 * Role mohou být pole, nebo funkce vracející pole. Další rozlišení (které role smí uživatel přidělit…) dělá formulář
 * a kontrolér stránky; šablony si oprávnění kontrolují i samy (druhá pojistka).
 *
 * **Oblasti** (Petr, 17. 12. 2026): stejný systém slouží i profilu návštěvníka a vystavovatele mimo menu Red.
 * Oblast = vlastní stránka webu web/v1/{oblast}[/{klíč}], vlastní tlačítko v panelu přihlášeného, vlastní přepínač;
 * sekce patří do oblasti (bez 'area' = administrace). Klíč oblasti je zároveň segment adresy.
 */
final class AdminCatalog {

    public const FEATURE = 'vp.administrace';
    public const ROUTE_SEGMENT = 'administrace';
    public const DEFAULT_AREA = 'administrace';

    /** @var array<string, array> */
    private array $pages = [];
    /** @var array<string, array> klíč sekce => ['title', 'roles', 'area', 'groups' => [klíč => titulek]] */
    private array $sections;
    /** @var array<string, array> klíč oblasti => ['title', 'button', 'feature'] */
    private array $areas;

    public function __construct(array $config, private readonly FeatureFlags $flags) {
        $this->areas = $config['areas'] ?? [self::DEFAULT_AREA => ['title' => 'Administrace', 'feature' => self::FEATURE]];
        $this->sections = $config['sections'] ?? [];
        foreach ($config['pages'] ?? [] as $key => $page) {
            $area = (string) ($this->sections[$page['section'] ?? '']['area'] ?? self::DEFAULT_AREA);
            $this->pages[(string) $key] = $page + ['key' => (string) $key, 'area' => $area];
        }
    }

    public static function fromConfiguration(?FeatureFlags $flags = null): self {
        return new self(ConfigurationCache::admin(), $flags ?? FeatureFlags::fromConfiguration());
    }

    /** Je zapnutá oblast (bez parametru: administrace)? */
    public function isEnabled(string $area = self::DEFAULT_AREA): bool {
        $definition = $this->areas[$area] ?? null;
        return $definition !== null && (!isset($definition['feature']) || $this->flags->isEnabled((string) $definition['feature']));
    }

    /** Titulek oblasti (nadpis, tlačítko). */
    public function areaTitle(string $area): string {
        return (string) ($this->areas[$area]['title'] ?? 'Administrace');
    }

    /** Text tlačítka oblasti v panelu přihlášeného. */
    public function areaButton(string $area): string {
        return (string) ($this->areas[$area]['button'] ?? $this->areaTitle($area));
    }

    /** Stránka podle klíče, jen pokud je její oblast i její přepínač zapnutý. */
    public function page(string $key): ?array {
        $page = $this->pages[$key] ?? null;
        if ($page === null || !$this->isEnabled($page['area']) || !$this->featureEnabled($page)) {
            return null;
        }
        return $page;
    }

    /** Smí role otevřít stránku $key v modulu $module (šablonová stránka)? */
    public function canOpen(string $key, ?string $role, string $module): bool {
        $page = $this->page($key);
        return $page !== null && isset($page['template']) && ($page['module'] ?? null) === $module
            && $this->roleAllowed($page, $role);
    }

    /** @return array<string, array> stránky, které role vidí (pořadí z konfigurace); $area = jen z oblasti */
    public function pagesFor(?string $role, ?string $area = null): array {
        $result = [];
        foreach (array_keys($this->pages) as $key) {
            $page = $this->page($key);
            if ($page !== null && ($area === null || $page['area'] === $area) && $this->roleAllowed($page, $role)) {
                $result[$key] = $page;
            }
        }
        return $result;
    }

    /**
     * Sekce (administrační menu) a v nich skupiny se stránkami, které role vidí – pro menu a rozcestník.
     * Sekce bez viditelné stránky se nevrací.
     * @return array<string, array{title: string, groups: array<string, array{title: string, pages: array<string, array>}>}>
     */
    public function sectionsFor(?string $role, ?string $area = null): array {
        $result = [];
        foreach ($this->pagesFor($role, $area) as $key => $page) {
            $sectionKey = (string) ($page['section'] ?? '');
            $groupKey = (string) ($page['group'] ?? '');
            $section = $this->sections[$sectionKey] ?? ['title' => 'Administrace', 'groups' => []];
            $result[$sectionKey]['title'] = (string) $section['title'];
            $result[$sectionKey]['groups'][$groupKey]['title'] = (string) ($section['groups'][$groupKey] ?? ($groupKey ?: 'Ostatní'));
            $result[$sectionKey]['groups'][$groupKey]['pages'][$key] = $page;
        }
        return $result;
    }

    /** Oddělovač částí klíče položky sekce/skupiny – router pouští v parametru jen písmena, číslice, '-' a '_'. */
    public const NAV_SEPARATOR = '__';

    public static function sectionNavKey(string $section): string {
        return 's' . self::NAV_SEPARATOR . $section;
    }

    public static function groupNavKey(string $section, string $group): string {
        return 'g' . self::NAV_SEPARATOR . $section . self::NAV_SEPARATOR . $group;
    }

    /**
     * Titulek položky menu, která není stránkou (sectionNavKey(), groupNavKey()) – drivery menu administrace.
     */
    public function navTitle(string $navKey): ?string {
        $parts = explode(self::NAV_SEPARATOR, $navKey);
        $section = $this->sections[$parts[1] ?? ''] ?? null;
        if ($section === null) {
            return null;
        }
        if ($parts[0] === 'a' && count($parts) === 2) {
            return isset($this->areas[$parts[1]]) ? $this->areaTitle($parts[1]) : null;
        }
        if ($parts[0] === 's' && count($parts) === 2) {
            return (string) $section['title'];
        }
        if ($parts[0] === 'g' && count($parts) === 3) {
            return isset($section['groups'][$parts[2]]) ? (string) $section['groups'][$parts[2]] : null;
        }
        return null;
    }

    public function hasAnyPage(?string $role, ?string $area = null): bool {
        return $this->pagesFor($role, $area) !== [];
    }

    /** @return string[] oblasti, ve kterých role vidí aspoň jednu stránku (tlačítka v panelu přihlášeného) */
    public function areasFor(?string $role): array {
        return array_values(array_filter(array_keys($this->areas), fn($area) => $this->hasAnyPage($role, $area)));
    }

    /** Klíč rozcestníku oblasti v adresách obsahu, menu a driverů. */
    public static function areaNavKey(string $area): string {
        return 'a' . self::NAV_SEPARATOR . $area;
    }

    /** Oblast z klíče rozcestníku (areaNavKey()), jinak null. */
    public static function areaFromNavKey(string $navKey): ?string {
        $parts = explode(self::NAV_SEPARATOR, $navKey);
        return ($parts[0] === 'a' && count($parts) === 2) ? $parts[1] : null;
    }

    /** Oblast položky menu: stránky, rozcestníku, sekce nebo skupiny. */
    public function areaOf(string $key): string {
        if (isset($this->pages[$key])) {
            return $this->pages[$key]['area'];
        }
        $area = self::areaFromNavKey($key);
        if ($area !== null) {
            return $area;
        }
        $parts = explode(self::NAV_SEPARATOR, $key);
        return (string) ($this->sections[$parts[1] ?? '']['area'] ?? self::DEFAULT_AREA);
    }

    /** Adresa stránky pro odkazy (bez úvodního lomítka, relativní k base): stránka webu s layoutem, nebo hotová stránka (url). */
    public static function href(array $page): string {
        if (isset($page['url'])) {
            return ltrim((string) $page['url'], '/');
        }
        return 'web/v1/' . rawurlencode((string) ($page['area'] ?? self::DEFAULT_AREA)) . '/' . rawurlencode($page['key']);
    }

    /** Adresa obsahu šablonové stránky – fragment z modulu stránky, načítá ho kaskáda v layoutu webu. */
    public static function contentHref(string $module, string $key): string {
        return $module . '/v1/' . self::ROUTE_SEGMENT . '/' . rawurlencode($key);
    }

    /** Rozcestník oblasti (stránka webu). Klíč oblasti je segment adresy. */
    public static function indexHref(string $area = self::DEFAULT_AREA): string {
        return 'web/v1/' . rawurlencode($area);
    }

    /** Obsah rozcestníku oblasti (fragment z events). */
    public static function indexContentHref(string $area = self::DEFAULT_AREA): string {
        return 'events/v1/' . self::ROUTE_SEGMENT . '/' . self::areaNavKey($area);
    }

    /** Menu administrace (komponenta z events, vzhled svislého menu webu); $key = aktivní stránka. */
    public static function menuHref(?string $key = null): string {
        return 'events/v1/' . self::ROUTE_SEGMENT . 'menu' . ($key !== null ? '/' . implode('/', array_map('rawurlencode', explode('/', $key))) : '');
    }

    private function featureEnabled(array $page): bool {
        return !isset($page['feature']) || $this->flags->isEnabled((string) $page['feature']);
    }

    private function roleAllowed(array $page, ?string $role): bool {
        if ($role === null || $role === '') {
            return false;
        }
        $roles = $page['roles'] ?? ($this->sections[$page['section'] ?? '']['roles'] ?? []);   // role sekce, nebo vlastní role stránky
        if (is_callable($roles)) {
            $roles = $roles();
        }
        return in_array($role, (array) $roles, true);
    }
}
