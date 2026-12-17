<?php
namespace Application\Admin;

use Pes\Core\Text\Html;

/**
 * #170 (ADR 004): odkaz („driver“) položky menu administrace se stejnými atributy jako driver položky menu Red,
 * aby menuSwap.js přepínal jen obsah (kaskáda) místo načtení celé stránky:
 *  - href – adresa stránky (pushState do lišty),
 *  - data-red-content – obsah pro cíl kaskády (menu_target),
 *  - data-red-driver / data-red-presenteddriver – odkaz položky v běžném a prezentovaném stavu.
 * Odkaz na hotovou stránku s vlastním layoutem (url) atributy kaskády nemá – menuSwap ho nechá načíst normálně.
 */
final class AdminMenuDriver {

    /**
     * @param array|null $page stránka z katalogu; null = položka sekce nebo skupiny (vede na rozcestník)
     * @param string $navKey klíč položky sekce/skupiny/rozcestníku (AdminCatalog::sectionNavKey(), groupNavKey(), areaNavKey())
     * @param string $area oblast položky sekce/skupiny/rozcestníku (kam vede)
     */
    public static function html(?array $page, string $title, bool $presented, string $navKey = '',
            string $area = AdminCatalog::DEFAULT_AREA): string {
        $attributes = ['class' => $presented ? 'presented' : ''];
        if ($page !== null && isset($page['url'])) {
            $attributes['href'] = AdminCatalog::href($page);
        } else {
            $key = $page !== null ? (string) $page['key'] : $navKey;
            $attributes['href'] = $page !== null ? AdminCatalog::href($page) : AdminCatalog::indexHref($area);
            $attributes['data-red-content'] = $page !== null
                ? AdminCatalog::contentHref((string) $page['module'], $key)
                : AdminCatalog::indexContentHref($area);
            $attributes['data-red-driver'] = AdminCatalog::menuHref('driver/' . $key);
            $attributes['data-red-presenteddriver'] = AdminCatalog::menuHref('presenteddriver/' . $key);
        }
        return Html::tag('a', $attributes, Html::tag('span', [], htmlspecialchars($title)));
    }
}
