<?php

namespace Access\Staff;

/**
 * B1 (#234): druhy stanovišť obsluhy veletrhu. Druh určuje, co skener po naskenování vstupenky udělá
 * (docs/vp/zadani/B1.md, Rozsah 3–4). STAND je stanoviště zástupce firmy (není v staff_station, odvozuje se z role
 * representative).
 */
final class StaffStationKind {

    public const ENTRANCE = 'vchod';
    public const INFO_DESK = 'infostanek';
    public const PRIZE_DESK = 'vydej_vyher';
    public const MODERATOR = 'moderator';
    public const ADVICE = 'poradna';
    public const STAND = 'stanek';

    /** Druhy stanovišť, která zakládá administrace obsluhy (bez STAND). */
    public const LABELS = [
        self::ENTRANCE => 'Vchod',
        self::INFO_DESK => 'Infostánek (stánek organizátora)',
        self::PRIZE_DESK => 'Výdej výher',
        self::MODERATOR => 'Moderátor losování',
        self::ADVICE => 'Poradna',
    ];

    public static function isValid(string $kind): bool {
        return array_key_exists($kind, self::LABELS);
    }

    public static function label(string $kind): string {
        return self::LABELS[$kind] ?? ($kind === self::STAND ? 'Stánek firmy' : $kind);
    }
}
