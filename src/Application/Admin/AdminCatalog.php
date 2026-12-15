<?php
namespace Application\Admin;

use Application\Feature\FeatureFlags;
use Site\ConfigurationCache;

/**
 * #170 (ADR 004): katalog administrace – které administrační stránky existují, komu patří a kde jsou.
 *
 * Zdroj: konfigurace site (Site\{Site}\ConfigurationAdmin::admin()), celé za přepínačem vp.administrace.
 * Stránka je buď šablona modulu (module + template, otevře se v layoutu administrace na
 * {module}/v1/administrace/{klíč}), nebo odkaz na hotovou stránku s vlastním kontrolérem (url).
 * Role mohou být pole, nebo funkce vracející pole (politika modulu, např. RoleGrantPolicy).
 * Kdo stránku nemá v katalogu povolenou, nevidí ji v navigaci a kontrolér ji neotevře; šablony si dál
 * kontrolují oprávnění samy (druhá pojistka, logika akcí).
 */
final class AdminCatalog {

    public const FEATURE = 'vp.administrace';
    public const ROUTE_SEGMENT = 'administrace';

    /** @var array<string, array> */
    private array $pages = [];
    /** @var array<string, string> */
    private array $groups;

    public function __construct(array $config, private readonly FeatureFlags $flags) {
        $this->groups = $config['groups'] ?? [];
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

    /** @return array<string, array> titulek skupiny => stránky (pro navigaci a rozcestník) */
    public function groupedFor(?string $role): array {
        $grouped = [];
        foreach ($this->pagesFor($role) as $key => $page) {
            $group = $this->groups[$page['group'] ?? ''] ?? ($page['group'] ?? 'Ostatní');
            $grouped[$group][$key] = $page;
        }
        return $grouped;
    }

    public function hasAnyPage(?string $role): bool {
        return $this->pagesFor($role) !== [];
    }

    /** Adresa stránky (bez úvodního lomítka, relativní k base). */
    public static function href(array $page): string {
        if (isset($page['url'])) {
            return ltrim((string) $page['url'], '/');
        }
        return $page['module'] . '/v1/' . self::ROUTE_SEGMENT . '/' . rawurlencode($page['key']);
    }

    /** Adresa rozcestníku administrace. */
    public static function indexHref(): string {
        return 'events/v1/' . self::ROUTE_SEGMENT;
    }

    private function featureEnabled(array $page): bool {
        return !isset($page['feature']) || $this->flags->isEnabled((string) $page['feature']);
    }

    private function roleAllowed(array $page, ?string $role): bool {
        if ($role === null || $role === '') {
            return false;
        }
        $roles = $page['roles'] ?? [];
        if (is_callable($roles)) {
            $roles = $roles();
        }
        return in_array($role, (array) $roles, true);
    }
}
