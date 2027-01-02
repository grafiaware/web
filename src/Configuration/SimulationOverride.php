<?php
namespace Configuration;

/**
 * T4 (docs/vp/zadani/T4.md): nastavení simulace veletrhu jen pro testovací doménu.
 *
 * Sekce 'simulace' v ConfigurationRoot.local.php (jen na serveru, deploy ji nenahrává ani nemaže) přepíše části
 * konfigurace site, např. ConfigurationEvents::scan() a lottery():
 *
 *   'simulace' => [
 *       'scan'    => ['liveFrom' => null],                                    // všechny skeny ostré, útržek platí každý den
 *       'lottery' => ['game' => ['standsPerTicket' => 1, 'maxTickets' => 3]], // hra stánků: 1 stánek = 1 los do hry
 *   ],
 *
 * Přepisují se jen uvedené klíče (array_replace_recursive); hodnota null klíč nastaví na null.
 * Na produkci sekce není, konfigurace zůstane podle gitu.
 */
final class SimulationOverride {

    /**
     * @param array $config výchozí konfigurace (z gitu)
     * @param string $key klíč v sekci 'simulace' (scan, lottery)
     * @param array|null $section sekce 'simulace' (RootLocalConfiguration::section(...)), null = bez přepisu
     */
    public static function apply(array $config, string $key, ?array $section): array {
        $override = $section[$key] ?? null;
        return is_array($override) ? array_replace_recursive($config, $override) : $config;
    }

    /** Sekce 'simulace' ze souboru ConfigurationRoot.local.php, nebo null. */
    public static function load(string $file): ?array {
        return RootLocalConfiguration::section($file, RootLocalConfiguration::SIMULATION);
    }

    /** Přepíše konfiguraci podle souboru (chybějící soubor / sekce = beze změny). */
    public static function applyFromFile(array $config, string $key, string $file): array {
        return self::apply($config, $key, self::load($file));
    }
}
