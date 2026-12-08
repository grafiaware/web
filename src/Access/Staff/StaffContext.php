<?php

namespace Access\Staff;

use Status\Model\Entity\SecurityInterface;

/**
 * B1 (#234): kontext obsluhy veletrhu v session – stanoviště (login, název, druh) a zvolené jméno obsluhy.
 * Nastavuje modul auth po přihlášení kartičkou nebo PINem, čte modul events (skener) – events nesahá do DB auth.
 * Ukládá se do informací bezpečnostního kontextu (SecurityInterface::setInfo), s odhlášením zmizí.
 */
final class StaffContext {

    private const INFO_STATION = 'staff.station';
    private const INFO_PERSON = 'staff.person';

    /** @param array{login:string,name:string,kind:string} $station */
    public static function setStation(SecurityInterface $security, array $station): void {
        $security->setInfo(self::INFO_STATION, [
            'login' => (string) $station['login'],
            'name' => (string) $station['name'],
            'kind' => (string) $station['kind'],
        ]);
    }

    /** @return array{login:string,name:string,kind:string}|null */
    public static function station(?SecurityInterface $security): ?array {
        $value = $security?->getInfo(self::INFO_STATION);
        return is_array($value) && isset($value['login'], $value['name'], $value['kind']) ? $value : null;
    }

    public static function setPerson(SecurityInterface $security, ?string $person): void {
        $person = $person === null ? null : trim($person);
        $security->setInfo(self::INFO_PERSON, $person === '' ? null : $person);
    }

    public static function person(?SecurityInterface $security): ?string {
        $value = $security?->getInfo(self::INFO_PERSON);
        return is_string($value) && $value !== '' ? $value : null;
    }

    /** Smaže kontext obsluhy (běžné přihlášení jiným účtem ve stejném prohlížeči). */
    public static function clear(SecurityInterface $security): void {
        $security->setInfo(self::INFO_STATION, null);
        $security->setInfo(self::INFO_PERSON, null);
    }
}
