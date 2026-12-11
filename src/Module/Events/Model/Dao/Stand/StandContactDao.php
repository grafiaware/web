<?php

namespace Events\Model\Dao\Stand;

use Events\Model\Dao\Lottery\LotteryQueryTrait;
use Pes\Model\Dao\DaoAutoincrementTrait;
use Pes\Model\Dao\DaoEditAbstract;
use Pes\Model\Dao\DaoEditAutoincrementKeyInterface;

/**
 * B3 (#259): karty kontaktů na stánku (stand_contact, stand_contact_job). Odchylka ADR 001 (Dao + služba s poli, jako B1, D1).
 */
class StandContactDao extends DaoEditAbstract implements DaoEditAutoincrementKeyInterface {

    use DaoAutoincrementTrait;
    use LotteryQueryTrait;

    public function getAutoincrementFieldName() {
        return 'id';
    }

    public function getPrimaryKeyAttributes(): array {
        return ['id'];
    }

    public function getAttributes(): array {
        return ['id', 'company_id_fk', 'visitor_login', 'paper_ticket_id_fk', 'number', 'rating', 'note', 'created_by', 'updated_by', 'scans', 'created', 'updated', 'test'];
    }

    public function getTableName(): string {
        return 'stand_contact';
    }
}
