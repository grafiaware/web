<?php

namespace Events\Service\Scan;

use Access\Enum\RoleEnum;
use Access\Staff\StaffStationKind;

/**
 * B1 (#234): kdo skenuje – přihlášený účet a stanoviště (obsluha z kontextu v session, administrátor zvolí druh,
 * zástupce firmy = stánek své firmy).
 */
final class ScanActor {

    public function __construct(
        public readonly string $login,
        public readonly string $role,
        public readonly string $stationLogin,
        public readonly string $stationName,
        public readonly string $stationKind,
        public readonly ?string $person = null,
        public readonly ?int $companyId = null,
    ) {
    }

    public function isOrganizer(): bool {
        return in_array($this->role, [RoleEnum::STAFF, RoleEnum::EVENTS_ADMINISTRATOR], true);
    }

    public function isRepresentative(): bool {
        return $this->role === RoleEnum::REPRESENTATIVE && $this->stationKind === StaffStationKind::STAND;
    }

    /** Obsluha losování (vchod, infostánek, výdej výher) vidí login, jméno a e-mail návštěvníka (Petr, 7. 12.). */
    public function seesVisitorDetail(): bool {
        return $this->isOrganizer() && in_array($this->stationKind,
            [StaffStationKind::ENTRANCE, StaffStationKind::INFO_DESK, StaffStationKind::PRIZE_DESK], true);
    }
}
