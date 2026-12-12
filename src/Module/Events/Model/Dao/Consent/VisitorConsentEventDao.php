<?php

namespace Events\Model\Dao\Consent;

use Events\Model\Dao\Lottery\LotteryQueryTrait;
use Pes\Model\Dao\DaoAutoincrementTrait;
use Pes\Model\Dao\DaoEditAbstract;
use Pes\Model\Dao\DaoEditAutoincrementKeyInterface;

/**
 * C1 (#263): evidence souhlasů v events (visitor_consent_event) – krok 2 (odeslání údajů firmě) a zrcadlo stavu
 * kroku 1 z auth (granted / revoked), aby events znal souhlas i jiného uživatele než přihlášeného (firmy, poradci).
 * Odchylka ADR 001 (Dao + služba s poli, jako B1, D1).
 */
class VisitorConsentEventDao extends DaoEditAbstract implements DaoEditAutoincrementKeyInterface {

    use DaoAutoincrementTrait;
    use LotteryQueryTrait;

    public function getAutoincrementFieldName() {
        return 'id';
    }

    public function getPrimaryKeyAttributes(): array {
        return ['id'];
    }

    public function getAttributes(): array {
        return ['id', 'login_login_name_fk', 'purpose', 'version', 'action', 'job_id_fk', 'company_id_fk', 'created'];
    }

    public function getTableName(): string {
        return 'visitor_consent_event';
    }
}
