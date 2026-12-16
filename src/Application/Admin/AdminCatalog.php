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
 */
final class AdminCatalog {

    public const FEATURE = 'vp.administrace';
    public const ROUTE_SEGMENT = 'administrace';

    /** @var array<string, array> */
    private array $pages = [];
    /** @var array<string, array> klíč sekce => ['title', 'roles', 'groups' => [klíč => titulek]] */
    private array $sections;

    public function __construct(array $config, private readonly FeatureFlags $flags) {
        $this->sections = $config['sections'] ?? [];
        foreach ($config['pages'] ?? [] as $key => $page) {
            $this->pages[(string) $key] = $page + ['key' => (string) $key];
        }
    }

    public static function fromConfiguration(?FeatureFlags $flags = null): self {
        return new self(ConfigurationCache::admin(), $flags ?? FeatureFlags::fromConfiguration());
    }

    public function isEnabled(): bool {
        return $this->flags->isEnabled(self::FEATURE);
    }

    /** Stránka podle klíče, jen pokud je administrace i její přepínač zapnutý. */
    public function page(string $key): ?array {
        $page = $this->pages[$key] ?? null;
        if (!$this->isEnabled() || $page === null || !$this->featureEnabled($page)) {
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

    /** @return array<string, array> stránky, které role vidí (pořadí z konfigurace) */
    public function pagesFor(?string $role): array {
        $result = [];
        foreach (array_keys($this->pages) as $key) {
            $page = $this->page($key);
            if ($page !== null && $this->roleAllowed($page, $role)) {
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
    public function sectionsFor(?string $role): array {
        $result = [];
        foreach ($this->pagesFor($role) as $key => $page) {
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
        if ($parts[0] === 's' && count($parts) === 2) {
            return (string) $section['title'];
        }
        if ($parts[0] === 'g' && count($parts) === 3) {
            return isset($section['groups'][$parts[2]]) ? (string) $section['groups'][$parts[2]] : null;
        }
        return null;
    }

    public function hasAnyPage(?string $role): bool {
        return $this->pagesFor($role) !== [];
    }

    /** Adresa stránky pro odkazy (bez úvodního lomítka, relativní k base): stránka webu s layoutem, nebo hotová stránka (url). */
    public static function href(array $page): string {
        if (isset($page['url'])) {
            return ltrim((string) $page['url'], '/');
        }
        return 'web/v1/' . self::ROUTE_SEGMENT . '/' . rawurlencode($page['key']);
    }

    /** Adresa obsahu šablonové stránky – fragment z modulu stránky, načítá ho kaskáda v layoutu webu. */
    public static function contentHref(string $module, string $key): string {
        return $module . '/v1/' . self::ROUTE_SEGMENT . '/' . rawurlencode($key);
    }

    /** Rozcestník administrace (stránka webu). */
    public static function indexHref(): string {
        return 'web/v1/' . self::ROUTE_SEGMENT;
    }

    /** Obsah rozcestníku (fragment z events). */
    public static function indexContentHref(): string {
        return 'events/v1/' . self::ROUTE_SEGMENT;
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
